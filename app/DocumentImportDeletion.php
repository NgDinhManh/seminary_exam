<?php

namespace App;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class DocumentImportDeletion
{
    public const PAGE_SIZE = 15;

    public function preview(int $user, array $ids, string $session): array
    {
        return $this->previewRows($this->selected($user, $ids), $session);
    }

    public function delete(int $user, array $ids, string $session, string $token): array
    {
        [$preview, $paths] = DB::transaction(function () use ($user, $ids, $session, $token): array {
            // Serialize with the review actions before recalculating the deletion preview.
            $this->query($user, $ids)->update(['updated_at' => DB::raw('updated_at')]);
            $documents = $this->selected($user, $ids);
            $preview = $this->previewRows($documents, $session);
            if (! hash_equals($preview['token'], $token)) {
                throw ValidationException::withMessages(['deletion' => 'Danh sách hoặc tiến độ duyệt đã thay đổi. Hãy tải lại bản xem trước.']);
            }

            $paths = $documents->pluck('storage_path')->filter()->unique()->values()->all();
            foreach ($paths as $path) {
                if (! $this->validPath($path)) {
                    throw ValidationException::withMessages(['deletion' => 'Đường dẫn tệp nguồn không hợp lệ. Lượt xóa chưa được áp dụng.']);
                }
            }

            foreach ($documents as $document) {
                $items = DB::table('document_import_items')->where('document_import_id', $document->id);
                $record = DB::table('document_imports')->where('id', $document->id);
                if (! $document->accepted) {
                    $record->delete();

                    continue;
                }

                (clone $items)->where('status', '!=', 'accepted')->delete();
                $items->update(['candidate' => '{}', 'issues' => null, 'topic_match' => null]);
                $record->update([
                    'deleted_at' => now(),
                    'storage_path' => '',
                    'default_topic_id' => null,
                    'pdf_ignore_lines' => null,
                    'updated_at' => now(),
                ]);
            }

            DB::table('import_file_cleanup')->insertOrIgnore(array_map(fn (string $path): array => ['path' => $path], $paths));

            return [$preview, $paths];
        });

        $preview['cleanup_pending'] = $this->cleanFiles($paths);

        return $preview;
    }

    public function cleanFiles(?array $paths = null): int
    {
        $disk = Storage::disk('local');
        $paths ??= DB::table('import_file_cleanup')->orderBy('path')->limit(100)->pluck('path')->all();
        $pending = 0;
        foreach ($paths as $path) {
            try {
                if ($this->validCleanupPath($path) && (DB::table('document_imports')->whereNull('deleted_at')->where('storage_path', $path)->exists()
                    || ! $disk->fileExists($path) || $disk->delete($path))) {
                    DB::table('import_file_cleanup')->where('path', $path)->delete();

                    continue;
                }
            } catch (Throwable $exception) {
                report($exception);
            }

            $pending++;
        }

        return $pending;
    }

    private function validCleanupPath(string $path): bool
    {
        $parts = explode('/', $path);

        return count($parts) > 1 && in_array($parts[0], ['pdf-imports', 'word-imports', 'exam-exports'], true)
            && array_intersect($parts, ['', '.', '..']) === [] && ! str_contains($path, '\\');
    }

    private function validPath(string $path): bool
    {
        return preg_match('#^(?:pdf-imports|word-imports)/[A-Za-z0-9][A-Za-z0-9_.-]*$#D', $path) === 1;
    }

    private function query(int $user, array $ids): Builder
    {
        return DB::table('document_imports')->where('user_id', $user)->whereNull('deleted_at')->whereIn('id', $ids);
    }

    private function selected(int $user, array $ids): Collection
    {
        $items = DB::table('document_import_items')->whereColumn('document_import_id', 'document_imports.id');
        $documents = $this->query($user, $ids)
            ->select(['id', 'original_name', 'storage_path', 'format', 'archived_at', 'updated_at'])
            ->selectSub((clone $items)->selectRaw('COUNT(*)')->where('status', 'accepted'), 'accepted')
            ->selectSub((clone $items)->selectRaw('COUNT(*)')->where('status', 'pending'), 'pending')
            ->selectSub((clone $items)->selectRaw('COUNT(*)'), 'total')
            ->selectSub($items->selectRaw('MAX(id)'), 'latest_item')
            ->orderBy('id')->get();
        if ($documents->count() !== count($ids)) {
            throw ValidationException::withMessages(['deletion' => 'Một số tài liệu đã bị xóa hoặc không còn trong danh sách. Hãy chọn lại.']);
        }

        return $documents;
    }

    private function previewRows(Collection $documents, string $session): array
    {
        return [
            'ids' => $documents->pluck('id')->all(),
            'documents' => $documents->map(fn (object $document): array => [
                'id' => $document->id, 'name' => $document->original_name, 'format' => $document->format,
                'accepted' => (int) $document->accepted, 'pending' => (int) $document->pending,
            ])->all(),
            'token' => hash_hmac('sha256', json_encode([$session, $documents], JSON_THROW_ON_ERROR), (string) config('app.key')),
        ];
    }
}
