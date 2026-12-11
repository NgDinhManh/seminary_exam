<?php

namespace App\Http\Controllers;

use App\DocumentImportDeletion;
use App\QuestionManagement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DocumentImportDeletionController extends Controller
{
    public function preview(Request $request, DocumentImportDeletion $deletion): JsonResponse
    {
        $ids = $this->selection($request);

        return response()->json($deletion->preview($request->user()->id, $ids, $request->session()->getId()))
            ->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, DocumentImportDeletion $deletion): RedirectResponse
    {
        $ids = $this->selection($request);
        $count = count($ids);
        $bulk = $count > 1;
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'password' => $bulk ? ['bail', 'required', 'string', 'current_password'] : ['exclude'],
            'confirmation' => $bulk ? ['required', 'string', 'in:XÓA '.$count.' TÀI LIỆU'] : ['exclude'],
        ], [
            'password.required' => 'Hãy nhập mật khẩu hiện tại.',
            'password.current_password' => 'Mật khẩu hiện tại không đúng.',
            'confirmation.required' => 'Hãy nhập cụm từ xác nhận.',
            'confirmation.in' => "Hãy nhập XÓA {$count} TÀI LIỆU để xác nhận.",
        ]);

        $result = $deletion->delete($request->user()->id, $ids, $request->session()->getId(), $data['token']);
        $waiting = $result['cleanup_pending'] > 0;
        $notice = "Đã xóa {$count} tài liệu khỏi danh sách.";
        if ($waiting) {
            $notice .= ' Một số tệp nguồn trên máy chủ đang chờ dọn.';
        }
        $saved = array_sum(array_column($result['documents'], 'accepted'));
        if ($saved > 0) {
            $notice .= " {$saved} câu đã lưu vẫn có trong ngân hàng.";
        }

        return back()->with(['notice' => $notice, 'notice_type' => $waiting ? 'warning' : 'success']);
    }

    public function previewRecall(Request $request, QuestionManagement $management, int $document): JsonResponse
    {
        return response()->json($management->previewImportRecall($request->user()->id, $document, $request->session()->getId()))
            ->header('Cache-Control', 'no-store');
    }

    public function recall(Request $request, QuestionManagement $management, int $document): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'password' => ['bail', 'required', 'string', 'current_password'],
            'confirmation' => ['required', 'string', 'max:40'],
        ], [
            'password.required' => 'Hãy nhập mật khẩu hiện tại.',
            'password.current_password' => 'Mật khẩu hiện tại không đúng.',
            'confirmation.required' => 'Hãy nhập cụm từ xác nhận.',
        ]);

        $result = $management->recallImport($request->user()->id, $document, $request->session()->getId(), $data['token'], $data['confirmation']);

        return back()->with('notice', "Đã thu hồi câu hỏi từ lô nhập. Xóa vĩnh viễn {$result['deleteCount']} câu, lưu trữ {$result['archiveCount']} câu.");
    }

    private function selection(Request $request): array
    {
        return $request->validate([
            'ids' => ['required', 'array', 'list', 'min:1', 'max:'.DocumentImportDeletion::PAGE_SIZE],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ])['ids'];
    }
}
