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

class ExamTemplateController extends Controller
{
    public function index(Request $request): Response
    {
        $topics = DB::table('topics')->pluck('name', 'id');
        $templates = DB::table('exam_templates')->where('user_id', $request->user()->id)->where('type', 'standard')
            ->orderBy('name')->paginate(15)->through(function (object $template) use ($topics): array {
                $settings = json_decode($template->settings, true, flags: JSON_THROW_ON_ERROR);

                return [
                    'id' => $template->id,
                    'name' => $template->name,
                    'minutes' => $settings['minutes'] ?? null,
                    'topics' => array_map(fn (array $entry): array => [
                        'name' => $topics->get($entry['topic_id'], 'Chủ đề cũ'),
                        'count' => $entry['count'],
                    ], $settings['topics'] ?? []),
                ];
            });

        return Inertia::render('ExamTemplates', ['templates' => $templates]);
    }

    public function store(Request $request, ExamGenerator $generator): RedirectResponse
    {
        $user = $request->user()->id;
        $data = $this->templateData($request, $generator);
        DB::table('exam_templates')->insert([
            ...$data, 'user_id' => $user, 'type' => 'standard', 'created_at' => now(),
        ]);

        return back()->with('notice', 'Đã lưu mẫu đề chuẩn 100 câu.');
    }

    public function update(Request $request, ExamGenerator $generator, int $template): RedirectResponse
    {
        $query = $this->owned($request, $template);
        abort_unless($query->exists(), 404);
        $query->update($this->templateData($request, $generator, $template));

        return back()->with('notice', 'Đã cập nhật mẫu đề. Các đề đã tạo giữ cấu hình của từng đề.');
    }

    public function destroy(Request $request, int $template): RedirectResponse
    {
        abort_unless($this->owned($request, $template)->delete(), 404);

        return back()->with('notice', 'Đã xóa mẫu đề.');
    }

    private function templateData(Request $request, ExamGenerator $generator, ?int $template = null): array
    {
        $name = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('exam_templates')->where('user_id', $request->user()->id)->ignore($template)],
        ], [
            'name.required' => 'Hãy nhập tên mẫu đề.',
            'name.unique' => 'Bạn đã có mẫu đề mang tên này.',
        ])['name'];

        return [
            'name' => $name,
            'settings' => json_encode($generator->settings([...$request->all(), 'type' => 'standard']), JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ];
    }

    private function owned(Request $request, int $template): Builder
    {
        return DB::table('exam_templates')->where('id', $template)->where('user_id', $request->user()->id)->where('type', 'standard');
    }
}
