<?php

namespace App\Http\Controllers;

use App\ExamDeletion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ExamDeletionController extends Controller
{
    public function preview(Request $request, ExamDeletion $deletion, int $exam): Response|RedirectResponse|JsonResponse
    {
        [$kind, $ids] = $this->selection($request);
        try {
            $preview = $deletion->preview($request->user()->id, $exam, $kind, $ids, $request->session()->getId());
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return to_route('exams.show', $exam)->withErrors($exception->errors());
        }

        return $request->expectsJson() ? response()->json($preview)->header('Cache-Control', 'no-store') : Inertia::render('ExamDeletion', $preview);
    }

    public function destroy(Request $request, ExamDeletion $deletion, int $exam): RedirectResponse
    {
        [$kind, $ids] = $this->selection($request);
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'password' => ['bail', 'nullable', 'string', 'current_password'],
            'confirmation' => ['nullable', 'string', 'max:20'],
        ], ['password.current_password' => 'Mật khẩu hiện tại không đúng.']);

        $plan = $deletion->delete(
            $request->user()->id, $exam, $kind, $ids, $request->session()->getId(),
            $data['token'], $data['confirmation'] ?? null, isset($data['password']),
        );
        $notice = 'Đã xóa '.count($plan['exams']).' đề, '.count($plan['attempts']).' lượt làm và '.count($plan['exports']).' lượt xuất.';
        if ($plan['cleanup_pending'] > 0) {
            $notice .= ' Một số tệp trên máy chủ đang chờ dọn.';
        }

        return ($kind === 'exam' ? to_route('exams.index', $plan['exam']['archived'] ? ['archived' => 1] : []) : to_route('exams.show', $exam))
            ->with(['notice' => $notice, 'notice_type' => $plan['cleanup_pending'] ? 'warning' : 'success']);
    }

    private function selection(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['exam', 'attempts', 'exports'])],
            'ids' => ['exclude_if:kind,exam', 'required', 'array', 'list', 'min:1', 'max:12'],
            'ids.*' => ['integer', 'min:1', 'distinct'],
        ]);
        $ids = array_map('intval', $data['ids'] ?? []);
        sort($ids);

        return [$data['kind'], $ids];
    }
}
