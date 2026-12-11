<?php

namespace App\Http\Controllers;

use App\DocumentImportDeletion;
use App\ImportCandidates;
use App\QuestionWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DocumentImportController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:active,pending,archived'],
        ]);
        $state = $filters['status'] ?? 'active';

        $counts = DB::table('document_import_items')->select('document_import_id')->selectRaw(
            "COUNT(*) AS total, SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) AS accepted,
            SUM(CASE WHEN status = 'skipped' THEN 1 ELSE 0 END) AS skipped,
            MIN(CASE WHEN status = 'pending' THEN position END) AS first_pending_position"
        )->groupBy('document_import_id');

        $documents = DB::table('document_imports as documents')->leftJoinSub($counts, 'counts', 'counts.document_import_id', '=', 'documents.id')
            ->where('documents.user_id', $request->user()->id)->whereNull('documents.deleted_at')
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->whereLike('documents.original_name', '%'.$search.'%'))
            ->when($state === 'archived', fn ($query) => $query->whereNotNull('documents.archived_at'), fn ($query) => $query->whereNull('documents.archived_at'))
            ->when($state === 'pending', fn ($query) => $query->where('counts.pending', '>', 0))
            ->select('documents.id', 'documents.original_name as name', 'documents.format', 'documents.created_at', 'documents.archived_at', 'counts.total', 'counts.pending', 'counts.accepted', 'counts.skipped', 'counts.first_pending_position')
            ->orderByDesc('documents.id')->paginate(DocumentImportDeletion::PAGE_SIZE)->withQueryString();

        if ($documents->currentPage() > $documents->lastPage()) {
            $request->session()->keep(['notice', 'notice_type']);

            return redirect()->to($documents->url($documents->lastPage()));
        }

        return Inertia::render('Imports', [
            'topics' => $this->topics(),
            'filters' => ['search' => $filters['search'] ?? '', 'status' => $state],
            'documents' => $documents,
        ]);
    }

    public function store(Request $request, ImportCandidates $candidates): RedirectResponse
    {
        $input = $request->validate([
            'document' => ['required', 'file', 'extensions:docx,pdf', 'mimes:docx,pdf', 'max:8192'],
            'topic_id' => ['nullable', 'integer', Rule::exists('topics', 'id')->whereNull('archived_at')],
            'pdf_ignore_lines' => ['nullable', 'string', 'max:2000'],
        ], [
            'document.required' => 'Hãy chọn tệp Word hoặc PDF.',
            'document.extensions' => 'Hãy chọn tệp .docx hoặc .pdf.',
            'document.mimes' => 'Tệp cần là tài liệu Word (.docx) hoặc PDF hợp lệ.',
        ]);

        $file = $input['document'];
        $topic = isset($input['topic_id']) ? (int) $input['topic_id'] : null;
        $format = strtolower($file->getClientOriginalExtension());
        $ignoredLines = $format === 'pdf' ? ($input['pdf_ignore_lines'] ?? null) : null;
        $items = $candidates->read($format, $file->getPathname(), $topic, $ignoredLines);
        $path = $file->store($format === 'pdf' ? 'pdf-imports' : 'word-imports', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['document' => 'Không thể lưu tệp nguồn.']);
        }

        try {
            $document = DB::transaction(function () use ($request, $candidates, $items, $file, $path, $topic, $format, $ignoredLines): int {
                $id = DB::table('document_imports')->insertGetId([
                    'user_id' => $request->user()->id,
                    'original_name' => $file->getClientOriginalName(),
                    'storage_path' => $path,
                    'default_topic_id' => $topic,
                    'format' => $format,
                    'pdf_ignore_lines' => $ignoredLines,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $candidates->insert($id, $items);

                return $id;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);

            throw $exception;
        }

        return to_route('imports.show', $document);
    }

    public function show(Request $request, int $document): Response
    {
        $record = $this->ownedDocument($request, $document);
        $items = DB::table('document_import_items')->where('document_import_id', $document)
            ->orderBy('position')->paginate(10)->through(fn (object $item): array => [
                'id' => $item->id,
                'source_number' => $item->source_number,
                'topic_id' => $item->topic_id,
                'topic_match' => $item->topic_match,
                'candidate' => json_decode($item->candidate, true, flags: JSON_THROW_ON_ERROR),
                'issues' => json_decode($item->issues ?? '[]', true, flags: JSON_THROW_ON_ERROR),
                'status' => $item->status,
            ]);

        $prompts = $items->getCollection()->where('status', 'pending')->pluck('candidate.prompt')->filter()->unique();
        $latest = DB::table('question_revisions')->selectRaw('MAX(id)')->groupBy('question_id');
        $duplicates = $prompts->isEmpty() ? [] : DB::table('question_revisions')
            ->whereIn('id', $latest)->whereIn('prompt', $prompts)->pluck('prompt')->all();

        return Inertia::render('ImportReview', [
            'document' => ['id' => $record->id, 'name' => $record->original_name, 'archived_at' => $record->archived_at],
            'topics' => $this->topics(),
            'hasPending' => DB::table('document_import_items')->where('document_import_id', $document)->where('status', 'pending')->exists(),
            'reviewErrors' => $request->session()->get('review_errors', []),
            'items' => $items->through(function (array $item) use ($duplicates): array {
                if ($item['status'] === 'pending' && in_array($item['candidate']['prompt'], $duplicates, true)) {
                    $item['issues'][] = 'Có câu cùng nội dung trong ngân hàng.';
                }

                return $item;
            }),
        ]);
    }

    public function update(Request $request, QuestionWriter $writer, int $document, int $item): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', Rule::in(['ready', 'unanswered', 'draft', 'skip'])]])['action'];
        $this->applyItem($request, $writer, $document, $item, $action, $request->all());

        return back()->with('notice', $action === 'skip' ? 'Đã bỏ qua câu.' : 'Đã lưu câu vào ngân hàng.');
    }

    public function bulk(Request $request, QuestionWriter $writer, int $document): RedirectResponse
    {
        $this->ownedDocument($request, $document);
        $input = $request->validate([
            'action' => ['required', Rule::in(['ready', 'unanswered', 'draft', 'skip'])],
            'page' => ['required', 'integer', 'min:1', 'max:500'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:10'],
            'items.*' => ['required', 'array:id,data'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.data' => ['required_unless:action,skip', 'array'],
        ]);

        $allowed = DB::table('document_import_items')->where('document_import_id', $document)
            ->orderBy('position')->forPage((int) $input['page'], 10)->pluck('id')->flip();
        $errors = [];
        $count = 0;
        foreach ($input['items'] as $item) {
            $id = (int) $item['id'];
            if (! $allowed->has($id)) {
                $errors[$id] = ['action' => 'Câu không còn trên trang này. Hãy tải lại trang.'];

                continue;
            }

            try {
                $this->applyItem($request, $writer, $document, $id, $input['action'], $item['data'] ?? []);
                $count++;
            } catch (ValidationException $exception) {
                $errors[$id] = array_map(fn (array $messages): string => $messages[0], $exception->errors());
            }
        }

        $notice = $input['action'] === 'skip' ? "Đã bỏ qua {$count} câu." : "Đã lưu {$count} câu.";
        if ($errors !== []) {
            $notice .= ' Còn '.count($errors).' câu cần kiểm tra.';
        }

        return back()->with([
            'notice' => $notice,
            'notice_type' => $errors === [] ? 'success' : ($count > 0 ? 'warning' : 'error'),
            'review_errors' => $errors,
        ]);
    }

    public function download(Request $request, int $document): StreamedResponse
    {
        $record = $this->ownedDocument($request, $document);
        abort_unless(Storage::disk('local')->exists($record->storage_path), 404);

        return Storage::disk('local')->download($record->storage_path, $record->original_name);
    }

    public function archive(Request $request, int $document): RedirectResponse
    {
        $archived = $request->validate(['archived' => ['required', 'boolean']])['archived'];
        DB::transaction(function () use ($request, $document, $archived): void {
            $this->lockDocument($request, $document, allowArchived: true);
            DB::table('document_imports')->where('id', $document)->update(['archived_at' => $archived ? now() : null, 'updated_at' => now()]);
        });

        return back()->with('notice', $archived ? 'Đã lưu trữ tài liệu.' : 'Đã khôi phục tài liệu.');
    }

    public function preview(Request $request, ImportCandidates $candidates, int $document): Response|RedirectResponse
    {
        $record = $this->ownedDocument($request, $document);
        $ignoredLines = $this->ignoredLines($request, $record);
        try {
            $changes = $candidates->changes($document, $this->readStored($record, $candidates, $ignoredLines));
        } catch (ValidationException $exception) {
            return to_route('imports.show', $document)->withErrors($exception->errors());
        }

        $page = LengthAwarePaginator::resolveCurrentPage();

        return Inertia::render('ImportReread', [
            'document' => ['id' => $document, 'name' => $record->original_name, 'format' => $record->format],
            'ignoredLines' => $ignoredLines ?? '',
            'settingsChanged' => $ignoredLines !== $record->pdf_ignore_lines,
            'topics' => $this->topics(),
            'changes' => new LengthAwarePaginator(array_slice($changes, ($page - 1) * 10, 10), count($changes), 10, $page, ['path' => $request->url()])->withQueryString(),
            'token' => $this->fingerprint($changes, $ignoredLines),
        ]);
    }

    public function reread(Request $request, ImportCandidates $candidates, int $document): RedirectResponse
    {
        $token = $request->validate(['token' => ['required', 'string', 'size:64']])['token'];
        $record = $this->ownedDocument($request, $document);
        $ignoredLines = $this->ignoredLines($request, $record);
        $parsed = $this->readStored($record, $candidates, $ignoredLines);

        $count = DB::transaction(function () use ($request, $document, $candidates, $parsed, $token, $ignoredLines, $record): int {
            $locked = $this->lockDocument($request, $document);
            $changes = $candidates->changes($document, $parsed);
            if ($locked->pdf_ignore_lines !== $record->pdf_ignore_lines || ! hash_equals($this->fingerprint($changes, $ignoredLines), $token)) {
                throw ValidationException::withMessages(['document' => 'Kết quả xem trước đã thay đổi. Hãy mở lại bản xem trước trước khi áp dụng.']);
            }
            $ids = array_column($changes, 'id');
            foreach (array_chunk($ids, 100) as $chunk) {
                DB::table('document_import_items')->where('document_import_id', $document)->whereIn('id', $chunk)->delete();
            }
            $candidates->insert($document, array_column($changes, 'after'));
            if ($locked->pdf_ignore_lines !== $ignoredLines) {
                DB::table('document_imports')->where('id', $document)->update(['pdf_ignore_lines' => $ignoredLines, 'updated_at' => now()]);
            }

            return count($changes);
        });

        return to_route('imports.show', $document)->with('notice', $count > 0 ? "Đã cập nhật {$count} câu đang chờ từ file nguồn." : 'Đã lưu bộ lọc đầu/chân trang.');
    }

    private function applyItem(Request $request, QuestionWriter $writer, int $document, int $item, string $action, array $data): void
    {
        DB::transaction(function () use ($request, $writer, $document, $item, $action, $data): void {
            $this->lockDocument($request, $document);
            $query = DB::table('document_import_items')->where('document_import_id', $document)->where('id', $item);
            $status = $action === 'skip' ? 'skipped' : 'accepted';
            if ((clone $query)->where('status', 'pending')->update(['status' => $status, 'updated_at' => now()]) !== 1) {
                throw ValidationException::withMessages(['action' => 'Câu đã được xử lý hoặc đã được đọc lại.']);
            }
            if ($action === 'skip') {
                return;
            }

            $question = $writer->save([...$data, 'status' => $action]);
            $revision = DB::table('question_revisions')->where('question_id', $question)->latest('version')->first();
            $content = array_intersect_key((array) $revision, array_flip(QuestionWriter::FIELDS));

            $query->update([
                'question_revision_id' => $revision->id,
                'topic_id' => (int) $data['topic_id'],
                'candidate' => json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
        });
    }

    private function ignoredLines(Request $request, object $record): ?string
    {
        if ($record->format !== 'pdf') {
            return null;
        }
        $input = $request->validate(['pdf_ignore_lines' => ['nullable', 'string', 'max:2000']]);

        return array_key_exists('pdf_ignore_lines', $input) ? $input['pdf_ignore_lines'] : $record->pdf_ignore_lines;
    }

    private function readStored(object $record, ImportCandidates $candidates, ?string $ignoredLines): array
    {
        $disk = Storage::disk('local');
        if ($record->archived_at !== null || ! $disk->exists($record->storage_path)) {
            throw ValidationException::withMessages(['document' => 'Tài liệu phải đang sử dụng và còn tệp nguồn để đọc lại.']);
        }

        return $candidates->read($record->format, $disk->path($record->storage_path), $record->default_topic_id, $ignoredLines);
    }

    private function fingerprint(array $changes, ?string $ignoredLines): string
    {
        return hash_hmac('sha256', json_encode([$changes, $ignoredLines], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    private function lockDocument(Request $request, int $document, bool $allowArchived = false): object
    {
        $query = DB::table('document_imports')->where('user_id', $request->user()->id)->whereNull('deleted_at')->where('id', $document);
        $query->update(['updated_at' => now()]);
        $record = $query->first();
        abort_unless($record, 404);
        if (! $allowArchived && $record->archived_at !== null) {
            throw ValidationException::withMessages(['document' => 'Hãy khôi phục tài liệu trước khi xử lý câu hỏi.']);
        }

        return $record;
    }

    private function ownedDocument(Request $request, int $document): object
    {
        $record = DB::table('document_imports')->where('user_id', $request->user()->id)->whereNull('deleted_at')->find($document);
        abort_unless($record, 404);

        return $record;
    }

    private function topics(): Collection
    {
        return DB::table('topics')->whereNull('archived_at')->orderBy('position')->orderBy('name')->get(['id', 'name']);
    }
}
