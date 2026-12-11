<?php

namespace App\Http\Controllers;

use App\ExamGenerator;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ExamManagementController extends Controller
{
    public function edit(Request $request, int $exam): Response
    {
        $record = $this->owned($request, $exam)->first();
        abort_unless($record, 404);
        $settings = json_decode($record->settings, true, flags: JSON_THROW_ON_ERROR);

        return Inertia::render('ExamEdit', [
            'exam' => [
                'id' => $exam,
                'title' => $record->title,
                'minutes' => $record->time_limit_seconds === null ? null : (int) ceil($record->time_limit_seconds / 60),
                'order' => $settings['order'] ?? 'grouped',
                'shuffle_options' => $settings['shuffle_options'] ?? false,
            ],
        ]);
    }

    public function update(Request $request, ExamGenerator $generator, int $exam): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'order' => ['required', Rule::in(['grouped', 'shuffled'])],
            'shuffle_options' => ['required', 'boolean'],
        ]);

        $new = DB::transaction(function () use ($request, $exam, $data, $generator): ?int {
            $query = $this->owned($request, $exam);
            $query->update(['counted_at' => DB::raw('counted_at')]);
            $record = $query->first();
            abort_unless($record, 404);
            $settings = json_decode($record->settings, true, flags: JSON_THROW_ON_ERROR);
            $changedOrder = $data['order'] !== ($settings['order'] ?? 'grouped')
                || (bool) $data['shuffle_options'] !== (bool) ($settings['shuffle_options'] ?? false);

            if ($changedOrder) {
                $used = $record->counted_at !== null
                    || DB::table('exam_attempts')->where('exam_id', $exam)->exists()
                    || DB::table('exam_exports')->where('exam_id', $exam)->exists();

                return $generator->changeOrder($record, $data, $used);
            }

            $query->update([
                'title' => $data['title'],
                'time_limit_seconds' => isset($data['minutes']) ? (int) $data['minutes'] * 60 : null,
            ]);

            return null;
        });

        return $new === null
            ? to_route('exams.index')->with('notice', 'Đã lưu cấu hình đề.')
            : to_route('exams.index')->with('notice', 'Đã tạo bản đề với thứ tự mới. Bấm Bắt đầu để làm bản đề này.');
    }

    public function archive(Request $request, int $exam): RedirectResponse
    {
        $archived = $request->validate(['archived' => ['required', 'boolean']])['archived'];
        $query = $this->owned($request, $exam);
        abort_unless($query->exists(), 404);
        $query->update(['archived_at' => $archived ? now() : null]);

        return back()->with('notice', $archived ? 'Đã lưu trữ đề.' : 'Đã khôi phục đề.');
    }

    private function owned(Request $request, int $exam): Builder
    {
        return DB::table('exams')->where('id', $exam)->where('user_id', $request->user()->id);
    }
}
