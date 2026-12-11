<?php

namespace App;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExamAttempts
{
    public function start(int $exam, int $user): int
    {
        return DB::transaction(function () use ($exam, $user): int {
            $record = DB::table('exams')->where('id', $exam)->where('user_id', $user);
            $record->update(['counted_at' => DB::raw('counted_at')]);
            $examData = $record->first();
            abort_unless($examData, 404);

            if (self::unansweredQuestions()->where('pending.exam_id', $exam)->exists()) {
                throw ValidationException::withMessages(['exam' => 'Hãy bổ sung đáp án cho tất cả câu trong đề trước khi làm online.']);
            }

            $open = DB::table('exam_attempts')->where('exam_id', $exam)->whereNull('submitted_at')->latest('id')->first();
            if ($open && ! $this->expired($open)) {
                return $open->id;
            }
            if ($open) {
                $this->finish($user, $open->id);
            }

            $now = now();
            $id = DB::table('exam_attempts')->insertGetId([
                'exam_id' => $exam,
                'started_at' => $now,
                'expires_at' => $examData->time_limit_seconds === null ? null : $now->copy()->addSeconds($examData->time_limit_seconds),
            ]);
            if (! $examData->is_mistake_review && $examData->counted_at === null) {
                $record->update(['counted_at' => $now]);
            }

            return $id;
        });
    }

    public static function unansweredQuestions(): Builder
    {
        return DB::table('exam_questions as pending')->whereNull('pending.correct_option_at_creation')
            ->whereNotExists(DB::table('answer_corrections')->selectRaw('1')->whereColumn('question_revision_id', 'pending.question_revision_id'));
    }

    public function find(int $user, int $attempt): object
    {
        $record = DB::table('exam_attempts as attempts')->join('exams', 'exams.id', '=', 'attempts.exam_id')
            ->where('attempts.id', $attempt)->where('exams.user_id', $user)
            ->first(['attempts.*', 'exams.title', 'exams.type', 'exams.is_mistake_review']);
        abort_unless($record, 404);

        return $record;
    }

    public function expired(object $attempt): bool
    {
        return $attempt->expires_at !== null && now()->gte(Carbon::parse($attempt->expires_at));
    }

    public function remaining(object $attempt): ?int
    {
        return $attempt->expires_at === null ? null : max(0, Carbon::parse($attempt->expires_at)->timestamp - now()->timestamp);
    }

    public function displayOptions(object $question, array $order): array
    {
        $options = [];
        foreach ($order as $index => $canonical) {
            $options[QuestionWriter::OPTIONS[$index]] = $question->{'option_'.strtolower($canonical)};
        }

        return $options;
    }

    public function displayedOption(array $order, ?string $canonical): ?string
    {
        $position = array_search($canonical, $order, true);

        return $position === false ? null : QuestionWriter::OPTIONS[$position];
    }

    public function questions(object $attempt): Collection
    {
        return $this->withLatestCorrections(DB::table('exam_questions as questions'))
            ->join('question_revisions as revisions', 'revisions.id', '=', 'questions.question_revision_id')
            ->leftJoin('exam_answers as answers', fn ($join) => $join->on('answers.exam_question_id', '=', 'questions.id')
                ->where('answers.exam_attempt_id', $attempt->id))
            ->where('questions.exam_id', $attempt->exam_id)->orderBy('questions.position')
            ->select('questions.*', 'revisions.prompt', 'revisions.option_a', 'revisions.option_b', 'revisions.option_c', 'revisions.option_d',
                'revisions.explanation', 'revisions.reference', 'answers.selected_option', 'answers.was_correct_at_submission')
            ->selectRaw('COALESCE(correction.correct_option, questions.correct_option_at_creation) AS correct_option')
            ->get();
    }

    public function currentScores(array $attemptIds): Collection
    {
        if ($attemptIds === []) {
            return collect();
        }

        return $this->withLatestCorrections(DB::table('exam_questions as questions'))
            ->join('exam_attempts as attempts', 'attempts.exam_id', '=', 'questions.exam_id')
            ->leftJoin('exam_answers as answers', fn ($join) => $join->on('answers.exam_question_id', '=', 'questions.id')
                ->on('answers.exam_attempt_id', '=', 'attempts.id'))
            ->whereIn('attempts.id', $attemptIds)
            ->select('attempts.id')->selectRaw('COUNT(*) AS total, COUNT(CASE WHEN answers.selected_option = COALESCE(correction.correct_option, questions.correct_option_at_creation) THEN 1 END) AS correct')
            ->groupBy('attempts.id')->get()->keyBy('id');
    }

    private function withLatestCorrections(Builder $questions): Builder
    {
        $corrections = DB::table('answer_corrections')->select('question_revision_id')
            ->selectRaw('MAX(id) AS correction_id')->groupBy('question_revision_id');

        return $questions->leftJoinSub($corrections, 'latest', 'latest.question_revision_id', '=', 'questions.question_revision_id')
            ->leftJoin('answer_corrections as correction', 'correction.id', '=', 'latest.correction_id');
    }

    public function save(int $user, int $attempt, array $changes): bool
    {
        return DB::transaction(function () use ($user, $attempt, $changes): bool {
            $record = $this->lock($user, $attempt);
            if ($record->submitted_at !== null) {
                return false;
            }
            if ($this->expired($record)) {
                $this->grade($record);

                return false;
            }

            $question = DB::table('exam_questions')->where('exam_id', $record->exam_id)->find($changes['question_id']);
            abort_unless($question, 404);

            if (array_key_exists('selected_option', $changes)) {
                $key = ['exam_id' => $record->exam_id, 'exam_attempt_id' => $attempt, 'exam_question_id' => $question->id];
                $answer = $changes['selected_option'];
                if ($answer === null) {
                    DB::table('exam_answers')->where($key)->delete();
                } else {
                    $order = json_decode($question->option_order, true, flags: JSON_THROW_ON_ERROR);
                    DB::table('exam_answers')->upsert([
                        ...$key,
                        'selected_option' => $order[ord($answer) - ord('A')],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ], array_keys($key), ['selected_option', 'updated_at']);
                }
            }

            if (array_key_exists('marked', $changes)) {
                $positions = json_decode($record->review_positions ?? '[]', true, flags: JSON_THROW_ON_ERROR);
                $positions = array_values(array_filter($positions, fn (int $position): bool => $position !== $question->position));
                if ($changes['marked']) {
                    $positions[] = $question->position;
                }
                sort($positions);
                DB::table('exam_attempts')->where('id', $attempt)->update([
                    'review_positions' => json_encode($positions, JSON_THROW_ON_ERROR),
                ]);
            }

            return true;
        });
    }

    public function finish(int $user, int $attempt): void
    {
        DB::transaction(function () use ($user, $attempt): void {
            $record = $this->lock($user, $attempt);
            if ($record->submitted_at === null) {
                $this->grade($record);
            }
        });
    }

    private function lock(int $user, int $attempt): object
    {
        // Acquire a write lock even when Laravel is using SQLite.
        $ownedExam = DB::table('exams')->select('id')->where('user_id', $user);
        DB::table('exam_attempts')->where('id', $attempt)->whereIn('exam_id', $ownedExam)
            ->update(['submitted_at' => DB::raw('submitted_at')]);

        return $this->find($user, $attempt);
    }

    private function grade(object $attempt): void
    {
        $answered = $this->questions($attempt)->whereNotNull('selected_option');
        $correct = $answered->filter(fn (object $question): bool => $question->selected_option === $question->correct_option);

        DB::table('exam_answers')->where('exam_attempt_id', $attempt->id)->update(['was_correct_at_submission' => false]);
        foreach ($correct->pluck('id')->chunk(100) as $ids) {
            DB::table('exam_answers')->where('exam_attempt_id', $attempt->id)->whereIn('exam_question_id', $ids)
                ->update(['was_correct_at_submission' => true]);
        }

        DB::table('exam_attempts')->where('id', $attempt->id)->update([
            'submitted_at' => $this->expired($attempt) ? $attempt->expires_at : now(),
            'original_correct_count' => $correct->count(),
        ]);
    }
}
