<?php

namespace App;

use App\Http\Controllers\AccountController;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SystemReset
{
    private const TABLES = [
        'exam_answers', 'exam_exports', 'exam_questions', 'exam_attempts',
        'exams', 'exam_templates', 'exam_question_usage',
        'document_import_items', 'document_imports', 'answer_corrections',
        'question_revisions', 'questions', 'topics',
        'jobs', 'job_batches', 'failed_jobs',
    ];

    public function preview(): array
    {
        $files = $this->files();
        $digest = hash_init('sha256', HASH_HMAC, (string) config('app.key'));
        hash_update($digest, serialize($files));
        $counts = [];
        foreach (self::TABLES as $table) {
            $counts[$table] = 0;
            hash_update($digest, $table);
            foreach (DB::table($table)->orderBy('rowid')->cursor() as $row) {
                $counts[$table]++;
                hash_update($digest, serialize($row));
            }
        }

        return ['counts' => $counts, 'files' => count($files), 'token' => hash_final($digest)];
    }

    public function apply(User $user, string $token, ExamDeletion $exams, DocumentImportDeletion $imports): int
    {
        [$directories, $files] = DB::transaction(function () use ($user, $token): array {
            DB::table('users')->where('id', $user->id)->update(['updated_at' => DB::raw('updated_at')]);
            $this->check($token, $this->preview()['token']);
            $directories = Storage::disk('local')->directories('exam-exports');
            $files = array_values(array_filter($this->files(), fn (string $path): bool => ! str_starts_with($path, 'exam-exports/') || dirname($path) === 'exam-exports'));

            foreach (self::TABLES as $table) {
                DB::table($table)->delete();
            }
            foreach (array_chunk($directories, 500) as $chunk) {
                DB::table('exam_export_cleanup')->insertOrIgnore(array_map(fn (string $path): array => ['directory' => $path], $chunk));
            }
            foreach (array_chunk($files, 500) as $chunk) {
                DB::table('import_file_cleanup')->insertOrIgnore(array_map(fn (string $path): array => ['path' => $path], $chunk));
            }

            AccountController::revokeSessions($user);

            return [
                DB::table('exam_export_cleanup')->orderBy('directory')->pluck('directory')->all(),
                DB::table('import_file_cleanup')->orderBy('path')->pluck('path')->all(),
            ];
        });

        return $exams->cleanExports($directories) + $imports->cleanFiles($files);
    }

    public function check(string $expected, string $current): void
    {
        if (! hash_equals($current, $expected)) {
            throw ValidationException::withMessages(['reset' => 'Dữ liệu đã thay đổi. Hãy tải lại bản xem trước và yêu cầu mã mới.']);
        }
    }

    private function files(): array
    {
        $disk = Storage::disk('local');
        $files = [...$disk->allFiles('word-imports'), ...$disk->allFiles('pdf-imports'), ...$disk->allFiles('exam-exports')];
        sort($files);

        return $files;
    }
}
