<?php

namespace App\Http\Controllers;

use App\ExamExporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExamExportController extends Controller
{
    public function store(Request $request, ExamExporter $exporter, int $exam): RedirectResponse
    {
        $data = $request->validate([
            'format' => ['required', Rule::in(ExamExporter::FORMATS)],
            'layout' => ['required', Rule::in(ExamExporter::LAYOUTS)],
        ]);

        $exporter->create($request->user()->id, fn (): int => $exam, $data['format'], $data['layout']);

        return redirect()->to(route('exams.show', $exam).'#exam-exports')->with('notice', 'Đã xuất đề. Bạn có thể tải file trong Các lượt xuất.');
    }

    public function download(Request $request, int $exam, int $export, string $part): StreamedResponse
    {
        $record = DB::table('exam_exports')
            ->join('exams', 'exams.id', '=', 'exam_exports.exam_id')
            ->where('exams.user_id', $request->user()->id)->where('exams.id', $exam)
            ->where('exam_exports.id', $export)->first(['exam_exports.files', 'exam_exports.format']);
        abort_unless($record, 404);

        $file = json_decode($record->files, true, flags: JSON_THROW_ON_ERROR)[$part] ?? null;
        $disk = Storage::disk('local');
        abort_unless($file && $disk->exists($file['path']), 404);

        return $disk->download($file['path'], $file['name'], [
            'Content-Type' => $record->format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }
}
