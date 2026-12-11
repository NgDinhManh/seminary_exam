<?php

namespace App;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class LocalStudyData
{
    public static function claimOrphans(int $account): void
    {
        if (DB::table('users')->limit(2)->pluck('id')->all() !== [$account]) {
            return;
        }

        foreach (['document_imports', 'exams'] as $table) {
            self::orphaned($table)->update(['user_id' => $account]);
        }

        $names = array_fill_keys(DB::table('exam_templates')->where('user_id', $account)->pluck('name')->all(), true);
        foreach (self::orphaned('exam_templates')->orderBy('id')->get(['id', 'name']) as $template) {
            $name = $template->name;
            for ($suffix = 2; isset($names[$name]); $suffix++) {
                $ending = ' ('.$suffix.')';
                $name = mb_substr($template->name, 0, 150 - mb_strlen($ending)).$ending;
            }
            DB::table('exam_templates')->where('id', $template->id)->update(['user_id' => $account, 'name' => $name]);
            $names[$name] = true;
        }

        $usage = self::orphaned('exam_question_usage')
            ->select('question_id', 'type')->selectRaw('SUM(uses) AS uses')
            ->groupBy('question_id', 'type')->get();
        foreach ($usage->chunk(100) as $rows) {
            DB::table('exam_question_usage')->upsert(
                $rows->map(fn (object $row): array => ['user_id' => $account, ...(array) $row])->all(),
                ['user_id', 'question_id', 'type'],
                ['uses' => DB::raw('exam_question_usage.uses + excluded.uses')],
            );
        }
        self::orphaned('exam_question_usage')->delete();
    }

    private static function orphaned(string $table): Builder
    {
        return DB::table($table)->where(fn (Builder $query) => $query->whereNull('user_id')
            ->orWhereNotIn('user_id', DB::table('users')->select('id')));
    }
}
