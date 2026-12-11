<?php

namespace App\Http\Controllers;

use App\AccountMail;
use App\DocumentImportDeletion;
use App\ExamDeletion;
use App\Models\User;
use App\SystemReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SystemResetController extends Controller
{
    public function show(Request $request, SystemReset $reset, AccountMail $mail): Response
    {
        return Inertia::render('SystemReset', [
            'preview' => $reset->preview(), 'mailAvailable' => $mail->available(),
            'awaitingCode' => $request->session()->has('system_reset'),
            'pending' => $request->session()->get('system_reset.context.token'),
        ]);
    }

    public function sendCode(Request $request, SystemReset $reset, AccountMail $mail): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'current_password' => ['bail', 'required', 'string', 'current_password'],
            'confirmation' => ['required', 'string', 'in:ĐẶT LẠI TOÀN BỘ'],
        ], [
            'current_password.current_password' => 'Mật khẩu hiện tại không đúng.',
            'confirmation.in' => 'Hãy nhập ĐẶT LẠI TOÀN BỘ để xác nhận.',
        ]);
        $reset->check($data['token'], $reset->preview()['token']);
        if (User::query()->count() !== 1) {
            throw ValidationException::withMessages(['reset' => 'Cần đúng một tài khoản để đặt lại bản cài này.']);
        }
        $mail->issue($request, 'system_reset', $request->user()->email, 'Xác nhận đặt lại toàn bộ hệ thống', ['token' => $data['token']]);

        return back()->with('notice', 'Đã gửi mã xác nhận đặt lại đến email đang đăng ký.');
    }

    public function destroy(Request $request, AccountMail $mail, SystemReset $reset, ExamDeletion $exams, DocumentImportDeletion $imports): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $ticket = $mail->verify($request, 'system_reset', $data['code']);
        $pending = $reset->apply($request->user(), $ticket['token'], $exams, $imports);
        $notice = $pending === 0 ? 'Đã đặt lại hệ thống. Hãy đăng nhập lại.'
            : 'Dữ liệu đã được đặt lại. Một số tệp còn chờ dọn trên máy chủ.';

        return AccountController::endSession($request, $notice, $pending === 0 ? 'success' : 'warning');
    }
}
