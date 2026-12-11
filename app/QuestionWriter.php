<?php

namespace App;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class QuestionWriter
{
    public const OPTIONS = ['A', 'B', 'C', 'D'];

    public const FIELDS = ['prompt', 'option_a', 'option_b', 'option_c', 'option_d', 'correct_option', 'explanation', 'reference'];

    public static function isDependentOption(string $text): bool
    {
        return preg_match(
            '/^(?:tất cả\h+(?:các\h+)?(?:ý|đáp án|phương án)\b|(?:cả\h+|đáp án\h+)?[a-d](?:(?:\h*[,;]\h*(?:và\h+)?|\h*[+&]\h*|\h+và\h+)[a-d])+\h*(?:đều\h+)?(?:đúng|sai)\b)/iu',
            trim($text),
        ) === 1;
    }

    public function validateContent(array $input): array
    {
        $status = $input['status'] ?? null;
        $required = in_array($status, ['ready', 'unanswered'], true) ? 'required' : 'nullable';

        $values = Validator::make($input, [
            'status' => ['required', Rule::in(['draft', 'ready', 'unanswered'])],
            'prompt' => ['required', 'string', 'max:10000'],
            'option_a' => [$required, 'string', 'max:4000'],
            'option_b' => [$required, 'string', 'max:4000'],
            'option_c' => [$required, 'string', 'max:4000'],
            'option_d' => [$required, 'string', 'max:4000'],
            'correct_option' => [$status === 'ready' ? 'required' : 'nullable', 'prohibited_if:status,unanswered', Rule::in(self::OPTIONS)],
            'explanation' => ['nullable', 'string', 'max:10000'],
            'reference' => ['nullable', 'string', 'max:2000'],
        ], [
            'required' => 'Hãy điền thông tin này.',
            'correct_option.prohibited_if' => 'Câu đã có đáp án. Hãy chọn trạng thái Sẵn sàng để lưu đáp án.',
            'correct_option.in' => 'Đáp án đúng phải là A, B, C hoặc D.',
        ])->validate();

        $content = array_replace(array_fill_keys(self::FIELDS, null), Arr::only($values, self::FIELDS));

        if (in_array($values['status'], ['ready', 'unanswered'], true)) {
            foreach (self::OPTIONS as $option) {
                $field = 'option_'.strtolower($option);
                if (self::isDependentOption($content[$field])) {
                    throw ValidationException::withMessages([$field => 'Hãy viết lựa chọn có nghĩa độc lập.']);
                }
            }
        }

        return ['status' => $values['status'], ...$content];
    }

    public function save(array $input, ?int $question = null, bool $allowArchivedTopic = false): int
    {
        $values = Validator::make($input, [
            'topic_id' => ['required', 'integer', Rule::exists('topics', 'id')->when(! $allowArchivedTopic, fn ($rule) => $rule->whereNull('archived_at'))],
            'answer_version' => ['sometimes', 'required', 'string', 'max:50'],
        ], ['topic_id.exists' => 'Hãy chọn một chủ đề đang sử dụng.'])->validate();
        $validated = $this->validateContent($input);
        $content = Arr::only($validated, self::FIELDS);
        $values['status'] = $validated['status'];

        return DB::transaction(function () use ($question, $values, $content): int {
            $state = ['topic_id' => $values['topic_id'], 'status' => $values['status'], 'updated_at' => now()];
            $revision = null;

            if ($question === null) {
                $question = DB::table('questions')->insertGetId([...$state, 'created_at' => now()]);
            } else {
                // Write the question first so concurrent revisions serialize on this row.
                $record = DB::table('questions')->where('id', $question);
                abort_if($record->update($state) === 0 && ! $record->exists(), 404);
                $revision = DB::table('question_revisions')->where('question_id', $question)->latest('version')->first();
            }

            $previousContent = null;
            if ($revision !== null) {
                $correction = $this->corrections($revision->id)->first();
                if (isset($values['answer_version']) && $values['answer_version'] !== $this->answerVersion($revision, $correction)) {
                    throw ValidationException::withMessages(['answer_version' => 'Câu hỏi hoặc đáp án đã được cập nhật. Hãy tải lại trang trước khi lưu.']);
                }
                $previousContent = Arr::only((array) $revision, self::FIELDS);
                $previousContent['correct_option'] = $correction->correct_option ?? $revision->correct_option;
            }

            $questionFields = ['prompt', 'option_a', 'option_b', 'option_c', 'option_d'];
            if ($revision !== null && $state['status'] === 'unanswered' && $this->hasAnswerHistory($question)) {
                throw ValidationException::withMessages(['status' => 'Câu đã có đáp án và không thể chuyển về Chưa có đáp án.']);
            }
            if ($revision !== null && $previousContent['correct_option'] !== $content['correct_option']
                && Arr::only($previousContent, $questionFields) === Arr::only($content, $questionFields)) {
                throw ValidationException::withMessages(['correct_option' => $previousContent['correct_option'] === null
                    ? 'Hãy dùng Bổ sung đáp án để lưu đáp án cho phiên bản này.'
                    : 'Hãy dùng Đính chính đáp án để đổi đáp án cho phiên bản này.']);
            }

            if ($previousContent !== $content) {
                DB::table('question_revisions')->insert([
                    ...$content,
                    'question_id' => $question,
                    'version' => ($revision->version ?? 0) + 1,
                ]);
            }

            return $question;
        });
    }

    public function hasAnswerHistory(int $question): bool
    {
        $revisions = DB::table('question_revisions')->where('question_id', $question);

        return (clone $revisions)->whereNotNull('correct_option')->exists()
            || DB::table('answer_corrections')->whereIn('question_revision_id', $revisions->select('id'))->exists();
    }

    public function corrections(int $revision): Builder
    {
        return DB::table('answer_corrections')->where('question_revision_id', $revision)->latest('id');
    }

    public function answerVersion(object $revision, ?object $correction): string
    {
        return $revision->id.':'.($correction->id ?? 0);
    }

    public function canCorrect(object $revision): bool
    {
        foreach (self::OPTIONS as $option) {
            if (blank($revision->{'option_'.strtolower($option)})) {
                return false;
            }
        }

        return true;
    }

    public function correct(int $question, int $revisionId, string $answerVersion, string $correctOption, string $reason): void
    {
        DB::transaction(function () use ($question, $revisionId, $answerVersion, $correctOption, $reason): void {
            $record = DB::table('questions')->where('id', $question);
            // Serialize corrections and revisions, including on SQLite.
            abort_if($record->update(['updated_at' => now()]) === 0 && ! $record->exists(), 404);
            $revision = DB::table('question_revisions')->where('question_id', $question)->find($revisionId);
            abort_unless($revision, 404);

            if (! $this->canCorrect($revision)) {
                throw ValidationException::withMessages(['correct_option' => 'Hãy lưu đủ bốn lựa chọn trước khi cập nhật đáp án.']);
            }

            $latest = $this->corrections($revision->id)->first();
            if ($answerVersion !== $this->answerVersion($revision, $latest)) {
                throw ValidationException::withMessages(['answer_version' => 'Đáp án vừa được cập nhật. Hãy tải lại trang để xem đáp án hiện tại.']);
            }
            $current = $latest->correct_option ?? $revision->correct_option;
            if ($correctOption === $current) {
                throw ValidationException::withMessages(['correct_option' => 'Hãy chọn một đáp án khác với đáp án hiện tại.']);
            }

            $this->recordAnswer($revision->id, $current, $correctOption, $reason);
            if ($current === null && DB::table('question_revisions')->where('question_id', $question)->latest('version')->value('id') === $revision->id) {
                $record->where('status', 'unanswered')->update(['status' => 'ready']);
            }
        });
    }

    private function recordAnswer(int $revision, ?string $previous, string $option, string $reason): void
    {
        DB::table('answer_corrections')->insert([
            'question_revision_id' => $revision,
            'previous_correct_option' => $previous,
            'correct_option' => $option,
            'reason' => $reason,
        ]);
    }
}
