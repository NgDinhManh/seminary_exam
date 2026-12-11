<?php

namespace App;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;

class BankBackup
{
    public function __construct(private readonly QuestionWriter $writer) {}

    public function snapshot(): array
    {
        $latest = DB::table('question_revisions')->select('question_id')->selectRaw('MAX(id) AS id')->groupBy('question_id');
        $questions = DB::table('questions')->joinSub($latest, 'latest', 'latest.question_id', '=', 'questions.id')
            ->join('question_revisions as revisions', 'revisions.id', '=', 'latest.id')
            ->select('questions.topic_id', 'questions.status', 'questions.archived_at', 'revisions.prompt',
                'revisions.option_a', 'revisions.option_b', 'revisions.option_c', 'revisions.option_d', 'revisions.explanation', 'revisions.reference')
            ->selectRaw('COALESCE((SELECT correct_option FROM answer_corrections WHERE question_revision_id = revisions.id ORDER BY id DESC LIMIT 1), revisions.correct_option) AS correct_option')
            ->orderBy('questions.id')->get()->groupBy('topic_id');

        return DB::table('topics')->orderBy('position')->orderBy('name')->get()->map(fn (object $topic): array => [
            'name' => $topic->name, 'position' => (int) $topic->position,
            'aliases' => json_decode($topic->aliases ?? '[]', true, flags: JSON_THROW_ON_ERROR),
            'detect_english' => (bool) $topic->detect_english, 'archived' => $topic->archived_at !== null,
            'questions' => $questions->get($topic->id, collect())->map(fn (object $question): array => [
                'status' => $question->status, 'archived' => $question->archived_at !== null,
                ...Arr::only((array) $question, QuestionWriter::FIELDS),
            ])->all(),
        ])->all();
    }

    public function read(UploadedFile $file): array
    {
        try {
            $backup = json_decode((string) $file->get(), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['file' => 'Tệp không phải JSON hợp lệ.']);
        }
        if (! is_array($backup) || ($backup['format'] ?? null) !== 'seminary_exam_question_bank' || ($backup['version'] ?? null) !== 1
            || ! is_array($backup['topics'] ?? null) || ! array_is_list($backup['topics'])) {
            throw ValidationException::withMessages(['file' => 'Tệp không đúng định dạng bản sao ngân hàng câu hỏi phiên bản 1.']);
        }

        $topics = [];
        $seenNames = [];
        foreach ($backup['topics'] as $index => $topic) {
            $number = $index + 1;
            $validator = Validator::make(is_array($topic) ? $topic : [], [
                'name' => ['required', 'string', 'max:150'],
                'position' => ['required', 'integer', 'min:0'],
                'aliases' => ['present', 'array', 'list', 'max:30'],
                'aliases.*' => ['required', 'string', 'max:100'],
                'detect_english' => ['required', 'boolean'],
                'archived' => ['required', 'boolean'],
                'questions' => ['present', 'array', 'list'],
            ]);
            if ($validator->fails()) {
                throw ValidationException::withMessages(['file' => "Chủ đề {$number}: ".$validator->errors()->first()]);
            }
            $value = $validator->validated();
            if (isset($seenNames[$value['name']])) {
                throw ValidationException::withMessages(['file' => "Tên chủ đề bị lặp trong tệp: {$value['name']}."]);
            }
            $seenNames[$value['name']] = true;
            foreach ($value['questions'] as $position => $question) {
                try {
                    if (! is_array($question) || ! is_bool($question['archived'] ?? null)) {
                        throw ValidationException::withMessages(['file' => 'Trạng thái lưu trữ không hợp lệ.']);
                    }
                    $value['questions'][$position] = ['archived' => $question['archived'], ...$this->writer->validateContent($question)];
                } catch (ValidationException $exception) {
                    $questionNumber = $position + 1;
                    throw ValidationException::withMessages(['file' => "Chủ đề {$number}, câu {$questionNumber}: ".$exception->validator->errors()->first()]);
                }
            }
            $topics[] = $value;
        }

        return $topics;
    }

    public function plan(array $incoming, array $separate, array $keep, string $session): array
    {
        $current = $this->snapshot();
        $existing = array_column($current, null, 'name');
        $reserved = array_fill_keys([...array_column($incoming, 'name'), ...array_keys($existing)], true);
        $plan = [];
        foreach ($incoming as $index => $source) {
            $name = $source['name'];
            $matched = $existing[$name] ?? null;
            $split = $matched !== null && in_array($index, $separate, true);
            $target = $name;
            if ($split) {
                $suffix = 2;
                do {
                    $ending = ' (nhập '.$suffix++.')';
                    $target = mb_substr($name, 0, 150 - mb_strlen($ending)).$ending;
                } while (isset($reserved[$target]));
                $reserved[$target] = true;
            }

            $newTopic = $matched === null || $split;
            $knownAnswers = [];
            foreach ($newTopic ? [] : $matched['questions'] as $question) {
                $knownAnswers[$this->signature($question)][] = $question['correct_option'];
            }
            $insert = [];
            $conflicts = [];
            $duplicates = 0;
            foreach ($source['questions'] as $position => $question) {
                $signature = $this->signature($question);
                $known = $knownAnswers[$signature] ?? [];
                if (in_array($question['correct_option'], $known, true)) {
                    $duplicates++;

                    continue;
                }
                if ($known !== []) {
                    $key = "{$index}.{$position}";
                    $conflicts[] = ['key' => $key, 'prompt' => $question['prompt'], 'incoming' => $question['correct_option'], 'known' => array_values(array_unique($known, SORT_REGULAR))];
                    if (! in_array($key, $keep, true)) {
                        continue;
                    }
                }
                $insert[] = $question;
                $knownAnswers[$signature][] = $question['correct_option'];
            }
            $plan[] = [
                'index' => $index, 'name' => $name, 'target' => $target, 'matched' => $matched !== null,
                'new' => $newTopic, 'archived' => $newTopic ? $source['archived'] : $matched['archived'],
                'duplicates' => $duplicates, 'conflicts' => $conflicts, 'insert' => $insert,
            ];
        }

        return [
            'rows' => $plan,
            'token' => hash_hmac('sha256', json_encode([$session, $incoming, $current, $separate, $keep], JSON_THROW_ON_ERROR), (string) config('app.key')),
        ];
    }

    public function apply(array $incoming, array $separate, array $keep, string $session, string $token): array
    {
        return DB::transaction(function () use ($incoming, $separate, $keep, $session, $token): array {
            DB::table('topics')->whereRaw('1 = 0')->update(['updated_at' => now()]);
            $plan = $this->plan($incoming, $separate, $keep, $session);
            if (! hash_equals($plan['token'], $token)) {
                throw ValidationException::withMessages(['file' => 'Tệp, lựa chọn hoặc ngân hàng đã thay đổi. Hãy xem trước lại.']);
            }

            $topicCount = $questionCount = 0;
            foreach ($plan['rows'] as $row) {
                if ($row['new']) {
                    $source = $incoming[$row['index']];
                    $topicId = DB::table('topics')->insertGetId([
                        'name' => $row['target'], 'position' => $source['position'],
                        'aliases' => json_encode($source['aliases'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        'detect_english' => $source['detect_english'], 'archived_at' => $source['archived'] ? now() : null,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $topicCount++;
                } else {
                    $topicId = DB::table('topics')->where('name', $row['target'])->value('id');
                }

                foreach ($row['insert'] as $question) {
                    $id = $this->writer->save([...$question, 'topic_id' => $topicId], allowArchivedTopic: true);
                    if ($question['archived']) {
                        DB::table('questions')->where('id', $id)->update(['archived_at' => now()]);
                    }
                    $questionCount++;
                }
            }

            return ['topics' => $topicCount, 'questions' => $questionCount];
        });
    }

    private function signature(array $question): string
    {
        $fields = ['prompt', 'option_a', 'option_b', 'option_c', 'option_d'];

        return json_encode(array_map(fn (string $field): ?string => $question[$field], $fields), JSON_THROW_ON_ERROR);
    }
}
