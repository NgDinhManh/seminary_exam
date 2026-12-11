<?php

namespace App;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuestionManagement
{
    public const PAGE_SIZE = 20;

    public function __construct(private readonly QuestionWriter $writer) {}

    public function changeStatus(array $ids, string $status): void
    {
        DB::transaction(function () use ($ids, $status): void {
            $this->lock($ids);
            foreach ($this->selected($ids) as $question) {
                $record = DB::table('questions')->where('id', $question->id);
                if ($status === 'archive') {
                    $record->whereNull('archived_at')->update(['archived_at' => now(), 'updated_at' => now()]);

                    continue;
                }
                if ($question->topic_archived_at !== null) {
                    throw ValidationException::withMessages(['questions' => "Câu #{$question->id} thuộc chủ đề đã lưu trữ. Hãy khôi phục chủ đề hoặc chuyển câu sang chủ đề đang dùng."]);
                }
                if ($status !== 'restore') {
                    $revision = DB::table('question_revisions')->find($question->revision_id);
                    $content = Arr::only((array) $revision, QuestionWriter::FIELDS);
                    $content['correct_option'] = $question->correct_option;
                    try {
                        $this->writer->save([...$content, 'topic_id' => $question->topic_id, 'status' => $status], $question->id);
                    } catch (ValidationException $exception) {
                        throw ValidationException::withMessages(['questions' => "Câu #{$question->id} chưa thể chuyển trạng thái. ".$exception->validator->errors()->first()]);
                    }
                }
                $record->whereNotNull('archived_at')->update(['archived_at' => null, 'updated_at' => now()]);
            }
        });
    }

    public function preview(array $ids, string $session): array
    {
        $questions = $this->selected($ids);
        $rows = $questions->map(fn (object $question): array => [
            'id' => $question->id,
            'prompt' => $question->prompt,
            'reasons' => $this->reasons($question, 'Có liên kết với lô nhập'),
        ]);

        return [
            'ids' => $questions->pluck('id')->all(),
            'questions' => $rows->all(),
            'eligibleCount' => $rows->where('reasons', [])->count(),
            'token' => hash_hmac('sha256', json_encode([$session, $questions->all()], JSON_THROW_ON_ERROR), (string) config('app.key')),
        ];
    }

    public function delete(array $ids, string $session, string $token, ?string $confirmation): int
    {
        return DB::transaction(function () use ($ids, $session, $token, $confirmation): int {
            $this->lock($ids);
            $preview = $this->preview($ids, $session);
            if (! hash_equals($preview['token'], $token)) {
                throw ValidationException::withMessages(['questions' => 'Danh sách đã thay đổi. Vui lòng mở lại bản xem trước.']);
            }
            $count = $preview['eligibleCount'];
            if ($count === 0) {
                throw ValidationException::withMessages(['questions' => 'Các câu đã chọn có liên kết cần giữ. Bạn có thể lưu trữ chúng.']);
            }
            if (count($ids) > 1 && $confirmation !== "XÓA {$count}") {
                throw ValidationException::withMessages(['confirmation' => "Hãy nhập XÓA {$count} để xác nhận."]);
            }

            $eligible = collect($preview['questions'])->where('reasons', [])->pluck('id');
            $this->deleteQuestions($eligible);

            return $count;
        });
    }

    public function previewImportRecall(int $user, int $document, string $session): array
    {
        $name = $this->import($user, $document)->value('original_name');
        abort_if($name === null, 404, 'Không tìm thấy lô nhập.');

        $ids = DB::table('document_import_items as items')
            ->join('question_revisions as source', 'source.id', '=', 'items.question_revision_id')
            ->where('items.document_import_id', $document)->where('items.status', 'accepted')->select('source.question_id');
        $questions = $this->questionRows($ids, $document);
        $rows = $questions->map(function (object $question): array {
            $reasons = $this->reasons($question, 'Còn liên kết với lô nhập khác');

            return [
                'id' => $question->id,
                'prompt' => $question->prompt,
                'action' => $reasons === [] ? 'delete' : ($question->archived_at === null ? 'archive' : 'archived'),
                'reasons' => $reasons,
            ];
        });

        return [
            'documentId' => $document,
            'name' => $name,
            'questions' => $rows->all(),
            'deleteCount' => $rows->where('action', 'delete')->count(),
            'archiveCount' => $rows->where('action', 'archive')->count(),
            'archivedCount' => $rows->where('action', 'archived')->count(),
            'token' => hash_hmac('sha256', json_encode(['import-recall', $session, $user, $document, $name, $questions->all()], JSON_THROW_ON_ERROR), (string) config('app.key')),
        ];
    }

    public function recallImport(int $user, int $document, string $session, string $token, string $confirmation): array
    {
        return DB::transaction(function () use ($user, $document, $session, $token, $confirmation): array {
            // Acquire SQLite's write lock before recalculating links and question eligibility.
            $this->import($user, $document)->update(['updated_at' => DB::raw('updated_at')]);
            $preview = $this->previewImportRecall($user, $document, $session);
            if (! hash_equals($preview['token'], $token)) {
                throw ValidationException::withMessages(['recall' => 'Danh sách hoặc liên kết của các câu đã thay đổi. Hãy tải lại bản xem trước.']);
            }

            $count = $preview['deleteCount'] + $preview['archiveCount'];
            if ($count === 0) {
                throw ValidationException::withMessages(['recall' => 'Lô nhập này không còn câu cần thu hồi.']);
            }
            if ($confirmation !== "THU HỒI {$count} CÂU") {
                throw ValidationException::withMessages(['confirmation' => "Hãy nhập THU HỒI {$count} CÂU để xác nhận."]);
            }

            $questions = collect($preview['questions']);
            foreach ($questions->where('action', 'delete')->pluck('id')->chunk(500) as $ids) {
                $revisions = DB::table('question_revisions')->whereIn('question_id', $ids)->select('id');
                DB::table('document_import_items')->where('document_import_id', $document)->whereIn('question_revision_id', $revisions)
                    ->update(['question_revision_id' => null, 'status' => 'skipped', 'updated_at' => now()]);
                $this->deleteQuestions($ids);
            }
            foreach ($questions->where('action', 'archive')->pluck('id')->chunk(500) as $ids) {
                DB::table('questions')->whereIn('id', $ids)->update(['archived_at' => now(), 'updated_at' => now()]);
            }

            return $preview;
        });
    }

    private function import(int $user, int $document): Builder
    {
        return DB::table('document_imports')->where('user_id', $user)->where('id', $document);
    }

    private function deleteQuestions(Collection $ids): void
    {
        DB::table('question_revisions')->whereIn('question_id', $ids)->delete();
        DB::table('questions')->whereIn('id', $ids)->delete();
    }

    private function reasons(object $question, string $importReason): array
    {
        return array_values(array_filter([
            $question->in_exam ? 'Đã có trong đề lưu' : ($question->past_usage ? 'Đã dùng trong đề đã xóa' : null),
            $question->in_import ? $importReason : null,
            $question->has_history ? 'Có lịch sử bổ sung hoặc đính chính đáp án' : null,
        ]));
    }

    private function lock(array $ids): void
    {
        // Acquire the write lock before checking links, including on SQLite.
        DB::table('questions')->whereIn('id', $ids)->update(['updated_at' => DB::raw('updated_at')]);
    }

    private function selected(array $ids): Collection
    {
        $questions = $this->questionRows($ids);
        if ($questions->count() !== count($ids)) {
            throw ValidationException::withMessages(['questions' => 'Một số câu đã thay đổi hoặc đã bị xóa. Vui lòng chọn lại.']);
        }

        return $questions;
    }

    private function questionRows(array|Builder $ids, ?int $recallDocument = null): Collection
    {
        $latest = DB::table('question_revisions')->select('question_id')->selectRaw('MAX(id) AS id')->whereIn('question_id', $ids)->groupBy('question_id');
        $revisions = DB::table('question_revisions as source')->select('source.id')->whereColumn('source.question_id', 'questions.id');

        return DB::table('questions')->whereIn('questions.id', $ids)
            ->join('topics', 'topics.id', '=', 'questions.topic_id')
            ->joinSub($latest, 'latest', 'latest.question_id', '=', 'questions.id')
            ->join('question_revisions as revisions', 'revisions.id', '=', 'latest.id')
            ->select('questions.id', 'questions.status', 'questions.topic_id', 'questions.archived_at', 'questions.updated_at',
                'topics.archived_at as topic_archived_at', 'revisions.id as revision_id', 'revisions.prompt')
            ->selectRaw('COALESCE((SELECT correct_option FROM answer_corrections WHERE question_revision_id = revisions.id ORDER BY id DESC LIMIT 1), revisions.correct_option) AS correct_option')
            ->selectSub(DB::table('exam_questions')->selectRaw('COUNT(*)')->whereColumn('question_id', 'questions.id'), 'in_exam')
            ->selectSub(DB::table('exam_question_usage')->selectRaw('COUNT(*)')->whereColumn('question_id', 'questions.id'), 'past_usage')
            ->selectSub(DB::table('document_import_items')->selectRaw('COUNT(*)')->whereIn('question_revision_id', (clone $revisions))
                ->when($recallDocument !== null, fn (Builder $query) => $query->where('document_import_id', '!=', $recallDocument)), 'in_import')
            ->selectSub(DB::table('answer_corrections')->selectRaw('COUNT(*)')->whereIn('question_revision_id', $revisions), 'has_history')
            ->orderBy('questions.id')->get();
    }
}
