<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

class ImportCandidates
{
    public function __construct(private readonly EnglishQuestionDetector $english = new EnglishQuestionDetector) {}

    public function read(string $format, string $path, ?int $defaultTopic, ?string $ignoredLines = null): array
    {
        $allTopics = DB::table('topics')->orderBy('id')->get(['id', 'name', 'aliases', 'archived_at', 'detect_english']);
        $topics = $allTopics->whereNull('archived_at')->keyBy('id');
        $englishTopics = $topics->filter(fn (object $topic): bool => (bool) $topic->detect_english);
        $sectionTopics = $topics->groupBy(fn (object $topic): string => QuestionDocumentParser::sectionName($topic->name));
        $sectionNames = $allTopics->map(fn (object $topic): string => QuestionDocumentParser::sectionName($topic->name))
            ->merge(['english', 'tiếng anh'])->filter()->unique()->all();

        try {
            $items = match ($format) {
                'docx' => (new WordQuestionReader)->read($path, $sectionNames),
                'pdf' => (new PdfQuestionReader)->read($path, $sectionNames, $ignoredLines),
                default => throw new InvalidArgumentException('Định dạng tài liệu không được hỗ trợ.'),
            };
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['document' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['document' => $format === 'pdf'
                ? 'Không đọc được tệp PDF. Hãy mở tệp nguồn và kiểm tra tệp có lớp văn bản.'
                : 'Không đọc được tệp Word. Hãy mở và lưu lại tài liệu ở định dạng .docx.']);
        }

        if ($items === [] || count($items) > 5000) {
            throw ValidationException::withMessages(['document' => 'Tệp cần có từ 1 đến 5.000 câu nhận diện được theo mục đánh số.']);
        }

        $aliases = $topics->map(fn (object $topic) => collect(json_decode($topic->aliases ?? '[]', true, flags: JSON_THROW_ON_ERROR))
            ->sortByDesc(fn (string $alias): int => mb_strlen($alias))->all());
        $promptCounts = collect($items)->countBy(fn (array $item): string => Str::lower(Str::squish($item['candidate']['prompt'])));

        foreach ($items as $index => &$item) {
            $prompt = Str::squish($item['candidate']['prompt']);
            if ($prompt !== '' && $promptCounts[Str::lower($prompt)] > 1) {
                $item['issues'][] = 'Có câu cùng nội dung trong tài liệu này.';
            }
            $matches = [];
            foreach ($aliases as $topic => $phrases) {
                foreach ($phrases as $phrase) {
                    if (preg_match('/(?<![\pL\pN_])'.preg_quote($phrase, '/').'(?![\pL\pN_])/iu', $prompt)) {
                        $matches[$topic] = $phrase;
                        break;
                    }
                }
            }

            $heading = $item['heading'];
            unset($item['heading']);
            $isEnglish = $matches === [] && $englishTopics->isNotEmpty() && $this->english->matches($prompt, $item['candidate']);
            if ($heading !== null && (! $isEnglish || in_array($heading, ['english', 'tiếng anh'], true))) {
                $headingTopics = in_array($heading, ['english', 'tiếng anh'], true) && $englishTopics->isNotEmpty()
                    ? $englishTopics
                    : ($sectionTopics[$heading] ?? collect());
                foreach ($headingTopics as $headingTopic) {
                    $matches[$headingTopic->id] ??= 'tiêu đề phần '.$heading;
                }
            }
            if ($matches === [] && $isEnglish) {
                foreach ($englishTopics as $englishTopic) {
                    $matches[$englishTopic->id] = 'nội dung tiếng Anh';
                }
            }

            $item['position'] = $index + 1;
            $item['topic_match'] = count($matches) === 1 ? reset($matches) : null;
            $item['topic_id'] = match (count($matches)) {
                0 => $topics->has($defaultTopic) ? $defaultTopic : null,
                1 => array_key_first($matches),
                default => null,
            };
            if (count($matches) > 1) {
                $item['issues'][] = 'Khớp nhiều chủ đề: '.implode(', ', $matches).'. Hãy chọn chủ đề.';
            }
        }
        unset($item);

        return $items;
    }

    public function insert(int $document, array $items): void
    {
        $time = now();
        foreach (array_chunk($items, 50) as $batch) {
            DB::table('document_import_items')->insert(array_map(fn (array $item): array => [
                ...$item,
                'document_import_id' => $document,
                'candidate' => json_encode($item['candidate'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'issues' => json_encode($item['issues'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'created_at' => $time,
                'updated_at' => $time,
            ], $batch));
        }
    }

    public function changes(int $document, array $parsed): array
    {
        $rows = DB::table('document_import_items')->where('document_import_id', $document)->orderBy('position')->get();
        if ($rows->count() !== count($parsed)) {
            throw ValidationException::withMessages(['document' => 'Số câu sau khi đọc lại đã thay đổi. Hãy nhập file thành lô mới để đối chiếu với lô hiện tại.']);
        }

        $activeTopics = DB::table('topics')->whereNull('archived_at')->pluck('id')->flip();
        $changes = [];
        foreach ($rows as $index => $row) {
            $next = $parsed[$index];
            if ($row->source_number !== $next['source_number'] || $row->position !== $next['position']) {
                throw ValidationException::withMessages(['document' => 'Thứ tự hoặc số câu nguồn đã thay đổi. Hãy nhập file thành lô mới để đối chiếu.']);
            }
            if ($row->status !== 'pending') {
                continue;
            }

            $before = [
                'source_number' => $row->source_number,
                'candidate' => json_decode($row->candidate, true, flags: JSON_THROW_ON_ERROR),
                'issues' => json_decode($row->issues ?? '[]', true, flags: JSON_THROW_ON_ERROR),
                'position' => $row->position,
                'topic_match' => $row->topic_match,
                'topic_id' => $row->topic_id,
            ];
            // Older imports kept the default topic only on individual rows.
            if ($next['topic_id'] === null && $row->topic_id !== null && $row->topic_match === null
                && $activeTopics->has($row->topic_id)
                && ! collect($next['issues'])->contains(fn (string $issue): bool => str_starts_with($issue, 'Khớp nhiều chủ đề:'))) {
                $next['topic_id'] = $row->topic_id;
            }
            if ($next !== $before) {
                $changes[] = ['id' => $row->id, 'before' => $before, 'after' => $next];
            }
        }

        return $changes;
    }
}
