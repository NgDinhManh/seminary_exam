<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TopicController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Topics', [
            'topics' => DB::table('topics')->select('topics.*')->selectSub(
                DB::table('questions')->selectRaw('COUNT(*)')->whereColumn('topic_id', 'topics.id')->whereNull('questions.archived_at')->where('status', 'ready'),
                'ready_count',
            )->orderBy('position')->orderBy('name')->get()->map(function (object $topic): object {
                $topic->detect_english = (bool) $topic->detect_english;
                $topic->aliases = json_decode($topic->aliases ?? '[]', true, flags: JSON_THROW_ON_ERROR);

                return $topic;
            }),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $values = $this->validateTopic($request);

        DB::table('topics')->insert([...$values, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('notice', 'Đã thêm chủ đề.');
    }

    public function update(Request $request, int $topic): RedirectResponse
    {
        $record = DB::table('topics')->find($topic);
        abort_unless($record, 404);
        $values = $this->validateTopic($request, $topic);

        DB::table('topics')->where('id', $topic)->update([
            ...$values,
            'archived_at' => $request->has('archived')
                ? ($request->boolean('archived') ? ($record->archived_at ?? now()) : null)
                : $record->archived_at,
            'updated_at' => now(),
        ]);

        return back()->with('notice', 'Đã cập nhật chủ đề.');
    }

    public function move(Request $request, int $topic): RedirectResponse
    {
        $target = $request->validate([
            'topic_id' => ['required', 'integer', Rule::exists('topics', 'id')->whereNull('archived_at')->whereNot('id', $topic)],
        ])['topic_id'];

        $count = DB::transaction(function () use ($topic, $target): int {
            abort_unless(DB::table('topics')->where('id', $topic)->update(['archived_at' => now(), 'updated_at' => now()]), 404);

            return DB::table('questions')->where('topic_id', $topic)->update(['topic_id' => $target, 'updated_at' => now()]);
        });

        return back()->with('notice', "Đã chuyển {$count} câu và lưu trữ chủ đề cũ.");
    }

    public function destroy(int $topic): RedirectResponse
    {
        DB::transaction(function () use ($topic): void {
            $record = DB::table('topics')->find($topic);
            abort_unless($record, 404);

            if (DB::table('questions')->where('topic_id', $topic)->exists()
                || DB::table('document_import_items')->where('topic_id', $topic)->exists()
                || DB::table('document_imports')->where('default_topic_id', $topic)->exists()
                || DB::table('exam_questions')->where('topic_name', $record->name)->exists()
                || $this->usedInExamSettings($topic)) {
                throw ValidationException::withMessages(['delete' => 'Chủ đề đã được sử dụng. Bạn có thể lưu trữ chủ đề này.']);
            }

            DB::table('topics')->where('id', $topic)->delete();
        });

        return back()->with('notice', 'Đã xóa chủ đề.');
    }

    private function usedInExamSettings(int $topic): bool
    {
        foreach (['exam_templates', 'exams'] as $table) {
            foreach (DB::table($table)->select('id', 'settings')->lazyById() as $row) {
                $settings = json_decode($row->settings, true, flags: JSON_THROW_ON_ERROR);
                foreach ([...($settings['topics'] ?? []), ...($settings['topic_ids'] ?? [])] as $entry) {
                    $id = is_array($entry) ? ($entry['topic_id'] ?? $entry['id'] ?? null) : $entry;
                    if ((string) $id === (string) $topic) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /** @return array{name: string, position: int, aliases?: string, detect_english?: bool} */
    private function validateTopic(Request $request, ?int $topic = null): array
    {
        $values = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('topics')->ignore($topic)],
            'position' => ['required', 'integer', 'min:0', 'max:100000'],
            'archived' => ['sometimes', 'boolean'],
            'detect_english' => ['sometimes', 'boolean'],
            'aliases' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $data = ['name' => $values['name'], 'position' => (int) $values['position']];
        if (array_key_exists('aliases', $values)) {
            $aliases = collect(preg_split('/[\r\n,;]+/u', $values['aliases'] ?? ''))
                ->map(fn (string $alias): string => Str::squish($alias))
                ->filter()->unique(fn (string $alias): string => Str::lower($alias))->values();
            if ($aliases->count() > 30 || $aliases->contains(fn (string $alias): bool => mb_strlen($alias) > 100)) {
                throw ValidationException::withMessages(['aliases' => 'Tối đa 30 cụm nhận diện, mỗi cụm tối đa 100 ký tự.']);
            }
            $data['aliases'] = $aliases->toJson(JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        if (array_key_exists('detect_english', $values)) {
            $data['detect_english'] = (bool) $values['detect_english'];
        }

        return $data;
    }
}
