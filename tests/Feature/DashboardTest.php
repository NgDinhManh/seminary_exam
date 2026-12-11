<?php

namespace Tests\Feature;

use App\Models\User;
use App\QuestionWriter;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_new_account_can_open_the_dashboard_with_no_activity(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Dashboard')
            ->where('days', 30)->where('type', 'all')
            ->where('openAttempt', null)->where('latestResult', null)
            ->where('pending.documents', 0)->where('pending.questions', 0)
            ->where('bank.ready', 0)->has('activity', 5)->has('recentActivity', 0)->has('recentResults', 0));
    }

    public function test_dashboard_uses_owned_history_and_current_scores_with_bangkok_dates(): void
    {
        $this->withoutVite()->actingAs($user = User::factory()->create());
        $this->travelTo(Carbon::parse('2026-12-10 01:00:00', 'UTC'));
        $other = User::factory()->create();
        $topic = DB::table('topics')->insertGetId(['name' => 'Giáo lý']);
        $archivedTopic = DB::table('topics')->insertGetId(['name' => 'Chủ đề cũ', 'archived_at' => now()]);
        $writer = new QuestionWriter;
        $content = ['topic_id' => $topic, 'status' => 'ready', 'prompt' => 'Câu mẫu',
            'option_a' => 'Một', 'option_b' => 'Hai', 'option_c' => 'Ba', 'option_d' => 'Bốn', 'correct_option' => 'A'];
        $corrected = $writer->save($content);
        $blank = $writer->save($content);
        $writer->save([...$content, 'status' => 'unanswered', 'correct_option' => null]);
        $writer->save([...$content, 'status' => 'draft']);
        DB::table('questions')->where('id', $blank)->update(['archived_at' => now()]);
        DB::table('questions')->insert(['topic_id' => $archivedTopic, 'status' => 'draft']);

        $exam = $this->exam($user, 'Đề đã nộp', '2026-12-09 17:00:00');
        $beforeMidnight = $this->exam($user, 'Đề trước nửa đêm', '2026-12-09 16:59:59');
        $oldExam = $this->exam($user, 'Đề cũ', '2026-11-20 00:00:00');
        $review = $this->exam($user, 'Ôn lại', '2026-12-09 17:01:00', true);
        $otherExam = $this->exam($other, 'Đề của tài khoản khác', '2026-12-09 17:02:00');
        $attempt = DB::table('exam_attempts')->insertGetId([
            'exam_id' => $exam, 'started_at' => '2026-12-09 17:05:00', 'submitted_at' => '2026-12-09 17:25:00', 'original_correct_count' => 0,
        ]);
        $open = DB::table('exam_attempts')->insertGetId([
            'exam_id' => $exam, 'started_at' => '2026-12-10 00:01:00', 'expires_at' => '2026-12-10 02:00:00',
        ]);
        DB::table('exam_attempts')->insert([
            ['exam_id' => $beforeMidnight, 'started_at' => '2026-12-10 00:15:00', 'expires_at' => '2026-12-10 00:45:00', 'submitted_at' => null],
            ['exam_id' => $review, 'started_at' => '2026-12-09 17:05:00', 'expires_at' => null, 'submitted_at' => '2026-12-09 17:15:00'],
            ['exam_id' => $otherExam, 'started_at' => '2026-12-09 17:40:00', 'expires_at' => null, 'submitted_at' => '2026-12-09 17:50:00'],
            ['exam_id' => $oldExam, 'started_at' => '2026-11-22 00:00:00', 'expires_at' => null, 'submitted_at' => '2026-11-22 00:10:00'],
        ]);
        $revision = DB::table('question_revisions')->where('question_id', $corrected)->value('id');
        $writer->correct($corrected, $revision, $revision.':0', 'B', 'Đã đối chiếu nguồn');
        foreach ([$corrected, $blank] as $position => $question) {
            $id = DB::table('exam_questions')->insertGetId([
                'exam_id' => $exam, 'question_id' => $question,
                'question_revision_id' => DB::table('question_revisions')->where('question_id', $question)->value('id'),
                'topic_name' => 'Giáo lý', 'position' => $position + 1, 'option_order' => '["A","B","C","D"]', 'correct_option_at_creation' => 'A',
            ]);
            if ($question === $corrected) {
                foreach ([$attempt, $open] as $attemptId) {
                    DB::table('exam_answers')->insert(['exam_id' => $exam, 'exam_attempt_id' => $attemptId, 'exam_question_id' => $id, 'selected_option' => 'B']);
                }
            }
        }
        foreach ([$user, $other] as $owner) {
            $document = DB::table('document_imports')->insertGetId([
                'user_id' => $owner->id, 'original_name' => 'Nguồn '.$owner->id, 'storage_path' => 'word-imports/test.docx',
                'format' => 'docx', 'created_at' => '2026-12-09 18:00:00',
            ]);
            DB::table('document_import_items')->insert(['document_import_id' => $document, 'position' => 1, 'candidate' => '{}']);
        }
        DB::table('document_imports')->insert([
            'user_id' => $user->id, 'original_name' => 'Nguồn đã xóa', 'storage_path' => '', 'format' => 'docx',
            'created_at' => '2026-12-09 18:00:00', 'deleted_at' => now(),
        ]);
        DB::table('exam_exports')->insert([
            'exam_id' => $exam, 'format' => 'pdf', 'layout' => 'separate_answer_key', 'files' => '{"exam":"one.pdf","answer_key":"two.pdf"}',
            'created_at' => '2026-12-09 18:10:00',
        ]);

        $this->get('/?days=7&type=custom')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Dashboard')
            ->where('openAttempt.id', $open)->where('openAttempt.answered', 1)->where('openAttempt.total', 2)
            ->where('pending.documents', 1)->where('pending.questions', 1)
            ->where('bank.ready', 1)->where('bank.unanswered', 1)->where('bank.draft', 2)->where('bank.archived', 1)
            ->has('topics', 1)->where('topics.0.archived', 1)
            ->where('latestResult.id', $attempt)->where('latestResult.correct', 1)->where('latestResult.total', 2)
            ->has('activity', 7)->where('activity.5.exam', 1)
            ->where('activity.6', ['start' => '10/12', 'end' => '10/12', 'exam' => 2, 'import' => 1, 'attempt' => 2, 'export' => 1])
            ->has('recentResults', 1)->where('recentResults.0.id', $attempt)
            ->has('recentActivity', 5)->where('recentActivity.0.url', '/exams/'.$exam));

        $this->get('/?days=30&type=review')->assertInertia(fn (Assert $page) => $page
            ->has('recentResults', 1)->where('recentResults.0.type', 'review')->has('activity', 5));
        $this->get('/?days=90')->assertInertia(fn (Assert $page) => $page->has('recentResults', 3)->has('activity', 13));

        DB::table('exam_exports')->where('exam_id', $exam)->delete();
        $this->get('/?days=7')->assertInertia(fn (Assert $page) => $page->where('activity.6.export', 0));
    }

    private function exam(User $user, string $title, string $createdAt, bool $review = false): int
    {
        return DB::table('exams')->insertGetId([
            'user_id' => $user->id, 'title' => $title, 'type' => 'custom', 'settings' => '{}',
            'is_mistake_review' => $review, 'created_at' => $createdAt,
        ]);
    }
}
