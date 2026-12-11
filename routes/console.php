<?php

use App\DocumentImportDeletion;
use App\ExamDeletion;
use App\Http\Controllers\AccountController;
use App\Http\Middleware\LocalInstall;
use App\LocalStudyData;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Schedule::call(fn () => app(ExamDeletion::class)->cleanExports())->name('exam-export-cleanup')->everyTenMinutes()->withoutOverlapping();

Schedule::call(fn () => app(DocumentImportDeletion::class)->cleanFiles())->name('import-file-cleanup')->everyTenMinutes()->withoutOverlapping();

Artisan::command('seminary:account', function (): int {
    if (User::query()->exists()) {
        $this->error('Bản cài đã có tài khoản.');

        return 1;
    }

    if (function_exists('sapi_windows_cp_set')) {
        sapi_windows_cp_set(65001);
    }

    $name = trim((string) $this->ask('Tên hiển thị'));
    if (! mb_check_encoding($name, 'UTF-8') || str_contains($name, '?') || str_contains($name, "\u{FFFD}")) {
        $this->error('Tên có ký tự nghi lỗi mã hóa. Hãy nhập lại trong Terminal UTF-8 hoặc dùng Thiết lập lần đầu trên web.');

        return 1;
    }

    $data = Validator::make([
        'name' => $name,
        'email' => $this->ask('Email đăng nhập'),
        'password' => $this->secret('Mật khẩu'),
        'password_confirmation' => $this->secret('Nhập lại mật khẩu'),
    ], [
        'name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        'password' => ['required', 'confirmed', Password::min(12)],
    ])->validate();

    return Cache::store('file')->lock(LocalInstall::LOCK, 900)->block(5, function () use ($data): int {
        if (User::query()->exists()) {
            $this->error('Bản cài đã có tài khoản.');

            return 1;
        }
        DB::transaction(function () use ($data): void {
            $user = User::query()->create(Arr::only($data, ['name', 'email', 'password']));
            LocalStudyData::claimOrphans($user->id);
        });
        $this->info('Đã tạo tài khoản.');

        return 0;
    });
})->purpose('Tạo tài khoản đăng nhập cho ứng dụng ôn thi');

Artisan::command('seminary:setup-key', function (): int {
    $file = config('app.local_setup_key_file');
    if (is_string($file) && is_readable($file) && ! User::query()->exists()) {
        $key = trim(file_get_contents($file));
        if (preg_match('/^[a-f0-9]{64}$/D', $key) === 1) {
            $this->line($key);
        }
    }

    return 0;
})->purpose('Mở trang thiết lập lần đầu trong bản cài Docker');

Artisan::command('seminary:recover', function (): int {
    $user = User::query()->sole();
    $data = Validator::make([
        'password' => $this->secret('Mật khẩu mới'),
        'password_confirmation' => $this->secret('Nhập lại mật khẩu mới'),
    ], ['password' => ['required', 'confirmed', Password::min(12)]])->validate();

    Cache::store('file')->lock(LocalInstall::LOCK, 900)->block(5, function () use ($user, $data): void {
        $user->refresh();
        $user->password = $data['password'];
        AccountController::revokeSessions($user);
    });
    $this->info('Đã đặt lại mật khẩu và thu hồi phiên đăng nhập cũ.');

    return 0;
})->purpose('Khôi phục mật khẩu cho tài khoản duy nhất trên máy cài');
