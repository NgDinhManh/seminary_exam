<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class QuestionBankTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guest_is_redirected_to_login_before_accessing_the_question_bank(): void
    {
        $this->get('/questions')->assertRedirect('/login');
    }

    public function test_account_created_by_console_can_sign_in_and_sign_out(): void
    {
        $this->artisan('seminary:account')
            ->expectsQuestion('Tên hiển thị', 'Người ôn thi')
            ->expectsQuestion('Email đăng nhập', 'study@example.test')
            ->expectsQuestion('Mật khẩu', 'sample-passphrase-long')
            ->expectsQuestion('Nhập lại mật khẩu', 'sample-passphrase-long')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', ['name' => 'Người ôn thi']);

        $this->post('/login', ['email' => 'study@example.test', 'password' => 'sample-passphrase-long'])
            ->assertRedirect('/');

        $this->assertAuthenticated();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_replacing_the_only_account_restores_documents_exams_and_related_data(): void
    {
        $this->withoutVite();
        $previous = User::factory()->create();
        $topic = DB::table('topics')->insertGetId(['name' => 'Tiếng Việt']);
        $question = DB::table('questions')->insertGetId(['topic_id' => $topic]);
        $template = DB::table('exam_templates')->insertGetId(['user_id' => $previous->id, 'name' => 'Mẫu cũ', 'type' => 'standard', 'settings' => '{}']);
        $exam = DB::table('exams')->insertGetId([
            'user_id' => $previous->id, 'exam_template_id' => $template, 'title' => 'Đề cũ', 'type' => 'custom', 'settings' => '{}',
        ]);
        $attempt = DB::table('exam_attempts')->insertGetId(['exam_id' => $exam, 'started_at' => now()]);
        $document = DB::table('document_imports')->insertGetId([
            'user_id' => $previous->id, 'original_name' => 'Nguồn cũ.docx', 'format' => 'docx', 'storage_path' => 'word-imports/source.docx',
        ]);
        DB::table('exam_question_usage')->insert(['user_id' => $previous->id, 'question_id' => $question, 'type' => 'custom', 'uses' => 8]);

        $previous->delete();
        $this->assertDatabaseHas('exams', ['id' => $exam, 'user_id' => null]);
        $this->assertDatabaseHas('document_imports', ['id' => $document, 'user_id' => null]);
        $this->get('/exams/'.$exam)->assertRedirect('/login');

        $this->post('/setup', [
            'name' => 'Tài khoản thay thế', 'email' => 'replacement@example.test',
            'password' => 'replacement-password', 'password_confirmation' => 'replacement-password',
        ])->assertRedirect('/settings');
        $current = User::query()->sole();
        $this->assertDatabaseHas('exams', ['id' => $exam, 'exam_template_id' => $template, 'user_id' => $current->id]);
        $this->assertDatabaseHas('exam_templates', ['id' => $template, 'user_id' => $current->id]);
        $this->assertDatabaseHas('exam_question_usage', ['user_id' => $current->id, 'question_id' => $question, 'uses' => 8]);
        $this->get('/exams/'.$exam)->assertInertia(fn (Assert $page) => $page->where('exam.title', 'Đề cũ')
            ->where('attempts.data.0.id', $attempt)->where('accountName', $current->name));
        $this->get('/imports')->assertInertia(fn (Assert $page) => $page->where('documents.data.0.id', $document));
        $this->get('/imports/'.$document)->assertOk();
    }

    public function test_console_stops_before_saving_a_name_with_replaced_characters(): void
    {
        $this->artisan('seminary:account')
            ->expectsQuestion('Tên hiển thị', 'Petrus M?nh')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_signed_in_user_can_update_their_display_name_with_vietnamese_characters(): void
    {
        $this->patch('/settings/name', ['name' => 'Petrus Mạnh'])->assertRedirect('/login');
        $this->withoutVite()->actingAs($user = User::factory()->create(['name' => 'Petrus M?nh']));
        $this->patch('/settings/name', ['name' => '   '])->assertSessionHasErrors('name');

        $this->patch('/settings/name', ['name' => '  Petrus Mạnh  '])->assertRedirect('/settings')->assertSessionHasNoErrors();
        $this->get('/settings')->assertInertia(fn (Assert $page) => $page->component('AccountSettings')->where('name', 'Petrus Mạnh'));
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => $user->email, 'name' => 'Petrus Mạnh']);
    }

    public function test_signed_in_owner_can_create_a_topic_and_save_question_revisions(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $this->post('/topics', ['name' => 'Giáo lý', 'position' => 1])->assertSessionHasNoErrors();
        $topic = DB::table('topics')->where('name', 'Giáo lý')->value('id');
        $payload = [
            'topic_id' => $topic,
            'status' => 'ready',
            'prompt' => 'Nội dung ban đầu',
            'option_a' => 'Một',
            'option_b' => 'Hai',
            'option_c' => 'Ba',
            'option_d' => 'Bốn',
            'correct_option' => 'A',
        ];

        $this->post('/questions', $payload)->assertRedirect('/questions?topic='.$topic);
        $question = DB::table('questions')->where('topic_id', $topic)->value('id');
        $this->put('/questions/'.$question, [...$payload, 'prompt' => 'Nội dung đã sửa'])->assertSessionHasNoErrors();
        $this->get('/questions?topic='.$topic)->assertOk();

        $this->assertDatabaseHas('question_revisions', ['question_id' => $question, 'version' => 1, 'prompt' => 'Nội dung ban đầu']);
        $this->assertDatabaseHas('question_revisions', ['question_id' => $question, 'version' => 2, 'prompt' => 'Nội dung đã sửa']);
    }

    public function test_corrections_show_the_current_answer_and_preserve_the_revision_when_saving_unchanged_content(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $topic = DB::table('topics')->insertGetId(['name' => 'Giáo lý']);
        $input = [
            'topic_id' => $topic, 'status' => 'ready', 'prompt' => 'Chọn một đáp án',
            'option_a' => 'Một', 'option_b' => 'Hai', 'option_c' => 'Ba', 'option_d' => 'Bốn', 'correct_option' => 'A',
        ];
        $this->post('/questions', $input)->assertSessionHasNoErrors();
        $revision = DB::table('question_revisions')->first();
        $url = '/questions/'.$revision->question_id;
        $correction = [
            'revision_id' => $revision->id, 'answer_version' => $revision->id.':0',
            'correct_option' => 'B', 'reason' => 'Đối chiếu tài liệu gốc',
        ];

        $this->get($url.'/correction')->assertInertia(fn (Assert $page) => $page->component('QuestionCorrection')
            ->where('revision.correct_option', 'A')->where('revision.can_correct', true)->has('history', 0));
        $this->post($url.'/correction', [...$correction, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post($url.'/correction', [...$correction, 'correct_option' => 'A'])->assertSessionHasErrors('correct_option');
        $this->assertDatabaseCount('answer_corrections', 0);

        $this->post($url.'/correction', $correction)->assertRedirect($url.'/correction?revision='.$revision->id);
        $firstCorrection = DB::table('answer_corrections')->first();
        $this->post($url.'/correction', [...$correction, 'correct_option' => 'C'])->assertSessionHasErrors('answer_version');
        $this->put($url, [...$input, 'answer_version' => $revision->id.':0'])->assertSessionHasErrors('answer_version');
        $this->assertDatabaseCount('answer_corrections', 1);

        $version = $revision->id.':'.$firstCorrection->id;
        $this->get($url.'/edit')->assertInertia(fn (Assert $page) => $page->where('question.correct_option', 'B')->where('question.answer_version', $version));
        $this->put($url, [...$input, 'correct_option' => 'B', 'answer_version' => $version])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('question_revisions', 1);
        $this->assertDatabaseHas('question_revisions', ['id' => $revision->id, 'correct_option' => 'A']);

        $this->post($url.'/correction', [...$correction, 'answer_version' => $version, 'correct_option' => 'C'])->assertSessionHasNoErrors();
        $this->get($url.'/correction')->assertInertia(fn (Assert $page) => $page->where('revision.correct_option', 'C')
            ->has('history', 2)->where('history.0.previous_correct_option', 'B')->where('history.0.correct_option', 'C')
            ->where('history.1.reason', 'Đối chiếu tài liệu gốc'));
    }

    public function test_correction_requires_an_authenticated_user_and_a_complete_revision_of_the_question(): void
    {
        $url = '/questions/1/correction';
        $this->post($url)->assertRedirect('/login');
        $this->withoutVite()->actingAs(User::factory()->create());
        $topic = DB::table('topics')->insertGetId(['name' => 'Giáo lý']);
        foreach (['Câu thứ nhất', 'Câu thứ hai'] as $prompt) {
            $this->post('/questions', ['topic_id' => $topic, 'status' => 'draft', 'prompt' => $prompt])->assertSessionHasNoErrors();
        }
        $revisions = DB::table('question_revisions')->orderBy('id')->get();
        $url = '/questions/'.$revisions[0]->question_id.'/correction';
        $input = ['correct_option' => 'B', 'reason' => 'Đối chiếu tài liệu gốc'];

        $this->get($url.'?revision='.$revisions[1]->id)->assertNotFound();
        $this->post($url, [...$input, 'revision_id' => $revisions[1]->id, 'answer_version' => $revisions[1]->id.':0'])->assertNotFound();
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('revision.can_correct', false));
        $this->post($url, [...$input, 'revision_id' => $revisions[0]->id, 'answer_version' => $revisions[0]->id.':0'])
            ->assertSessionHasErrors('correct_option');
        $this->assertDatabaseCount('answer_corrections', 0);
    }

    public function test_incomplete_question_can_be_saved_as_draft_and_requires_options_to_be_ready(): void
    {
        $this->actingAs(User::factory()->create());
        $topic = DB::table('topics')->insertGetId(['name' => 'Kinh Thánh']);
        $payload = ['topic_id' => $topic, 'prompt' => 'Câu đang soạn'];

        $this->post('/questions', [...$payload, 'status' => 'ready'])
            ->assertSessionHasErrors(['option_a', 'option_b', 'option_c', 'option_d', 'correct_option']);
        $this->assertDatabaseCount('questions', 0);

        $this->post('/questions', [...$payload, 'status' => 'draft'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('questions', ['topic_id' => $topic, 'status' => 'draft']);
    }
}
