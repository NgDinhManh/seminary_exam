<?php

namespace App\Http\Controllers;

use App\AccountMail;
use App\LocalStudyData;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function setup(Request $request): Response
    {
        $keyRequired = (bool) config('app.local_setup_key_file');
        abort_if(User::query()->exists(), 404);
        abort_unless($keyRequired || in_array($request->ip(), ['127.0.0.1', '::1'], true), 404);

        return Inertia::render('AccountAccess', ['mode' => 'setup', 'setupKeyRequired' => $keyRequired]);
    }

    public function create(Request $request): RedirectResponse
    {
        $this->requireNewLocalInstall($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)],
        ]);

        $user = DB::transaction(function () use ($data): User {
            $user = User::query()->create($data);
            LocalStudyData::claimOrphans($user->id);

            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('account_session', $user->getRememberToken());

        return to_route('settings.account')->with('notice', 'Đã tạo tài khoản. Bạn có thể gửi email thử ở đây.');
    }

    private function requireNewLocalInstall(Request $request): void
    {
        abort_if(User::query()->exists(), 404);
        $file = config('app.local_setup_key_file');
        if (! is_string($file) || $file === '') {
            abort_unless(in_array($request->ip(), ['127.0.0.1', '::1'], true), 404);

            return;
        }

        $key = $request->input('setup_key');
        $expected = is_readable($file) ? trim(file_get_contents($file)) : '';
        abort_unless(strlen($expected) === 64 && is_string($key) && hash_equals($expected, $key), 404);
    }

    public function forgot(): Response
    {
        return Inertia::render('AccountAccess', ['mode' => 'forgot']);
    }

    public function sendResetLink(Request $request, AccountMail $mail): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        if (! $mail->available()) {
            throw ValidationException::withMessages(['mail' => 'Chưa cấu hình dịch vụ gửi email thật. Bạn có thể dùng lệnh php artisan seminary:recover trên máy cài.']);
        }
        Password::sendResetLink($data, function (User $user, string $token) use ($mail): void {
            $url = rtrim((string) config('app.url'), '/').route('password.reset', [
                'token' => $token, 'email' => $user->email,
            ], absolute: false);
            $mail->send($user->email, 'seminary_exam · Đặt lại mật khẩu', "Mở liên kết trên máy đang chạy ứng dụng để đặt mật khẩu mới:\n{$url}");
        });

        return back()->with('notice', 'Nếu địa chỉ khớp với tài khoản, hệ thống sẽ gửi liên kết đặt lại mật khẩu.');
    }

    public function resetForm(Request $request, string $token): Response
    {
        return Inertia::render('AccountAccess', ['mode' => 'reset', 'token' => $token, 'email' => $request->query('email', '')]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:128'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)],
        ]);
        $status = Password::reset($data, function (User $user, string $password): void {
            $user->password = $password;
            self::revokeSessions($user);
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'Liên kết không hợp lệ hoặc đã hết hạn. Hãy yêu cầu liên kết mới.']);
        }

        return to_route('login')->with('notice', 'Đã đặt lại mật khẩu. Hãy đăng nhập bằng mật khẩu mới.');
    }

    public function show(Request $request, AccountMail $mail): Response
    {
        return Inertia::render('AccountSettings', [
            'name' => $request->user()->name, 'email' => $request->user()->email,
            'mailAvailable' => $mail->available(),
            'emailStep' => $request->session()->has('email_new') ? 'new' : ($request->session()->has('email_old') ? 'old' : null),
        ]);
    }

    public function changeName(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255']], [
            'name.required' => 'Hãy nhập tên hiển thị.',
            'name.max' => 'Tên hiển thị tối đa 255 ký tự.',
        ]);
        $request->user()->update($data);

        return to_route('settings.account')->with('notice', 'Đã cập nhật tên hiển thị.');
    }

    public function testMail(Request $request, AccountMail $mail): RedirectResponse
    {
        $mail->send($request->user()->email, 'seminary_exam · Email thử', 'Nếu bạn đọc được thư này, bản cài đã gửi email thành công.');

        return back()->with('notice', 'Đã gửi email thử. Hãy kiểm tra hộp thư.');
    }

    public function changePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['bail', 'required', 'string', 'current_password'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)],
        ], ['current_password.current_password' => 'Mật khẩu hiện tại không đúng.']);
        $user = $request->user();
        $user->password = $data['password'];
        self::revokeSessions($user);

        return self::endSession($request, 'Đã đổi mật khẩu. Hãy đăng nhập lại.');
    }

    public function startEmailChange(Request $request, AccountMail $mail): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'current_password' => ['bail', 'required', 'string', 'current_password'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        ], ['current_password.current_password' => 'Mật khẩu hiện tại không đúng.']);
        $request->session()->forget(['email_old', 'email_new']);
        $mail->issue($request, 'email_old', $user->email, 'Xác nhận qua email hiện tại', ['email' => $data['email']]);

        return back()->with('notice', 'Đã gửi mã xác nhận đến email hiện tại.');
    }

    public function verifyEmailChange(Request $request, AccountMail $mail): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        if ($request->session()->has('email_new')) {
            $context = $mail->verify($request, 'email_new', $data['code']);
            $user = $request->user();
            Password::deleteToken($user);
            $user->email = $context['email'];
            $user->email_verified_at = now();
            self::revokeSessions($user);

            return self::endSession($request, 'Đã đổi email. Hãy đăng nhập bằng email mới.');
        }

        $context = $mail->verify($request, 'email_old', $data['code']);
        $mail->issue($request, 'email_new', $context['email'], 'Xác minh email mới', $context);

        return back()->with('notice', 'Đã gửi mã xác minh đến email mới.');
    }

    public static function revokeSessions(User $user, bool $deleteResetToken = true): void
    {
        DB::transaction(function () use ($user, $deleteResetToken): void {
            $user->setRememberToken(Str::random(60));
            $user->save();
            if ($deleteResetToken) {
                Password::deleteToken($user);
            }
            DB::table('sessions')->where('user_id', $user->id)->delete();
        });
    }

    public static function endSession(Request $request, string $notice, string $type = 'success'): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Inertia::clearHistory();

        return to_route('login')->with(['notice' => $notice, 'notice_type' => $type]);
    }
}
