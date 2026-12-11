<?php

namespace Tests\Feature;

use App\Models\User;
use App\QuestionWriter;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class LocalSettingsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private array $messages = [];

    public function test_only_one_account_can_be_created_and_forgotten_password_is_reset_by_email(): void
    {
        $this->withoutVite();
        $this->mockMail();
        $this->get('/login')->assertRedirect('/setup');
        $this->get('/setup')->assertOk();
        $this->from('/setup')->post('/setup', [
            'name' => 'Tài khoản', 'email' => 'first@example.test',
            'password' => 'original-password', 'password_confirmation' => 'original-password',
        ])->assertRedirect('/settings');
        $this->post('/logout')->assertRedirect('/login');
        $this->get('/setup')->assertNotFound();
        $this->artisan('seminary:account')->assertExitCode(1);
        $this->assertDatabaseCount('users', 1);

        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'first@example.test'])->assertSessionHasNoErrors();
        $this->assertSame('first@example.test', $this->messages[0]['recipient']);
        preg_match('#/reset-password/([^?\s]+)#', $this->messages[0]['body'], $match);
        $this->assertNotEmpty($match[1] ?? null);

        $payload = [
            'email' => 'first@example.test', 'token' => $match[1],
            'password' => 'recovered-password', 'password_confirmation' => 'recovered-password',
        ];
        $this->post('/reset-password', $payload)->assertRedirect('/login');
        $this->assertTrue(Hash::check('recovered-password', User::query()->sole()->password));
        $this->post('/reset-password', $payload)->assertSessionHasErrors('email');
    }

    public function test_docker_setup_requires_the_installation_key_and_stops_after_account_creation(): void
    {
        $this->withoutVite();
        $file = tempnam(sys_get_temp_dir(), 'seminary-setup-');
        $key = bin2hex(random_bytes(32));
        file_put_contents($file, $key);
        config(['app.local_setup_key_file' => $file]);

        try {
            $payload = ['name' => 'Docker', 'email' => 'docker@example.test',
                'password' => 'docker-password', 'password_confirmation' => 'docker-password'];
            $this->artisan('seminary:setup-key')->expectsOutput($key)->assertSuccessful();
            $this->followingRedirects()->get('/')->assertOk()
                ->assertInertia(fn ($page) => $page->component('AccountAccess')->where('mode', 'setup'));
            $this->get('/setup')->assertOk()->assertInertia(fn ($page) => $page->where('setupKeyRequired', true)->missing('setup_key'));
            $this->post('/setup', $payload)->assertNotFound();
            $this->post('/setup', [...$payload, 'setup_key' => str_repeat('0', 64)])->assertNotFound();
            $this->post('/setup', [...$payload, 'setup_key' => $key])->assertRedirect('/settings');
            $this->post('/logout')->assertRedirect('/login');
            $this->followingRedirects()->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('Login'));
            $this->get('/setup?setup_key='.$key)->assertNotFound();
            $this->post('/setup', [...$payload, 'setup_key' => $key])->assertNotFound();
            $this->assertDatabaseCount('users', 1);
        } finally {
            unlink($file);
        }
    }

    public function test_email_change_requires_verification_of_both_addresses(): void
    {
        $this->withoutVite()->actingAs($user = User::factory()->create(['email' => 'old@example.test']));
        $this->mockMail();

        $this->from('/settings')->post('/settings/email', ['email' => 'new@example.test', 'current_password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertSame('old@example.test', $this->messages[0]['recipient']);
        $oldCode = $this->code();
        $wrong = $oldCode === '000000' ? '111111' : '000000';
        $this->patch('/settings/email', ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertNull(session()->getOldInput('code'));
        $this->assertSame('old@example.test', $user->fresh()->email);

        $this->patch('/settings/email', ['code' => $oldCode])->assertSessionHasNoErrors();
        $this->assertSame('new@example.test', $this->messages[1]['recipient']);
        $this->assertSame('old@example.test', $user->fresh()->email);
        $this->patch('/settings/email', ['code' => $this->code()])->assertRedirect('/login');
        $this->assertSame('new@example.test', $user->fresh()->email);
        $this->assertGuest();
    }

    public function test_bank_backup_uses_current_answers_previews_conflicts_and_can_create_separate_topics(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $topic = DB::table('topics')->insertGetId(['name' => 'Tiếng Anh', 'aliases' => '["EN"]', 'detect_english' => true]);
        $writer = app(QuestionWriter::class);
        $question = $writer->save($this->question($topic));
        $revision = DB::table('question_revisions')->where('question_id', $question)->value('id');
        $writer->correct($question, $revision, $revision.':0', 'B', 'Đối chiếu đáp án');
        $archived = $writer->save([...$this->question($topic), 'prompt' => 'Another question?', 'status' => 'unanswered', 'correct_option' => null]);
        DB::table('questions')->where('id', $archived)->update(['archived_at' => now()]);

        $response = $this->get('/settings/bank/download')->assertOk();
        $contents = json_decode($response->streamedContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('seminary_exam_question_bank', $contents['format']);
        $this->assertSame('B', $contents['topics'][0]['questions'][0]['correct_option']);
        $this->assertTrue($contents['topics'][0]['questions'][1]['archived']);
        $this->assertArrayNotHasKey('id', $contents['topics'][0]);
        $this->assertArrayNotHasKey('question_id', $contents['topics'][0]['questions'][0]);

        $contents['topics'][0]['questions'][0]['correct_option'] = 'C';
        $preview = $this->withCredentials()->postJson('/settings/bank/preview', ['file' => $this->file($contents)])
            ->assertOk()->assertJsonPath('topics.0.count', 0)->assertJsonPath('topics.0.duplicates', 1)
            ->assertJsonPath('topics.0.conflicts.0.incoming', 'C');
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->postJson('/settings/bank/import', [
            'file' => $this->file($contents), 'token' => $preview->json('token'), 'keep' => ['0.0'],
        ])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('questions', 2);

        $preview = $this->postJson('/settings/bank/preview', ['file' => $this->file($contents), 'separate' => [0]])
            ->assertOk()->assertJsonPath('topics.0.target', 'Tiếng Anh (nhập 2)')->assertJsonPath('topics.0.count', 2);
        $this->postJson('/settings/bank/import', [
            'file' => $this->file($contents), 'token' => $preview->json('token'), 'separate' => [0],
        ])->assertOk()->assertExactJson(['topics' => 1, 'questions' => 2]);
        $this->assertDatabaseHas('topics', ['name' => 'Tiếng Anh (nhập 2)', 'detect_english' => true]);
        $this->assertDatabaseHas('question_revisions', ['prompt' => 'Choose the answer.', 'correct_option' => 'C']);
        $this->assertDatabaseHas('answer_corrections', ['question_revision_id' => $revision, 'correct_option' => 'B']);
        $this->assertSame(2, DB::table('questions')->where('status', 'unanswered')->whereNotNull('archived_at')->count());

        $contents['topics'][0]['questions'][0]['correct_option'] = 'E';
        $this->postJson('/settings/bank/preview', ['file' => $this->file($contents)])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('questions', 4);
    }

    public function test_reset_requires_working_mail_password_phrase_and_fresh_preview_and_preserves_account(): void
    {
        $this->withoutVite()->actingAs($user = User::factory()->create());
        Storage::fake('local');
        $disk = Storage::disk('local');
        $disk->put('word-imports/orphan.docx', 'word');
        $disk->put('pdf-imports/example.pdf', 'pdf');
        $disk->put('exam-exports/demo/exam.pdf', 'exam');
        $disk->put('unrelated.txt', 'keep');
        $topic = DB::table('topics')->insertGetId(['name' => 'Chủ đề']);
        $question = app(QuestionWriter::class)->save($this->question($topic));
        $revision = DB::table('question_revisions')->where('question_id', $question)->value('id');
        $exam = DB::table('exams')->insertGetId(['user_id' => $user->id, 'title' => 'Đề', 'type' => 'custom', 'settings' => '{}']);
        DB::table('exam_question_usage')->insert(['user_id' => $user->id, 'question_id' => $question, 'type' => 'custom', 'uses' => 1]);
        $slot = DB::table('exam_questions')->insertGetId([
            'exam_id' => $exam, 'question_id' => $question, 'question_revision_id' => $revision, 'position' => 1,
            'topic_name' => 'Chủ đề', 'option_order' => '["A","B","C","D"]', 'correct_option_at_creation' => 'A',
        ]);
        $attempt = DB::table('exam_attempts')->insertGetId(['exam_id' => $exam, 'started_at' => now()]);
        DB::table('exam_answers')->insert(['exam_id' => $exam, 'exam_attempt_id' => $attempt, 'exam_question_id' => $slot, 'selected_option' => 'A']);
        DB::table('exam_exports')->insert(['exam_id' => $exam, 'format' => 'pdf', 'layout' => 'questions_only', 'files' => '{}']);
        $document = DB::table('document_imports')->insertGetId([
            'user_id' => $user->id, 'original_name' => 'Tệp', 'storage_path' => 'pdf-imports/example.pdf', 'format' => 'pdf',
        ]);
        DB::table('document_import_items')->insert([
            'document_import_id' => $document, 'position' => 1, 'candidate' => '{}', 'question_revision_id' => $revision, 'status' => 'accepted',
        ]);

        $page = $this->get('/settings/reset')->assertOk();
        $this->assertSame(3, $page->inertiaProps('preview.files'));
        $input = ['token' => $page->inertiaProps('preview.token'), 'current_password' => 'password', 'confirmation' => 'ĐẶT LẠI TOÀN BỘ'];
        $this->from('/settings/reset')->post('/settings/reset/code', $input)->assertSessionHasErrors('mail');
        $this->delete('/settings/reset', ['code' => '123456'])->assertSessionHasErrors('code');
        $this->mockMail();
        $this->post('/settings/reset/code', [...$input, 'current_password' => 'incorrect'])->assertSessionHasErrors('current_password');
        $this->post('/settings/reset/code', [...$input, 'confirmation' => 'XÓA'])->assertSessionHasErrors('confirmation');
        $this->post('/settings/reset/code', $input)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('questions', 1);

        DB::table('topics')->where('id', $topic)->update(['name' => 'Vừa chỉnh lại tên']);
        $this->delete('/settings/reset', ['code' => $this->code()])->assertSessionHasErrors('reset');
        $this->assertDatabaseCount('questions', 1);
        $disk->assertExists('pdf-imports/example.pdf');

        $input['token'] = $this->get('/settings/reset')->inertiaProps('preview.token');
        $this->post('/settings/reset/code', $input)->assertSessionHasNoErrors()->assertSessionHas('system_reset');
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->delete('/settings/reset', ['code' => $this->code()])->assertRedirect('/login');
        foreach (['topics', 'questions', 'question_revisions', 'document_imports', 'document_import_items', 'exams', 'exam_attempts',
            'exam_answers', 'exam_questions', 'exam_exports', 'exam_question_usage', 'import_file_cleanup', 'exam_export_cleanup'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $disk->assertMissing(['word-imports/orphan.docx', 'pdf-imports/example.pdf', 'exam-exports/demo/exam.pdf']);
        $disk->assertExists('unrelated.txt');
        $this->assertDatabaseCount('users', 1);
        $this->assertSame($user->email, $user->fresh()->email);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->assertGuest();
    }

    private function mockMail(): void
    {
        config(['mail.default' => 'smtp']);
        Mail::shouldReceive('raw')->andReturnUsing(function (string $body, callable $callback): void {
            $message = new Message(new Email);
            $callback($message);
            $this->messages[] = ['body' => $body, 'recipient' => $message->getSymfonyMessage()->getTo()[0]->getAddress()];
        });
    }

    private function code(): string
    {
        preg_match('/[0-9]{6}/', end($this->messages)['body'], $match);

        return $match[0];
    }

    private function file(array $contents): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('bank.json', json_encode($contents, JSON_THROW_ON_ERROR));
    }

    private function question(int $topic): array
    {
        return [
            'topic_id' => $topic, 'status' => 'ready', 'prompt' => 'Choose the answer.',
            'option_a' => 'One', 'option_b' => 'Two', 'option_c' => 'Three', 'option_d' => 'Four', 'correct_option' => 'A',
        ];
    }
}
