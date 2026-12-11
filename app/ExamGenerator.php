<?php

namespace App;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExamGenerator
{
    public function settings(array $input): array
    {
        $validated = Validator::make($input, [
            'type' => ['required', Rule::in(['standard', 'custom'])],
            'mode' => ['required', Rule::in(['total', 'quota'])],
            'total' => ['nullable', 'required_if:mode,total', 'integer', 'min:1'],
            'topics' => ['required', 'array', 'list', 'min:1'],
            'topics.*' => ['required', 'array:topic_id,count'],
            'topics.*.topic_id' => ['required', 'integer', 'distinct', Rule::exists('topics', 'id')->whereNull('archived_at')],
            'topics.*.count' => ['nullable', 'required_if:mode,quota', 'integer', 'min:1'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'scope' => ['required', Rule::in(['current', 'all'])],
            'order' => ['required', Rule::in(['grouped', 'shuffled'])],
            'shuffle_options' => ['required', 'boolean'],
        ], [
            'topics.required' => 'Hãy chọn ít nhất một chủ đề.',
            'topics.*.topic_id.exists' => 'Chủ đề này đã lưu trữ hoặc không còn tồn tại.',
            'topics.*.count.required_if' => 'Hãy điền chỉ tiêu cho chủ đề đã chọn.',
            'total.required_if' => 'Hãy nhập số câu.',
        ])->validate();

        $topics = array_map(fn (array $topic): array => [
            'topic_id' => (int) $topic['topic_id'],
            'count' => $validated['mode'] === 'quota' ? (int) $topic['count'] : null,
        ], $validated['topics']);
        $total = $validated['mode'] === 'quota' ? array_sum(array_column($topics, 'count')) : (int) $validated['total'];

        if ($validated['type'] === 'standard' && ($validated['mode'] !== 'quota' || $total !== 100)) {
            throw ValidationException::withMessages(['total' => 'Đề chuẩn phải có chỉ tiêu từng chủ đề với tổng đúng 100 câu.']);
        }

        return [
            ...$validated,
            'topics' => $topics,
            'total' => $total,
            'minutes' => isset($validated['minutes']) ? (int) $validated['minutes'] : null,
            'shuffle_options' => (bool) $validated['shuffle_options'],
        ];
    }

    public function generate(int $user, array $settings, ?int $template = null, ?string $title = null): int
    {
        return DB::transaction(function () use ($user, $settings, $template, $title): int {
            DB::table('users')->where('id', $user)->update(['updated_at' => DB::raw('updated_at')]);

            $topics = array_column($settings['topics'], 'topic_id');
            $usage = DB::table('exam_question_usage')->where('user_id', $user)
                ->when($settings['scope'] === 'current', fn ($query) => $query->where('type', $settings['type']))
                ->select('question_id')->selectRaw('SUM(uses) AS uses')->groupBy('question_id');
            $latest = DB::table('question_revisions')->select('question_id')
                ->selectRaw('MAX(id) AS revision_id')->groupBy('question_id');
            $corrections = DB::table('answer_corrections')->select('question_revision_id')
                ->selectRaw('MAX(id) AS correction_id')->groupBy('question_revision_id');

            $eligible = DB::table('questions')
                ->joinSub($latest, 'latest', 'latest.question_id', '=', 'questions.id')
                ->join('question_revisions as revisions', 'revisions.id', '=', 'latest.revision_id')
                ->leftJoinSub($corrections, 'corrections', 'corrections.question_revision_id', '=', 'revisions.id')
                ->leftJoin('answer_corrections as correction', 'correction.id', '=', 'corrections.correction_id')
                ->join('topics', 'topics.id', '=', 'questions.topic_id')
                ->leftJoinSub($usage, 'usage', 'usage.question_id', '=', 'questions.id')
                ->whereIn('questions.status', ($settings['allow_unanswered'] ?? false) ? ['ready', 'unanswered'] : ['ready'])
                ->whereNull('questions.archived_at')->whereNull('topics.archived_at')->whereIn('topics.id', $topics)
                ->whereNotNull(['revisions.option_a', 'revisions.option_b', 'revisions.option_c', 'revisions.option_d'])
                ->when(! ($settings['allow_unanswered'] ?? false), fn ($query) => $query->whereRaw('COALESCE(correction.correct_option, revisions.correct_option) IS NOT NULL'))
                ->select('questions.id as question_id', 'revisions.id as question_revision_id', 'topics.id as topic_id', 'topics.name as topic_name')
                ->selectRaw('COALESCE(correction.correct_option, revisions.correct_option) AS correct_option_at_creation')
                ->selectRaw('COALESCE(usage.uses, 0) AS uses')->get()->shuffle()->sortBy('uses')->values();

            if ($settings['mode'] === 'quota') {
                $byTopic = $eligible->groupBy('topic_id');
                $names = DB::table('topics')->whereIn('id', $topics)->pluck('name', 'id');
                $picked = collect();
                $shortages = [];
                foreach ($settings['topics'] as $topic) {
                    $pool = $byTopic->get($topic['topic_id'], collect());
                    if ($pool->count() < $topic['count']) {
                        $shortages[] = ($names[$topic['topic_id']] ?? 'Chủ đề đã chọn').' cần '.$topic['count'].' câu, hiện có '.$pool->count().' câu.';
                    }
                    $picked = $picked->concat($pool->take($topic['count']));
                }
                if ($shortages !== []) {
                    throw ValidationException::withMessages(['availability' => implode(' ', $shortages)]);
                }
            } else {
                if ($eligible->count() < $settings['total']) {
                    throw ValidationException::withMessages(['availability' => 'Bạn chọn '.$settings['total'].' câu, hiện có '.$eligible->count().' câu đủ điều kiện.']);
                }
                $picked = $eligible->take($settings['total']);
            }

            $topicOrder = array_flip($topics);
            $ordered = $settings['order'] === 'shuffled'
                ? $picked->shuffle()
                : $picked->sortBy(fn (object $question): int => $topicOrder[$question->topic_id]);

            $exam = DB::table('exams')->insertGetId([
                'user_id' => $user,
                'exam_template_id' => $template,
                'title' => $title ?? ($settings['type'] === 'standard' ? 'Đề chuẩn 100 câu' : 'Đề ôn tập tùy chọn'),
                'type' => $settings['type'],
                'settings' => json_encode($settings, JSON_THROW_ON_ERROR),
                'time_limit_seconds' => $settings['minutes'] === null ? null : $settings['minutes'] * 60,
            ]);

            $this->insertQuestions($exam, $ordered->values()->map(fn (object $question): array => [
                'question_id' => $question->question_id,
                'question_revision_id' => $question->question_revision_id,
                'topic_name' => $question->topic_name,
                'correct_option_at_creation' => $question->correct_option_at_creation,
                'option_order' => json_encode($settings['shuffle_options'] ? collect(QuestionWriter::OPTIONS)->shuffle()->all() : QuestionWriter::OPTIONS, JSON_THROW_ON_ERROR),
            ]));

            $this->recordUsage($user, $settings['type'], $ordered);

            return $exam;
        });
    }

    public function reviewMistakes(int $user, object $source, Collection $questions, ExamAttempts $attempts, string $title): int
    {
        if ($questions->isEmpty()) {
            throw ValidationException::withMessages(['review' => 'Lượt làm này không có câu thuộc nhóm đã chọn để ôn lại.']);
        }

        return DB::transaction(function () use ($user, $source, $questions, $attempts, $title): int {
            DB::table('exam_attempts')->where('id', $source->id)->update(['submitted_at' => DB::raw('submitted_at')]);
            $current = $attempts->find($user, $source->id);
            abort_if($current->is_mistake_review || $current->submitted_at === null, 404);

            $exam = DB::table('exams')->insertGetId([
                'user_id' => $user,
                'title' => $title,
                'type' => $source->type,
                'is_mistake_review' => true,
                'settings' => json_encode(['source_attempt_id' => $source->id], JSON_THROW_ON_ERROR),
            ]);

            $this->insertQuestions($exam, $questions->values()->map(fn (object $question): array => [
                'question_id' => $question->question_id,
                'question_revision_id' => $question->question_revision_id,
                'topic_name' => $question->topic_name,
                'correct_option_at_creation' => $question->correct_option,
                'option_order' => $question->option_order,
            ]));

            return $attempts->start($exam, $user);
        });
    }

    public function changeOrder(object $source, array $data, bool $copy): ?int
    {
        $settings = json_decode($source->settings, true, flags: JSON_THROW_ON_ERROR);
        $questions = DB::table('exam_questions')->where('exam_id', $source->id)->orderBy('position')->get();
        if ($data['order'] !== ($settings['order'] ?? 'grouped')) {
            $questions = $data['order'] === 'shuffled'
                ? $questions->shuffle()
                : $questions->groupBy('topic_name')->flatten(1);
        }
        $shuffleChanged = (bool) $data['shuffle_options'] !== (bool) ($settings['shuffle_options'] ?? false);
        $attributes = [
            'title' => $data['title'],
            'time_limit_seconds' => isset($data['minutes']) ? (int) $data['minutes'] * 60 : null,
            'settings' => json_encode([
                ...$settings,
                'order' => $data['order'],
                'shuffle_options' => (bool) $data['shuffle_options'],
                'minutes' => isset($data['minutes']) ? (int) $data['minutes'] : null,
            ], JSON_THROW_ON_ERROR),
        ];

        if ($copy) {
            $exam = DB::table('exams')->insertGetId([
                ...$attributes,
                'user_id' => $source->user_id,
                'exam_template_id' => $source->exam_template_id,
                'type' => $source->type,
                'is_mistake_review' => $source->is_mistake_review,
            ]);
        } else {
            $exam = $source->id;
            DB::table('exams')->where('id', $exam)->update($attributes);
            DB::table('exam_questions')->where('exam_id', $exam)->delete();
        }

        $this->insertQuestions($exam, $questions->values()->map(fn (object $question): array => [
            'question_id' => $question->question_id,
            'question_revision_id' => $question->question_revision_id,
            'topic_name' => $question->topic_name,
            'correct_option_at_creation' => $question->correct_option_at_creation,
            'option_order' => $shuffleChanged
                ? json_encode($data['shuffle_options'] ? collect(QuestionWriter::OPTIONS)->shuffle()->all() : QuestionWriter::OPTIONS, JSON_THROW_ON_ERROR)
                : $question->option_order,
        ]));

        if ($copy && ! $source->is_mistake_review) {
            $this->recordUsage($source->user_id, $source->type, $questions);
        }

        return $copy ? $exam : null;
    }

    private function recordUsage(int $user, string $type, Collection $questions): void
    {
        $questions->map(fn (object $question): array => [
            'user_id' => $user, 'question_id' => $question->question_id, 'type' => $type, 'uses' => 1,
        ])->chunk(50)->each(fn (Collection $rows) => DB::table('exam_question_usage')->upsert(
            $rows->all(), ['user_id', 'question_id', 'type'], ['uses' => DB::raw('exam_question_usage.uses + 1')],
        ));
    }

    private function insertQuestions(int $exam, Collection $questions): void
    {
        $questions->map(fn (array $question, int $index): array => [
            ...$question,
            'exam_id' => $exam,
            'position' => $index + 1,
        ])->chunk(50)->each(fn (Collection $rows) => DB::table('exam_questions')->insert($rows->all()));
    }
}
