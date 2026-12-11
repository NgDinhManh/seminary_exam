<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExamPracticeTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_online_attempt_hides_answers_until_submission_and_retries_the_same_snapshot(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $topic = DB::table('topics')->insertGetId(['name' => 'Giáo lý']);
        $this->addQuestion($topic, 'Câu thứ nhất');
        $this->addQuestion($topic, 'Câu thứ hai');
        $url = $this->location($this->post('/exams', $this->settings($topic, 2)));
        $exam = DB::table('exams')->first();
        $rows = DB::table('exam_questions')->orderBy('position')->get();
        DB::table('exam_questions')->where('id', $rows[0]->id)->update(['option_order' => '["D","B","A","C"]']);

        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->component('ExamTake')
            ->where('questions.0.options.C', 'Lựa chọn đúng')
            ->missing('questions.0.correct')->missing('questions.0.explanation'));

        $this->patchJson($url.'/answer', ['question_id' => $rows[0]->id, 'selected_option' => 'C', 'marked' => true])->assertOk();
        $this->patchJson($url.'/answer', ['question_id' => $rows[1]->id, 'selected_option' => 'B'])->assertOk();
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('questions.0.selected', 'C')->where('attempt.marked', [1]));

        $revision = DB::table('question_revisions')->find($rows[0]->question_revision_id);
        DB::table('question_revisions')->insert([
            'question_id' => $revision->question_id, 'version' => 2, 'prompt' => 'Nội dung mới trong ngân hàng',
            'option_a' => 'Nội dung mới', 'option_b' => 'B', 'option_c' => 'C', 'option_d' => 'D', 'correct_option' => 'A',
        ]);
        $this->post($url.'/submit')->assertRedirect($url);
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->component('ExamResult')->where('attempt.original_score', 1)
            ->where('questions.data.0.prompt', $revision->prompt)
            ->where('questions.data.0.correct', 'C')->where('questions.data.0.explanation', 'Giải thích'));
        $this->get('/exams')->assertInertia(fn (Assert $page) => $page->missing('exams.data.0.attempts'));
        $this->get('/exams/'.$exam->id)->assertInertia(fn (Assert $page) => $page
            ->where('attempts.data.0.score', 1)->where('attempts.data.0.status', 'submitted'));

        $retry = $this->location($this->post('/exams/'.$exam->id.'/retry'));
        $this->get($retry)->assertInertia(fn (Assert $page) => $page
            ->where('questions.0.prompt', $revision->prompt)->where('questions.0.options.C', 'Lựa chọn đúng')
            ->where('questions.0.selected', null));
        $this->assertDatabaseCount('exams', 1);
        $this->assertDatabaseHas('exams', ['id' => $exam->id, 'counted_at' => $exam->counted_at]);

        $mistakes = $this->location($this->post($url.'/mistakes'));
        $this->get($mistakes)->assertInertia(fn (Assert $page) => $page
            ->where('attempt.title', 'Ôn lại câu sai · Đề ôn tập tùy chọn')->has('questions', 1));
        $this->assertDatabaseHas('exams', ['is_mistake_review' => true, 'counted_at' => null]);

        $correctionUrl = '/questions/'.$revision->question_id.'/correction';
        $this->get($correctionUrl.'?revision='.$revision->id)->assertInertia(fn (Assert $page) => $page
            ->has('revisions', 2)->where('revision.prompt', $revision->prompt)->where('revision.correct_option', 'A'));
        $this->post($correctionUrl, [
            'revision_id' => $revision->id, 'answer_version' => $revision->id.':0',
            'correct_option' => 'D', 'reason' => 'Đối chiếu phiên bản đã dùng trong đề',
        ])->assertSessionHasNoErrors();

        $this->get($url)->assertInertia(fn (Assert $page) => $page->component('ExamResult')
            ->where('attempt.original_score', 1)->where('summary.correct', 0)
            ->where('questions.data.0.correct', 'A')->where('questions.data.0.was_correct_at_submission', true));
        $this->get('/exams/'.$exam->id.'/questions')->assertInertia(fn (Assert $page) => $page->where('questions.data.0.correct', 'A'));
        $this->get($correctionUrl)->assertInertia(fn (Assert $page) => $page->where('revision.correct_option', 'A')->has('history', 0));
        $this->assertDatabaseHas('exams', ['id' => $exam->id, 'counted_at' => $exam->counted_at]);

        $this->patchJson($retry.'/answer', ['question_id' => $rows[0]->id, 'selected_option' => 'A'])->assertOk();
        $this->post($retry.'/submit')->assertRedirect($retry);
        $this->get($retry)->assertInertia(fn (Assert $page) => $page->where('attempt.original_score', 1)->where('summary.correct', 1)
            ->missing('questions.data.0.was_correct_at_submission'));
        $this->get('/exams/'.$exam->id)->assertInertia(fn (Assert $page) => $page
            ->where('attempts.data.0.score', 1)->where('attempts.data.0.original_score', 1)
            ->where('attempts.data.1.score', 0)->where('attempts.data.1.original_score', 1));
    }

    public function test_quota_template_requires_exactly_100_and_generates_with_saved_topic_counts(): void
    {
        $this->withoutVite()->actingAs($user = User::factory()->create());
        $first = DB::table('topics')->insertGetId(['name' => 'Kinh Thánh']);
        $second = DB::table('topics')->insertGetId(['name' => 'Tiếng Anh']);
        $payload = [
            ...$this->settings($first, 10), 'mode' => 'quota', 'type' => 'standard', 'name' => 'Mẫu ôn',
            'topics' => [['topic_id' => $first, 'count' => 65], ['topic_id' => $second, 'count' => 34]],
        ];
        $this->post('/exam-templates', $payload)->assertSessionHasErrors('total');
        $payload['topics'][1]['count'] = 35;
        $this->post('/exam-templates', $payload)->assertSessionHasNoErrors();
        $this->post('/exams', $payload)->assertSessionHasErrors('availability');
        $this->assertDatabaseCount('exams', 0);

        foreach (range(1, 100) as $number) {
            $this->addQuestion($number <= 65 ? $first : $second, 'Câu '.$number);
        }
        $template = DB::table('exam_templates')->where('user_id', $user->id)->value('id');
        $this->get('/exams/create')->assertInertia(fn (Assert $page) => $page
            ->where('templates.0.settings.total', 100)->where('templates.0.settings.topics.1.count', 35));

        $this->post('/exams', [...$payload, 'template_id' => $template])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('exams', ['type' => 'standard', 'exam_template_id' => $template]);
        $this->assertDatabaseCount('exam_questions', 100);
        $this->assertSame(65, DB::table('exam_questions')->where('topic_name', 'Kinh Thánh')->count());
        $this->assertDatabaseHas('exam_questions', ['position' => 66, 'topic_name' => 'Tiếng Anh']);
    }

    public function test_selection_uses_the_chosen_type_or_the_total_of_both_types(): void
    {
        $this->actingAs($user = User::factory()->create());
        $topic = DB::table('topics')->insertGetId(['name' => 'Giáo lý']);
        $first = $this->addQuestion($topic, 'X');
        $second = $this->addQuestion($topic, 'Y');

        DB::table('exam_question_usage')->insert([
            ['user_id' => $user->id, 'question_id' => $first, 'type' => 'standard', 'uses' => 2],
            ['user_id' => $user->id, 'question_id' => $second, 'type' => 'custom', 'uses' => 1],
        ]);
        foreach ([['standard', $first], ['standard', $first], ['custom', $second]] as [$type, $question]) {
            $exam = DB::table('exams')->insertGetId([
                'user_id' => $user->id, 'title' => 'Đề trước', 'type' => $type, 'settings' => '{}', 'counted_at' => now(),
            ]);
            DB::table('exam_questions')->insert([
                'exam_id' => $exam, 'question_id' => $question,
                'question_revision_id' => DB::table('question_revisions')->where('question_id', $question)->value('id'),
                'topic_name' => 'Giáo lý', 'position' => 1, 'option_order' => '["A","B","C","D"]', 'correct_option_at_creation' => 'A',
            ]);
        }

        $this->post('/exams', $this->settings($topic))->assertSessionHasNoErrors();
        $this->assertSame($first, DB::table('exam_questions')->latest('id')->value('question_id'));
        $this->post('/exams', [...$this->settings($topic), 'scope' => 'all'])->assertSessionHasNoErrors();
        $this->assertSame($second, DB::table('exam_questions')->latest('id')->value('question_id'));
    }

    public function test_expired_attempt_rejects_late_answer_and_keeps_the_original_deadline(): void
    {
        $this->freezeTime();
        $owner = User::factory()->create();
        $this->withoutVite()->actingAs($owner);
        $topic = DB::table('topics')->insertGetId(['name' => 'Tiếng Anh']);
        $this->addQuestion($topic, 'Question');
        $url = $this->location($this->post('/exams', [...$this->settings($topic), 'minutes' => 1]));
        $question = DB::table('exam_questions')->value('id');
        $exam = DB::table('exams')->value('id');
        $deadline = DB::table('exam_attempts')->value('expires_at');

        $this->patchJson($url.'/answer', ['question_id' => $question, 'selected_option' => 'A'])->assertOk();
        $this->travel(30)->seconds();
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('attempt.remaining_seconds', 30));
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $this->post('/exams/'.$exam.'/retry')->assertNotFound();
        $this->patchJson($url.'/answer', ['question_id' => $question, 'selected_option' => 'B'])->assertNotFound();
        $this->travel(31)->seconds();

        $this->actingAs($owner)->patchJson($url.'/answer', ['question_id' => $question, 'selected_option' => 'B'])->assertConflict();
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->component('ExamResult')->where('attempt.original_score', 1)->where('questions.data.0.selected', 'A'));
        $this->assertDatabaseHas('exam_attempts', ['submitted_at' => $deadline, 'expires_at' => $deadline]);
    }

    public function test_result_pages_filter_multiple_statuses_and_history_can_start_review(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $topic = DB::table('topics')->insertGetId(['name' => 'Kinh Thánh']);
        foreach (range(1, 13) as $number) {
            $this->addQuestion($topic, 'Câu '.$number);
        }

        $url = $this->location($this->post('/exams', [...$this->settings($topic, 13), 'title' => 'Ôn tuần 1']));
        $questions = DB::table('exam_questions')->orderBy('position')->get();
        $this->patchJson($url.'/answer', ['question_id' => $questions[0]->id, 'selected_option' => 'A'])->assertOk();
        $this->patchJson($url.'/answer', ['question_id' => $questions[1]->id, 'selected_option' => 'B'])->assertOk();
        $this->post($url.'/submit')->assertRedirect($url);
        $filter = http_build_query(['status' => ['correct', 'blank'], 'page' => 2]);

        $this->get($url.'?'.$filter)->assertInertia(fn (Assert $page) => $page
            ->where('summary.correct', 1)->where('summary.incorrect', 1)->where('summary.blank', 11)
            ->where('questions.total', 12)->where('questions.current_page', 2)
            ->has('questions.data', 2)->where('questions.data.0.selected', null)
            ->where('filters', ['correct', 'blank']));
        $exam = DB::table('exams')->value('id');
        $this->get('/exams/'.$exam)->assertInertia(fn (Assert $page) => $page
            ->where('exam.title', 'Ôn tuần 1')->where('exam.question_count', 13)
            ->where('topics.0.topic_name', 'Kinh Thánh')->where('topics.0.question_count', 13)
            ->where('attempts.data.0.incorrect', 1)->where('attempts.data.0.blank', 11));

        $review = $this->location($this->post($url.'/mistakes', ['kind' => 'both']));
        $this->get($review)->assertInertia(fn (Assert $page) => $page->has('questions', 12));
        $this->assertDatabaseHas('exams', ['title' => 'Ôn lại câu sai và bỏ trống · Ôn tuần 1', 'counted_at' => null]);
    }

    public function test_used_exam_keeps_attempt_deadline_and_snapshot_while_unused_copy_can_be_deleted(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $topic = DB::table('topics')->insertGetId(['name' => 'Giáo lý']);
        $this->addQuestion($topic, 'Câu thử');
        $attempt = $this->location($this->post('/exams', [...$this->settings($topic), 'minutes' => 1]));
        $exam = DB::table('exams')->first();
        $deadline = DB::table('exam_attempts')->value('expires_at');
        $configuration = ['title' => 'Tên đã sửa', 'minutes' => 4, 'order' => 'grouped', 'shuffle_options' => false];

        $this->patch('/exams/'.$exam->id, $configuration)->assertRedirect('/exams');
        $this->assertDatabaseHas('exams', ['id' => $exam->id, 'title' => 'Tên đã sửa', 'time_limit_seconds' => 240]);
        $this->assertDatabaseHas('exam_attempts', ['expires_at' => $deadline]);
        $this->patch('/exams/'.$exam->id, [...$configuration, 'title' => 'Bản xáo trộn', 'shuffle_options' => true])->assertRedirect('/exams');

        $copy = DB::table('exams')->where('title', 'Bản xáo trộn')->first();
        $this->assertNull($copy->counted_at);
        $this->assertDatabaseHas('exam_questions', ['exam_id' => $exam->id, 'option_order' => '["A","B","C","D"]']);
        $this->assertDatabaseCount('exam_attempts', 1);
        $deleteUrl = '/exams/'.$copy->id.'/deletion';
        $preview = $this->get($deleteUrl.'?kind=exam');
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->delete($deleteUrl, ['kind' => 'exam', 'token' => $preview->inertiaProps('token'), 'password' => 'password', 'confirmation' => 'XÓA'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('exams', ['id' => $copy->id]);

        $this->get('/exams/'.$exam->id.'/deletion?kind=exam')->assertSessionHasErrors('deletion');
        $this->patch('/exams/'.$exam->id.'/archive', ['archived' => true])->assertSessionHasNoErrors();
        $this->get('/exams')->assertInertia(fn (Assert $page) => $page->has('exams.data', 0));
        $this->get('/exams?archived=1')->assertInertia(fn (Assert $page) => $page->where('exams.data.0.id', $exam->id));
        $this->get($attempt)->assertInertia(fn (Assert $page) => $page->component('ExamTake'));
        $this->patch('/exams/'.$exam->id.'/archive', ['archived' => false])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('exams', ['id' => $exam->id, 'archived_at' => null, 'counted_at' => $exam->counted_at]);
    }

    public function test_saved_template_can_be_listed_applied_renamed_and_deleted_by_its_owner(): void
    {
        $this->withoutVite()->actingAs($owner = User::factory()->create());
        $topic = DB::table('topics')->insertGetId(['name' => 'Giáo lý']);
        $payload = [
            ...$this->settings($topic), 'name' => 'Mẫu A', 'mode' => 'quota',
            'topics' => [['topic_id' => $topic, 'count' => 100]],
        ];

        $this->post('/exam-templates', $payload)->assertSessionHasNoErrors();
        $id = DB::table('exam_templates')->value('id');
        $this->get('/exam-templates')->assertInertia(fn (Assert $page) => $page
            ->component('ExamTemplates')->where('templates.data.0.name', 'Mẫu A'));
        $this->get('/exams/create?template='.$id)->assertInertia(fn (Assert $page) => $page
            ->where('selectedTemplate', $id)->where('templates.0.settings.total', 100));
        $this->actingAs(User::factory()->create())->get('/exams/create?template='.$id)->assertNotFound();
        $this->delete('/exam-templates/'.$id)->assertNotFound();
        $this->actingAs($owner)->patch('/exam-templates/'.$id, [...$payload, 'name' => 'Mẫu B'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('exam_templates', ['id' => $id, 'name' => 'Mẫu B']);
        $this->delete('/exam-templates/'.$id)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('exam_templates', ['id' => $id]);
    }

    public function test_exam_list_combines_search_type_topics_and_sort_and_details_stay_private(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->withoutVite()->actingAs($owner);
        $topic = DB::table('topics')->insertGetId(['name' => 'Tên chủ đề hiện tại']);
        $question = $this->addQuestion($topic, 'Câu thử');
        $revision = DB::table('question_revisions')->where('question_id', $question)->value('id');

        $recent = $this->addExamSnapshot($owner->id, 'Ôn mới', 'custom', '2026-01-10 10:00:00', 'Kinh Thánh', $question, $revision);
        $old = $this->addExamSnapshot($owner->id, 'Ôn cũ', 'custom', '2026-01-01 10:00:00', 'Giáo lý', $question, $revision);
        $this->addExamSnapshot($owner->id, 'Ôn chuẩn', 'standard', '2026-01-05 10:00:00', 'Giáo lý', $question, $revision);
        $this->addExamSnapshot($owner->id, 'Đề luyện', 'custom', '2026-01-08 10:00:00', 'Giáo lý', $question, $revision);
        $this->addExamSnapshot($owner->id, 'Ôn Xã hội', 'custom', '2026-01-12 10:00:00', 'Xã hội', $question, $revision);
        $private = $this->addExamSnapshot($other->id, 'Ôn riêng', 'custom', '2026-01-02 10:00:00', 'Nội dung riêng', $question, $revision);

        $query = ['search' => 'Ôn', 'type' => 'custom', 'topics' => ['Giáo lý', 'Kinh Thánh'], 'sort' => 'oldest'];
        $this->get('/exams?'.http_build_query($query))->assertInertia(fn (Assert $page) => $page
            ->component('ExamHistory')->has('exams.data', 2)
            ->where('exams.data.0.id', $old)->where('exams.data.1.id', $recent)
            ->where('exams.data.0.type', 'custom')->where('exams.data.0.question_count', 1)
            ->missing('exams.data.0.attempts')->where('topics', ['Giáo lý', 'Kinh Thánh', 'Xã hội']));
        $this->get('/exams?'.http_build_query([...$query, 'sort' => 'newest']))->assertInertia(fn (Assert $page) => $page
            ->where('exams.data.0.id', $recent));
        $this->get('/exams/'.$old)->assertInertia(fn (Assert $page) => $page
            ->component('ExamDetail')->where('topics.0.topic_name', 'Giáo lý')
            ->where('topics.0.question_count', 1)->has('attempts.data', 0));
        $this->get('/exams/'.$private)->assertNotFound();
    }

    public function test_exam_list_filters_inclusive_creation_dates_in_the_display_timezone(): void
    {
        $owner = User::factory()->create();
        $this->withoutVite()->actingAs($owner);
        $topic = DB::table('topics')->insertGetId(['name' => 'Giáo lý']);
        $question = $this->addQuestion($topic, 'Câu thử');
        $revision = DB::table('question_revisions')->where('question_id', $question)->value('id');

        $this->addExamSnapshot($owner->id, 'Trước ngày lọc', 'custom', '2026-12-08 16:59:59', 'Giáo lý', $question, $revision);
        $start = $this->addExamSnapshot($owner->id, 'Đầu ngày', 'custom', '2026-12-08 17:00:00', 'Giáo lý', $question, $revision);
        $end = $this->addExamSnapshot($owner->id, 'Cuối ngày', 'custom', '2026-12-09 16:59:59', 'Giáo lý', $question, $revision);
        $this->addExamSnapshot($owner->id, 'Ngày tiếp theo', 'custom', '2026-12-09 17:00:00', 'Giáo lý', $question, $revision);

        $this->get('/exams?from_date=2026-12-09&to_date=2026-12-09&sort=oldest')
            ->assertInertia(fn (Assert $page) => $page->component('ExamHistory')
                ->has('exams.data', 2)->where('exams.data.0.id', $start)->where('exams.data.1.id', $end)
                ->where('filters.from_date', '2026-12-09')->where('filters.to_date', '2026-12-09'));
        $this->get('/exams?to_date=2026-12-09')->assertInertia(fn (Assert $page) => $page->has('exams.data', 3));
        $this->get('/exams?from_date=2026-12-09')->assertInertia(fn (Assert $page) => $page->has('exams.data', 3));
        $this->get('/exams?from_date=2026-12-09&to_date=2026-12-08')->assertSessionHasErrors('to_date');
    }

    public function test_exam_questions_are_private_paginated_and_filter_the_saved_snapshot(): void
    {
        $owner = User::factory()->create();
        $this->withoutVite()->actingAs($owner);
        $topic = DB::table('topics')->insertGetId(['name' => 'Chủ đề hiện tại']);
        $first = $this->addQuestion($topic, 'Câu hỏi mẫu');
        $revision = DB::table('question_revisions')->where('question_id', $first)->value('id');
        $exam = $this->addExamSnapshot($owner->id, 'Đề đã lưu', 'custom', '2026-12-09 09:00:00', 'Giáo lý', $first, $revision);
        for ($position = 2; $position <= 12; $position++) {
            $question = $this->addQuestion($topic, 'Câu hỏi mẫu '.$position);
            DB::table('exam_questions')->insert([
                'exam_id' => $exam, 'question_id' => $question, 'position' => $position,
                'question_revision_id' => DB::table('question_revisions')->where('question_id', $question)->value('id'),
                'topic_name' => $position === 12 ? 'Kinh Thánh' : 'Giáo lý',
                'option_order' => '["C","A","D","B"]', 'correct_option_at_creation' => 'A',
            ]);
        }

        DB::table('answer_corrections')->insert([
            'question_revision_id' => DB::table('exam_questions')->where('exam_id', $exam)->where('position', 11)->value('question_revision_id'),
            'previous_correct_option' => 'A', 'correct_option' => 'D', 'reason' => 'Đính chính sau khi tạo đề',
        ]);

        $url = '/exams/'.$exam.'/questions';
        $this->get($url)->assertInertia(fn (Assert $page) => $page->component('ExamQuestions')
            ->where('exam.title', 'Đề đã lưu')->where('topics', ['Giáo lý', 'Kinh Thánh'])
            ->has('questions.data', 10)->where('questions.total', 12)->where('questions.data.0.position', 1)
            ->where('showAnswers', true)->where('questions.data.0.correct', 'A')->missing('questions.data.0.selected'));
        $this->get($url.'?'.http_build_query(['search' => 'Câu hỏi mẫu', 'topic' => 'Giáo lý', 'page' => 2]))
            ->assertInertia(fn (Assert $page) => $page->where('questions.current_page', 2)
                ->has('questions.data', 1)->where('questions.data.0.position', 11)
                ->where('questions.data.0.options.A', 'Lựa chọn 3')->where('questions.data.0.options.B', 'Lựa chọn đúng')
                ->where('questions.data.0.correct', 'C')
                ->where('filters.topic', 'Giáo lý')->where('filters.search', 'Câu hỏi mẫu'));
        $this->get($url.'?page=2&show_answers=0')->assertInertia(fn (Assert $page) => $page
            ->where('showAnswers', false)->where('questions.current_page', 2)
            ->missing('questions.data.0.correct')->missing('questions.data.1.correct')
            ->where('questions.prev_page_url', fn (string $url): bool => str_contains($url, 'show_answers=0')));
        $this->get($url.'?'.http_build_query(['search' => 'mẫu 12', 'topic' => 'Giáo lý']))
            ->assertInertia(fn (Assert $page) => $page->has('questions.data', 0));
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
    }

    private function addExamSnapshot(int $user, string $title, string $type, string $created, string $topic, int $question, int $revision): int
    {
        $exam = DB::table('exams')->insertGetId([
            'user_id' => $user, 'title' => $title, 'type' => $type, 'settings' => '{}', 'created_at' => $created,
        ]);
        DB::table('exam_questions')->insert([
            'exam_id' => $exam, 'question_id' => $question, 'question_revision_id' => $revision,
            'topic_name' => $topic, 'position' => 1, 'option_order' => '["A","B","C","D"]', 'correct_option_at_creation' => 'A',
        ]);

        return $exam;
    }

    private function location(TestResponse $response): string
    {
        $response->assertSessionHasNoErrors()->assertRedirect();

        return parse_url($response->headers->get('Location'), PHP_URL_PATH);
    }

    private function settings(int $topic, int $total = 1): array
    {
        return [
            'type' => 'custom', 'mode' => 'total', 'total' => $total, 'topics' => [['topic_id' => $topic]],
            'scope' => 'current', 'order' => 'grouped', 'shuffle_options' => false,
        ];
    }

    private function addQuestion(int $topic, string $prompt): int
    {
        $id = DB::table('questions')->insertGetId(['topic_id' => $topic, 'status' => 'ready']);
        DB::table('question_revisions')->insert([
            'question_id' => $id, 'version' => 1, 'prompt' => $prompt, 'option_a' => 'Lựa chọn đúng',
            'option_b' => 'Lựa chọn 2', 'option_c' => 'Lựa chọn 3', 'option_d' => 'Lựa chọn 4',
            'correct_option' => 'A', 'explanation' => 'Giải thích',
        ]);

        return $id;
    }
}
