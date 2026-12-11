<?php

namespace App\Http\Controllers;

use App\ExamAttempts;
use App\ExamGenerator;
use App\QuestionWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ExamAttemptController extends Controller
{
    public function show(Request $request, ExamAttempts $attempts, int $attempt): Response
    {
        $user = $request->user()->id;
        $record = $attempts->find($user, $attempt);
        if ($record->submitted_at === null && $attempts->expired($record)) {
            $attempts->finish($user, $attempt);
            $record = $attempts->find($user, $attempt);
        }

        $submitted = $record->submitted_at !== null;
        $questions = $attempts->questions($record)->map(function (object $question) use ($attempts, $submitted): array {
            $order = json_decode($question->option_order, true, flags: JSON_THROW_ON_ERROR);

            $row = [
                'id' => $question->id,
                'position' => $question->position,
                'prompt' => $question->prompt,
                'topic' => $question->topic_name,
                'options' => $attempts->displayOptions($question, $order),
                'selected' => $attempts->displayedOption($order, $question->selected_option),
            ];

            if ($submitted) {
                $row['correct'] = $attempts->displayedOption($order, $question->correct_option);
                $row['explanation'] = $question->explanation;
                $row['reference'] = $question->reference;
                if ($question->was_correct_at_submission !== null
                    && (bool) $question->was_correct_at_submission !== ($question->selected_option === $question->correct_option)) {
                    $row['was_correct_at_submission'] = (bool) $question->was_correct_at_submission;
                }
            }

            return $row;
        });

        $result = [];
        if ($submitted) {
            $filters = $request->validate([
                'status' => ['sometimes', 'array', 'list', 'max:3'],
                'status.*' => ['required', 'distinct', Rule::in(['correct', 'incorrect', 'blank'])],
            ])['status'] ?? [];
            $correct = $questions->filter(fn (array $question): bool => $question['selected'] === $question['correct'])->count();
            $blank = $questions->whereNull('selected')->count();
            $total = $questions->count();
            $matched = $questions->filter(function (array $question) use ($filters): bool {
                $status = $question['selected'] === null ? 'blank' : ($question['selected'] === $question['correct'] ? 'correct' : 'incorrect');

                return $filters === [] || in_array($status, $filters, true);
            });
            $page = LengthAwarePaginator::resolveCurrentPage();
            $result = [
                'filters' => $filters,
                'summary' => [
                    'total' => $total,
                    'correct' => $correct,
                    'blank' => $blank,
                    'incorrect' => $total - $correct - $blank,
                    'topics' => $questions->groupBy('topic')->map(fn ($rows, string $topic): array => [
                        'topic' => $topic,
                        'total' => $rows->count(),
                        'correct' => $rows->filter(fn (array $question): bool => $question['selected'] === $question['correct'])->count(),
                    ])->values(),
                ],
            ];
            $questions = (new LengthAwarePaginator($matched->forPage($page, 10)->values(), $matched->count(), 10, $page, [
                'path' => $request->url(),
            ]))->appends($filters === [] ? [] : ['status' => $filters]);
        }

        return Inertia::render($submitted ? 'ExamResult' : 'ExamTake', [
            ...$result,
            'attempt' => [
                'id' => $record->id,
                'exam_id' => $record->exam_id,
                'title' => $record->title,
                ...($submitted
                    ? ['original_score' => $record->original_correct_count, 'can_review' => ! $record->is_mistake_review]
                    : [
                        'remaining_seconds' => $attempts->remaining($record),
                        'marked' => json_decode($record->review_positions ?? '[]', true, flags: JSON_THROW_ON_ERROR),
                    ]),
            ],
            'questions' => $questions,
        ]);
    }

    public function answer(Request $request, ExamAttempts $attempts, int $attempt): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'question_id' => ['required', 'integer'],
            'selected_option' => ['sometimes', 'nullable', Rule::in(QuestionWriter::OPTIONS)],
            'marked' => ['sometimes', 'boolean'],
        ]);
        $validator->after(function ($validator) use ($request): void {
            if (! $request->exists('selected_option') && ! $request->exists('marked')) {
                $validator->errors()->add('question_id', 'Hãy gửi lựa chọn hoặc trạng thái đánh dấu.');
            }
        });

        $saved = $attempts->save($request->user()->id, $attempt, $validator->validate());

        return response()->json(['saved' => $saved], $saved ? 200 : 409);
    }

    public function submit(Request $request, ExamAttempts $attempts, int $attempt): RedirectResponse
    {
        $attempts->finish($request->user()->id, $attempt);

        return to_route('exam-attempts.show', $attempt);
    }

    public function mistakes(Request $request, ExamAttempts $attempts, ExamGenerator $generator, int $attempt): RedirectResponse
    {
        $user = $request->user()->id;
        $kind = $request->validate(['kind' => ['sometimes', Rule::in(['incorrect', 'blank', 'both'])]])['kind'] ?? 'incorrect';
        $source = $attempts->find($user, $attempt);
        abort_if($source->is_mistake_review, 404);

        if ($source->submitted_at === null && $attempts->expired($source)) {
            $attempts->finish($user, $attempt);
            $source = $attempts->find($user, $attempt);
        }
        abort_unless($source->submitted_at !== null, 404);

        $questions = $attempts->questions($source)->filter(function (object $question) use ($kind): bool {
            return match ($kind) {
                'incorrect' => $question->selected_option !== null && $question->selected_option !== $question->correct_option,
                'blank' => $question->selected_option === null,
                'both' => $question->selected_option !== $question->correct_option,
            };
        });
        $title = match ($kind) {
            'incorrect' => 'Ôn lại câu sai',
            'blank' => 'Ôn lại câu bỏ trống',
            'both' => 'Ôn lại câu sai và bỏ trống',
        };

        $title .= ' · '.Str::limit($source->title, 150 - mb_strlen($title) - 3, '');

        return to_route('exam-attempts.show', $generator->reviewMistakes($user, $source, $questions, $attempts, $title));
    }
}
