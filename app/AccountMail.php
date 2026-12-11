<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

class AccountMail
{
    public function available(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null], true);
    }

    public function send(string $email, string $subject, string $body): void
    {
        if (! $this->available()) {
            throw ValidationException::withMessages(['mail' => 'Chưa cấu hình dịch vụ gửi email thật. Hãy cấu hình SMTP và gửi thư thử.']);
        }

        try {
            Mail::raw($body, fn ($message) => $message->to($email)->subject($subject));
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['mail' => 'Gửi email thất bại. Hãy kiểm tra kết nối và cấu hình gửi thư.']);
        }
    }

    public function issue(Request $request, string $purpose, string $email, string $description, array $context): void
    {
        $request->session()->forget($purpose);
        $code = (string) random_int(100000, 999999);
        $salt = bin2hex(random_bytes(16));
        $this->send($email, 'seminary_exam · '.$description, "Mã xác nhận: {$code}\nMã dùng một lần và hết hạn sau 10 phút.");
        $request->session()->put($purpose, [
            'hash' => $this->digest($salt, $code), 'salt' => $salt,
            'expires' => now()->addMinutes(10)->timestamp, 'attempts' => 0,
            'user' => $request->user()->id, 'email' => $request->user()->email,
            'credential' => $request->user()->getRememberToken(), 'context' => $context,
        ]);
    }

    public function verify(Request $request, string $purpose, string $code): array
    {
        $ticket = $request->session()->get($purpose);
        $user = $request->user();
        if (! $ticket || $ticket['expires'] <= now()->timestamp || $ticket['user'] !== $user->id
            || $ticket['email'] !== $user->email || $ticket['credential'] !== $user->getRememberToken()) {
            $request->session()->forget($purpose);
            throw ValidationException::withMessages(['code' => 'Mã xác nhận đã hết hiệu lực. Hãy bắt đầu lại.']);
        }
        if (! hash_equals($ticket['hash'], $this->digest($ticket['salt'], $code))) {
            $ticket['attempts']++;
            if ($ticket['attempts'] >= 5) {
                $request->session()->forget($purpose);
                throw ValidationException::withMessages(['code' => 'Đã thử sai 5 lần. Hãy yêu cầu mã mới.']);
            }

            $request->session()->put($purpose, $ticket);
            throw ValidationException::withMessages(['code' => 'Mã xác nhận không đúng.']);
        }

        $request->session()->forget($purpose);

        return $ticket['context'];
    }

    private function digest(string $salt, string $code): string
    {
        return hash_hmac('sha256', $salt.'|'.$code, (string) config('app.key'));
    }
}
