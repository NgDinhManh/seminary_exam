<?php

namespace Tests\Feature;

use App\Models\User;
use App\QuestionWriter;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExamDeletionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_deleting_an_attempt_rechecks_and_removes_all_review_descendants_with_their_files(): void
    {
        $this->withoutVite()->actingAs($user = User::factory()->create());
        Storage::fake('local');
        [$exam, $attempt, $question] = $this->exam();
        $row = DB::table('exam_questions')->where('exam_id', $exam)->value('id');
        $this->patchJson('/exam-attempts/'.$attempt.'/answer', ['question_id' => $row, 'selected_option' => 'B'])->assertOk();
        $this->post('/exam-attempts/'.$attempt.'/submit')->assertSessionHasNoErrors();
        $this->post('/exam-attempts/'.$attempt.'/mistakes')->assertSessionHasNoErrors();
        $review = DB::table('exams')->where('is_mistake_review', true)->value('id');
        $reviewAttempt = DB::table('exam_attempts')->where('exam_id', $review)->value('id');
        $this->post('/exam-attempts/'.$reviewAttempt.'/submit')->assertSessionHasNoErrors();
        $this->post('/exam-attempts/'.$reviewAttempt.'/mistakes', ['kind' => 'blank'])->assertNotFound();
        $this->get('/exam-attempts/'.$reviewAttempt)->assertInertia(fn (Assert $page) => $page->where('attempt.can_review', false));
        $this->get('/exams?type=review')->assertInertia(fn (Assert $page) => $page->has('exams.data', 1)
            ->where('exams.data.0.type', 'review')->where('exams.data.0.title', 'Ôn lại câu sai · Đề kiểm tra'));
        $this->get('/exams?type=custom')->assertInertia(fn (Assert $page) => $page->has('exams.data', 1)->where('exams.data.0.id', $exam));

        $url = '/exams/'.$exam.'/deletion';
        $selection = ['kind' => 'attempts', 'ids' => [$attempt]];
        $preview = $this->get($url.'?'.http_build_query($selection));
        $preview->assertInertia(fn (Assert $page) => $page->component('ExamDeletion')->where('passwordRequired', true)
            ->has('exams', 1)->has('attempts', 2));
        $this->withCookie(config('session.cookie'), session()->getId());

        $nested = DB::table('exams')->insertGetId([
            'user_id' => $user->id, 'title' => 'Đề ôn cũ lồng nhau', 'type' => 'custom', 'is_mistake_review' => true,
            'settings' => json_encode(['source_attempt_id' => $reviewAttempt], JSON_THROW_ON_ERROR),
        ]);
        DB::table('exam_attempts')->insert(['exam_id' => $nested, 'started_at' => now()]);
        [$export, $files] = $this->export($nested);
        $this->delete($url, [...$selection, 'token' => $preview->inertiaProps('token'), 'password' => 'password', 'confirmation' => 'XÓA'])
            ->assertSessionHasErrors('deletion');
        $this->assertDatabaseHas('exam_exports', ['id' => $export]);

        $current = $this->get($url.'?'.http_build_query($selection));
        $current->assertInertia(fn (Assert $page) => $page->has('exams', 2)->has('attempts', 3)
            ->where('attempts.2.status', 'open')->has('exports.0.files', 2));
        $payload = [...$selection, 'token' => $current->inertiaProps('token'), 'confirmation' => 'XÓA'];
        $this->delete($url, $payload)->assertSessionHasErrors('password');
        $this->delete($url, [...$payload, 'password' => 'password'])->assertRedirect('/exams/'.$exam)->assertSessionHasNoErrors();

        $this->assertDatabaseCount('exams', 1);
        $this->assertDatabaseHas('exams', ['id' => $exam]);
        $this->assertDatabaseCount('exam_attempts', 0);
        $this->assertDatabaseCount('exam_answers', 0);
        $this->assertDatabaseMissing('exam_exports', ['id' => $export]);
        Storage::disk('local')->assertMissing($files);
        $this->assertDatabaseCount('exam_export_cleanup', 0);
        $this->assertDatabaseHas('exam_question_usage', ['user_id' => $user->id, 'type' => 'custom', 'question_id' => $question, 'uses' => 1]);
    }

    public function test_deleting_exports_and_the_empty_main_exam_keeps_question_usage(): void
    {
        $this->withoutVite()->actingAs($user = User::factory()->create());
        Storage::fake('local');
        [$exam, $attempt, $question] = $this->exam();
        [$first, $firstFiles] = $this->export($exam);
        [$second, $secondFiles] = $this->export($exam);
        $url = '/exams/'.$exam.'/deletion';
        $this->get($url.'?kind=exam')->assertSessionHasErrors('deletion');
        $this->getJson($url.'?kind=exam')->assertUnprocessable()->assertJsonValidationErrors('deletion');

        $bulk = ['kind' => 'exports', 'ids' => [$first, $second]];
        $preview = $this->get($url.'?'.http_build_query($bulk));
        $this->withCookie(config('session.cookie'), session()->getId());
        $preview->assertInertia(fn (Assert $page) => $page->where('passwordRequired', true)->has('exports', 2));
        $this->delete($url, [...$bulk, 'token' => $preview->inertiaProps('token'), 'password' => 'incorrect', 'confirmation' => 'XÓA'])
            ->assertSessionHasErrors('password');

        $single = ['kind' => 'exports', 'ids' => [$first]];
        $preview = $this->withCredentials()->getJson($url.'?'.http_build_query($single))->assertOk()
            ->assertJsonPath('passwordRequired', false)->assertJsonPath('exports.0.files', ['de.docx', 'dap-an.docx']);
        $this->delete($url, [...$single, 'token' => $preview->json('token')])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($firstFiles);
        Storage::disk('local')->assertExists($secondFiles);

        $this->deleteSelection($url, ['kind' => 'attempts', 'ids' => [$attempt]]);
        $this->get($url.'?kind=exam')->assertSessionHasErrors('deletion');
        $this->deleteSelection($url, ['kind' => 'exports', 'ids' => [$second]]);
        $this->deleteSelection($url, ['kind' => 'exam'], ['password' => 'password', 'confirmation' => 'XÓA'])->assertRedirect('/exams');
        $this->get('/exams/'.$exam)->assertNotFound();
        Storage::disk('local')->assertMissing($secondFiles);
        $this->assertDatabaseHas('exam_question_usage', ['user_id' => $user->id, 'type' => 'custom', 'question_id' => $question, 'uses' => 1]);
    }

    public function test_a_review_exam_can_be_deleted_directly_with_its_own_history(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        Storage::fake('local');
        [$exam, $attempt] = $this->exam();
        $this->post('/exam-attempts/'.$attempt.'/submit')->assertSessionHasNoErrors();
        $this->post('/exam-attempts/'.$attempt.'/mistakes', ['kind' => 'blank'])->assertSessionHasNoErrors();
        $review = DB::table('exams')->where('is_mistake_review', true)->value('id');
        [, $files] = $this->export($review);

        $this->get('/exams/'.$review)->assertInertia(fn (Assert $page) => $page->where('exam.can_delete', true));
        $this->deleteSelection('/exams/'.$review.'/deletion', ['kind' => 'exam'], ['password' => 'password', 'confirmation' => 'XÓA']);
        $this->assertDatabaseMissing('exams', ['id' => $review]);
        $this->assertDatabaseHas('exams', ['id' => $exam]);
        $this->assertDatabaseHas('exam_attempts', ['id' => $attempt]);
        Storage::disk('local')->assertMissing($files);
    }

    private function exam(): array
    {
        $topic = DB::table('topics')->insertGetId(['name' => 'Giáo lý']);
        $question = (new QuestionWriter)->save([
            'topic_id' => $topic, 'status' => 'ready', 'prompt' => 'Câu thử',
            'option_a' => 'Một', 'option_b' => 'Hai', 'option_c' => 'Ba', 'option_d' => 'Bốn', 'correct_option' => 'A',
        ]);
        $this->post('/exams', [
            'type' => 'custom', 'mode' => 'total', 'total' => 1, 'topics' => [['topic_id' => $topic]],
            'scope' => 'current', 'order' => 'grouped', 'shuffle_options' => false, 'title' => 'Đề kiểm tra',
        ])->assertSessionHasNoErrors();

        return [DB::table('exams')->value('id'), DB::table('exam_attempts')->value('id'), $question];
    }

    private function export(int $exam): array
    {
        $directory = 'exam-exports/'.Str::uuid();
        $files = [
            'exam' => ['name' => 'de.docx', 'path' => $directory.'/exam.docx'],
            'answer_key' => ['name' => 'dap-an.docx', 'path' => $directory.'/answer_key.docx'],
        ];
        foreach ($files as $file) {
            Storage::disk('local')->put($file['path'], 'file');
        }

        $id = DB::table('exam_exports')->insertGetId([
            'exam_id' => $exam, 'format' => 'docx', 'layout' => 'separate_answer_key', 'files' => json_encode($files, JSON_THROW_ON_ERROR),
        ]);

        return [$id, array_column($files, 'path')];
    }

    private function deleteSelection(string $url, array $selection, array $confirmation = []): TestResponse
    {
        $preview = $this->get($url.'?'.http_build_query($selection))->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());

        return $this->delete($url, [...$selection, 'token' => $preview->inertiaProps('token'), ...$confirmation])->assertSessionHasNoErrors();
    }
}
