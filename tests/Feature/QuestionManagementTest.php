<?php

namespace Tests\Feature;

use App\Models\User;
use App\QuestionWriter;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class QuestionManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_answer_changes_for_unchanged_content_must_use_the_answer_workflow(): void
    {
        $this->actingAs(User::factory()->create());
        $topic = DB::table('topics')->insertGetId(['name' => 'Giáo lý']);
        $content = $this->content($topic);
        $question = (new QuestionWriter)->save($content);
        $unanswered = (new QuestionWriter)->save([...$content, 'status' => 'unanswered', 'correct_option' => null]);

        $this->put('/questions/'.$question, [...$content, 'correct_option' => 'B', 'reference' => 'Nguồn mới'])
            ->assertSessionHasErrors('correct_option');
        $this->put('/questions/'.$unanswered, $content)->assertSessionHasErrors('correct_option');
        $this->put('/questions/'.$question, [...$content, 'status' => 'unanswered', 'correct_option' => null])
            ->assertSessionHasErrors('status');
        $this->assertDatabaseCount('question_revisions', 2);

        $this->put('/questions/'.$question, [...$content, 'option_b' => 'Lựa chọn B mới', 'correct_option' => 'B'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('question_revisions', ['question_id' => $question, 'version' => 1, 'correct_option' => 'A']);
        $this->assertDatabaseHas('question_revisions', ['question_id' => $question, 'version' => 2, 'correct_option' => 'B']);
    }

    public function test_status_changes_are_atomic_and_archived_questions_can_be_restored_with_their_saved_status(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $topic = DB::table('topics')->insertGetId(['name' => 'Kinh Thánh']);
        $writer = new QuestionWriter;
        $ready = $writer->save($this->content($topic));
        $blank = $writer->save([...$this->content($topic), 'status' => 'unanswered', 'correct_option' => null]);
        $ids = [$ready, $blank];

        $this->patch('/questions/status', ['ids' => $ids, 'status' => 'archive'])->assertSessionHasNoErrors();
        $this->get('/questions')->assertInertia(fn (Assert $page) => $page->has('questions.data', 0));
        $this->get('/questions?status=archived')->assertInertia(fn (Assert $page) => $page->has('questions.data', 2));
        $this->get('/exams/create')->assertInertia(fn (Assert $page) => $page->where('topics.0.available', 0)->where('topics.0.unanswered', 0));
        $this->patch('/questions/status', ['ids' => $ids, 'status' => 'ready'])->assertSessionHasErrors('questions');
        $this->assertSame(2, DB::table('questions')->whereNotNull('archived_at')->count());

        DB::table('topics')->where('id', $topic)->update(['archived_at' => now()]);
        $this->patch('/questions/status', ['ids' => $ids, 'status' => 'restore'])->assertSessionHasErrors('questions');
        DB::table('topics')->where('id', $topic)->update(['archived_at' => null]);
        $this->patch('/questions/status', ['ids' => $ids, 'status' => 'restore'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('questions', ['id' => $blank, 'status' => 'unanswered', 'archived_at' => null]);
        $this->patch('/questions/status', ['ids' => $ids, 'status' => 'draft'])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('questions')->where('status', 'draft')->count());
        $this->assertDatabaseCount('question_revisions', 2);
    }

    public function test_bulk_deletion_checks_password_and_keeps_questions_linked_to_old_versions(): void
    {
        $this->withoutVite()->actingAs($user = User::factory()->create());
        $topic = DB::table('topics')->insertGetId(['name' => 'Lịch sử']);
        $writer = new QuestionWriter;
        $free = $writer->save($this->content($topic));
        $protected = $writer->save($this->content($topic));
        $this->linkExam($user->id, $protected);
        $this->put('/questions/'.$protected, [...$this->content($topic), 'prompt' => 'Phiên bản mới'])->assertSessionHasNoErrors();
        $ids = [$free, $protected];
        $url = '/questions/delete';
        $view = $this->get($url.'?'.http_build_query(['ids' => $ids]));
        $view->assertInertia(fn (Assert $page) => $page->component('QuestionDeletion')
            ->where('eligibleCount', 1)->where('questions.1.reasons', ['Đã có trong đề lưu']));
        $this->withCookie(config('session.cookie'), session()->getId());
        $payload = ['ids' => $ids, 'token' => $view->inertiaProps('token'), 'confirmation' => 'XÓA 1'];

        $this->delete($url, [...$payload, 'password' => 'incorrect'])->assertSessionHasErrors('password');
        $this->assertNull(session()->getOldInput('password'));
        $this->delete($url, [...$payload, 'password' => 'password', 'confirmation' => 'XÓA 2'])->assertSessionHasErrors('confirmation');
        $this->assertDatabaseCount('questions', 2);
        $this->delete($url, [...$payload, 'password' => 'password'])->assertRedirect('/questions')->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('questions', ['id' => $free]);
        $this->assertDatabaseMissing('question_revisions', ['question_id' => $free]);
        $this->assertDatabaseHas('questions', ['id' => $protected, 'archived_at' => null]);
        $this->assertDatabaseHas('exam_questions', ['question_id' => $protected]);
        $this->delete($url, [...$payload, 'password' => 'password'])->assertSessionHasErrors('questions');
    }

    public function test_deletion_requires_a_new_preview_if_a_question_gains_a_link(): void
    {
        $this->withoutVite()->actingAs($user = User::factory()->create());
        $topic = DB::table('topics')->insertGetId(['name' => 'Giáo luật']);
        $writer = new QuestionWriter;
        $ids = [$writer->save($this->content($topic)), $writer->save($this->content($topic))];
        $url = '/questions/delete';
        $view = $this->get($url.'?'.http_build_query(['ids' => $ids]));
        $this->withCookie(config('session.cookie'), session()->getId());
        $token = $view->inertiaProps('token');
        $this->linkExam($user->id, $ids[0]);

        $this->delete($url, ['ids' => $ids, 'token' => $token, 'confirmation' => 'XÓA 2', 'password' => 'password'])
            ->assertSessionHasErrors('questions');
        $this->assertDatabaseCount('questions', 2);
    }

    public function test_source_and_answer_history_are_preserved_and_an_unused_single_question_can_be_deleted(): void
    {
        $this->withoutVite()->actingAs($user = User::factory()->create());
        $topic = DB::table('topics')->insertGetId(['name' => 'Giáo lý']);
        $writer = new QuestionWriter;
        $withSource = $writer->save($this->content($topic));
        $corrected = $writer->save($this->content($topic));
        $free = $writer->save($this->content($topic));
        $revision = DB::table('question_revisions')->where('question_id', $corrected)->value('id');
        $writer->correct($corrected, $revision, $revision.':0', 'B', 'Kiểm tra nguồn');
        $document = DB::table('document_imports')->insertGetId([
            'user_id' => $user->id, 'original_name' => 'nguon.pdf', 'storage_path' => 'pdf-imports/source.pdf', 'format' => 'pdf',
        ]);
        DB::table('document_import_items')->insert([
            'document_import_id' => $document, 'position' => 1, 'candidate' => '{}', 'status' => 'accepted',
            'question_revision_id' => DB::table('question_revisions')->where('question_id', $withSource)->value('id'),
        ]);
        $url = '/questions/delete';

        $this->get($url.'?'.http_build_query(['ids' => [$corrected, $withSource]]))
            ->assertInertia(fn (Assert $page) => $page->where('eligibleCount', 0)
                ->where('questions.0.reasons', ['Có liên kết với lô nhập'])
                ->where('questions.1.reasons', ['Có lịch sử bổ sung hoặc đính chính đáp án']));
        $view = $this->getJson($url.'?'.http_build_query(['ids' => [$free]]))->assertOk()->assertJsonPath('eligibleCount', 1);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->delete($url, ['ids' => [$free], 'token' => $view->json('token')])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('questions', ['id' => $free]);
        $this->assertDatabaseCount('document_import_items', 1);
        $this->assertDatabaseCount('answer_corrections', 1);
    }

    public function test_source_filter_uses_import_links_from_any_revision_and_lists_only_own_files(): void
    {
        $this->withoutVite()->actingAs($user = User::factory()->create());
        $other = User::factory()->create();
        $topic = DB::table('topics')->insertGetId(['name' => 'Giáo lý']);
        $writer = new QuestionWriter;
        $question = $writer->save($this->content($topic));
        $writer->save([...$this->content($topic), 'prompt' => 'Câu nhập tay']);
        $document = DB::table('document_imports')->insertGetId([
            'user_id' => $user->id, 'original_name' => 'Đề mở đầu.pdf', 'storage_path' => 'pdf-imports/source.pdf',
            'format' => 'pdf', 'archived_at' => now(),
        ]);
        $private = DB::table('document_imports')->insertGetId([
            'user_id' => $other->id, 'original_name' => 'Tệp riêng.docx', 'storage_path' => 'word-imports/private.docx', 'format' => 'docx',
        ]);
        DB::table('document_import_items')->insert([
            'document_import_id' => $document, 'position' => 1, 'candidate' => '{}', 'status' => 'accepted',
            'question_revision_id' => DB::table('question_revisions')->where('question_id', $question)->value('id'),
        ]);
        $writer->save([...$this->content($topic), 'prompt' => 'Phiên bản mới'], $question);

        $this->get('/questions?'.http_build_query(['document_id' => $document, 'topic' => $topic, 'search' => 'mới']))
            ->assertInertia(fn (Assert $page) => $page->has('sources', 1)->where('sources.0.id', $document)
                ->where('sources.0.name', 'Đề mở đầu.pdf')->has('questions.data', 1)
                ->where('questions.data.0.id', $question)->where('questions.data.0.prompt', 'Phiên bản mới'));
        $this->get('/questions?document_id='.$private)->assertSessionHasErrors('document_id');
    }

    private function content(int $topic): array
    {
        return [
            'topic_id' => $topic, 'status' => 'ready', 'prompt' => 'Nội dung câu hỏi',
            'option_a' => 'Một', 'option_b' => 'Hai', 'option_c' => 'Ba', 'option_d' => 'Bốn', 'correct_option' => 'A',
        ];
    }

    private function linkExam(int $user, int $question): void
    {
        $exam = DB::table('exams')->insertGetId(['user_id' => $user, 'title' => 'Đề lưu', 'type' => 'custom', 'settings' => '{}']);
        DB::table('exam_questions')->insert([
            'exam_id' => $exam, 'question_id' => $question,
            'question_revision_id' => DB::table('question_revisions')->where('question_id', $question)->value('id'),
            'topic_name' => 'Chủ đề', 'position' => 1, 'option_order' => '["A","B","C","D"]', 'correct_option_at_creation' => 'A',
        ]);
    }
}
