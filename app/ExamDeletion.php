<?php

namespace App;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class ExamDeletion
{
    public function preview(int $user, int $exam, string $kind, array $ids, string $session): array
    {
        $root = DB::table('exams')->where('id', $exam)->where('user_id', $user)->first();
        abort_unless($root, 404);

        $attempts = match ($kind) {
            'attempts' => DB::table('exam_attempts')->where('exam_id', $exam)->whereIn('id', $ids)->get()->keyBy('id'),
            'exam' => DB::table('exam_attempts')->where('exam_id', $exam)->get()->keyBy('id'),
            default => collect(),
        };
        $removedExams = $kind === 'exam' ? collect([$exam => $root]) : collect();
        $exports = $kind === 'exports' ? DB::table('exam_exports')->where('exam_id', $exam)->whereIn('id', $ids)->get()->keyBy('id') : collect();

        if ($kind !== 'exam' && count($ids) !== ($kind === 'attempts' ? $attempts->count() : $exports->count())) {
            throw ValidationException::withMessages(['deletion' => 'Một số lượt đã thay đổi hoặc không thuộc đề này. Hãy chọn lại.']);
        }
        if ($kind === 'exam' && ! $root->is_mistake_review
            && ($attempts->isNotEmpty() || DB::table('exam_exports')->where('exam_id', $exam)->exists())) {
            throw ValidationException::withMessages(['deletion' => 'Hãy xóa hết các lượt làm và lượt xuất của đề trước.']);
        }

        if ($attempts->isNotEmpty()) {
            $children = DB::table('exams')->where('user_id', $user)->where('is_mistake_review', true)
                ->get()->groupBy(fn (object $child) => json_decode($child->settings, true, flags: JSON_THROW_ON_ERROR)['source_attempt_id'] ?? 0);
            $frontier = $attempts->keys();
            while ($frontier->isNotEmpty()) {
                $next = $frontier->flatMap(fn ($attempt) => $children->get($attempt, collect()))
                    ->reject(fn (object $child): bool => $removedExams->has($child->id))->keyBy('id');
                if ($next->isEmpty()) {
                    break;
                }

                $removedExams = $removedExams->union($next);
                $newAttempts = DB::table('exam_attempts')->whereIn('exam_id', $next->keys())->get()->keyBy('id');
                $attempts = $attempts->union($newAttempts);
                $frontier = $newAttempts->keys();
            }
        }

        if ($removedExams->isNotEmpty()) {
            $exports = $exports->union(DB::table('exam_exports')->whereIn('exam_id', $removedExams->keys())->get()->keyBy('id'));
        }

        $attempts = $attempts->sortKeys();
        $exports = $exports->sortKeys();
        $removedExams = $removedExams->sortKeys();
        $attemptRows = $attempts->map(fn (object $row): array => [
            'id' => $row->id,
            'exam_id' => $row->exam_id,
            'started_at' => $row->started_at,
            'status' => $row->submitted_at !== null ? 'submitted'
                : ($row->expires_at !== null && now()->gte($row->expires_at) ? 'expired' : 'open'),
            'score' => $row->original_correct_count,
        ])->values()->all();
        $exportRows = $exports->map(fn (object $row): array => [
            'id' => $row->id, 'exam_id' => $row->exam_id, 'format' => $row->format, 'created_at' => $row->created_at,
            'files' => array_values(array_column(json_decode($row->files, true, flags: JSON_THROW_ON_ERROR), 'name')),
        ])->values()->all();

        return [
            'exam' => ['id' => $root->id, 'title' => $root->title, 'archived' => $root->archived_at !== null],
            'kind' => $kind,
            'ids' => array_values($ids),
            'exams' => $removedExams->map(fn (object $row): array => ['id' => $row->id, 'title' => $row->title])->values()->all(),
            'attempts' => $attemptRows,
            'exports' => $exportRows,
            'passwordRequired' => $kind === 'exam' || count($ids) > 1 || $removedExams->isNotEmpty(),
            'token' => hash_hmac('sha256', json_encode([
                $session, $user, $kind, $ids, $root, $removedExams, $attempts, $attemptRows, $exports,
            ], JSON_THROW_ON_ERROR), (string) config('app.key')),
        ];
    }

    public function delete(int $user, int $exam, string $kind, array $ids, string $session, string $token, ?string $confirmation, bool $verifiedPassword): array
    {
        [$plan, $directories] = DB::transaction(function () use ($user, $exam, $kind, $ids, $session, $token, $confirmation, $verifiedPassword): array {
            // Serialize mutations before recalculating the deletion scope, including on SQLite.
            DB::table('exams')->where('id', $exam)->where('user_id', $user)->update(['counted_at' => DB::raw('counted_at')]);
            $plan = $this->preview($user, $exam, $kind, $ids, $session);
            if (! hash_equals($plan['token'], $token)) {
                throw ValidationException::withMessages(['deletion' => 'Phạm vi xóa đã thay đổi. Hãy kiểm tra lại bản xem trước.']);
            }
            if ($plan['passwordRequired'] && ! $verifiedPassword) {
                throw ValidationException::withMessages(['password' => 'Hãy nhập mật khẩu hiện tại.']);
            }
            if ($plan['passwordRequired'] && $confirmation !== 'XÓA') {
                throw ValidationException::withMessages(['confirmation' => 'Hãy nhập XÓA để xác nhận.']);
            }

            $exports = array_column($plan['exports'], 'id');
            $directories = $this->exportDirectories(DB::table('exam_exports')->whereIn('id', $exports)->pluck('files'));
            foreach (array_chunk($directories, 100) as $batch) {
                DB::table('exam_export_cleanup')->insertOrIgnore(array_map(fn (string $directory): array => ['directory' => $directory], $batch));
            }
            foreach (array_chunk($exports, 100) as $batch) {
                DB::table('exam_exports')->whereIn('id', $batch)->delete();
            }
            foreach (array_chunk(array_column($plan['attempts'], 'id'), 100) as $batch) {
                DB::table('exam_attempts')->whereIn('id', $batch)->delete();
            }
            foreach (array_chunk(array_column($plan['exams'], 'id'), 100) as $batch) {
                DB::table('exam_questions')->whereIn('exam_id', $batch)->delete();
                DB::table('exams')->whereIn('id', $batch)->delete();
            }

            return [$plan, $directories];
        });

        $plan['cleanup_pending'] = $this->cleanExports($directories);

        return $plan;
    }

    public function cleanExports(?array $directories = null): int
    {
        $disk = Storage::disk('local');
        $pending = 0;
        $directories ??= DB::table('exam_export_cleanup')->orderBy('directory')->limit(100)->pluck('directory')->all();
        foreach ($directories as $directory) {
            try {
                if (! $disk->directoryExists($directory) || $disk->deleteDirectory($directory)) {
                    DB::table('exam_export_cleanup')->where('directory', $directory)->delete();

                    continue;
                }
            } catch (Throwable $exception) {
                report($exception);
            }
            $pending++;
        }

        return $pending;
    }

    private function exportDirectories(Collection $exports): array
    {
        return $exports->flatMap(function (string $files): array {
            $directories = [];
            foreach (json_decode($files, true, flags: JSON_THROW_ON_ERROR) as $file) {
                if (! preg_match('#^(exam-exports/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/(?:exam|answer_key)\.(?:pdf|docx)$#iD', $file['path'] ?? '', $match)) {
                    throw ValidationException::withMessages(['deletion' => 'Đường dẫn tệp xuất không hợp lệ. Hệ thống chưa áp dụng lượt xóa.']);
                }
                $directories[] = $match[1];
            }

            return $directories;
        })->unique()->values()->all();
    }
}
