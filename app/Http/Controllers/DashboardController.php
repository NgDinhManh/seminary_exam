<?php

namespace App\Http\Controllers;

use App\ExamAttempts;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    private const TIMEZONE = 'Asia/Bangkok';

    public function __invoke(Request $request, ExamAttempts $examAttempts): Response
    {
        $filters = $request->validate([
            'days' => ['sometimes', 'integer', 'in:7,30,90'],
            'type' => ['sometimes', 'in:all,standard,custom,review'],
        ]);
        $days = (int) ($filters['days'] ?? 30);
        $type = $filters['type'] ?? 'all';
        $now = now();
        $today = $now->copy()->tz(self::TIMEZONE)->startOfDay();
        $start = $today->copy()->subDays($days - 1);
        $range = [$start->copy()->utc(), $today->copy()->addDay()->utc()];
        $userId = $request->user()->id;

        $exams = DB::table('exams')->where('exams.user_id', $userId);
        $attempts = DB::table('exam_attempts as attempts')->join('exams', 'exams.id', '=', 'attempts.exam_id')->where('exams.user_id', $userId);
        $imports = DB::table('document_imports as documents')->where('documents.user_id', $userId)->whereNull('documents.deleted_at');
        $exports = DB::table('exam_exports as exports')->join('exams', 'exams.id', '=', 'exports.exam_id')->where('exams.user_id', $userId);

        $pending = (clone $imports)->whereNull('documents.archived_at')
            ->join('document_import_items as items', 'items.document_import_id', '=', 'documents.id')->where('items.status', 'pending')
            ->selectRaw('COUNT(DISTINCT documents.id) AS documents, COUNT(*) AS questions')->first();
        $open = (clone $attempts)->whereNull('attempts.submitted_at')
            ->where(fn (Builder $query) => $query->whereNull('attempts.expires_at')->orWhere('attempts.expires_at', '>', $now))
            ->select('attempts.id', 'exams.title')
            ->selectSub(DB::table('exam_questions')->selectRaw('COUNT(*)')->whereColumn('exam_id', 'exams.id'), 'total')
            ->selectSub(DB::table('exam_answers')->selectRaw('COUNT(*)')->whereColumn('exam_attempt_id', 'attempts.id'), 'answered')
            ->addSelect('attempts.expires_at')->latest('attempts.started_at')->latest('attempts.id')->first();
        if ($open?->expires_at !== null) {
            $open->expires_at = Carbon::parse($open->expires_at)->toIso8601String();
        }

        $submitted = (clone $attempts)->whereNotNull('attempts.submitted_at');
        $results = (clone $submitted)->select('attempts.id', 'attempts.submitted_at', 'exams.title')
            ->selectRaw("CASE WHEN exams.is_mistake_review THEN 'review' ELSE exams.type END AS type")
            ->latest('attempts.submitted_at')->latest('attempts.id');
        $latest = (clone $results)->first();
        $recentResults = (clone $results)->where('attempts.submitted_at', '>=', $range[0])->where('attempts.submitted_at', '<', $range[1])
            ->when($type === 'review', fn (Builder $query) => $query->where('exams.is_mistake_review', true))
            ->when(in_array($type, ['standard', 'custom'], true), fn (Builder $query) => $query->where('exams.is_mistake_review', false)->where('exams.type', $type))
            ->limit(12)->get()->reverse()->values();
        $scores = $examAttempts->currentScores($recentResults->pluck('id')->when($latest !== null, fn (Collection $ids) => $ids->push($latest->id))->unique()->all());
        $result = fn (object $attempt): array => [...(array) $attempt,
            'correct' => (int) ($scores[$attempt->id]->correct ?? 0),
            'total' => (int) ($scores[$attempt->id]->total ?? 0),
        ];

        $topics = $this->topics();
        $bank = array_map(fn (string $status): int => $topics->sum($status), [
            'ready' => 'ready', 'unanswered' => 'unanswered', 'draft' => 'draft', 'archived' => 'archived',
        ]);
        $sources = [
            'exam' => [$exams, 'exams.created_at', 'exams.id', 'exams.title', 'exams.show'],
            'import' => [$imports, 'documents.created_at', 'documents.id', 'documents.original_name', 'imports.show'],
            'attempt' => [$submitted, 'attempts.submitted_at', 'attempts.id', 'exams.title', 'exam-attempts.show'],
            'export' => [$exports, 'exports.created_at', 'exports.id', 'exams.title', 'exams.show'],
        ];
        [$activity, $recent] = $this->activities($sources, $start, $days, $range);

        return Inertia::render('Dashboard', [
            'days' => $days, 'type' => $type,
            'openAttempt' => $open,
            'pending' => $pending,
            'latestResult' => $latest ? $result($latest) : null,
            'bank' => $bank,
            'topics' => $topics->whereNull('archived_at')->values(),
            'activity' => $activity,
            'recentResults' => $recentResults->map($result),
            'recentActivity' => $recent,
        ]);
    }

    private function topics(): Collection
    {
        return DB::table('topics')->leftJoin('questions', 'questions.topic_id', '=', 'topics.id')
            ->select('topics.id', 'topics.name', 'topics.archived_at')
            ->selectRaw("
                COUNT(CASE WHEN questions.archived_at IS NULL AND questions.status = 'ready' THEN 1 END) AS ready,
                COUNT(CASE WHEN questions.archived_at IS NULL AND questions.status = 'unanswered' THEN 1 END) AS unanswered,
                COUNT(CASE WHEN questions.archived_at IS NULL AND questions.status = 'draft' THEN 1 END) AS draft,
                COUNT(questions.archived_at) AS archived
            ")
            ->groupBy('topics.id', 'topics.name', 'topics.archived_at')
            ->orderBy('topics.position')->orderBy('topics.name')->get();
    }

    private function activities(array $sources, Carbon $start, int $days, array $range): array
    {
        $daily = [];
        $recent = collect();
        foreach ($sources as $kind => [$query, $timestamp, $id, $title, $route]) {
            // Timestamps are stored in UTC. Bangkok has a fixed UTC+07:00 offset.
            $daily[$kind] = (clone $query)->where($timestamp, '>=', $range[0])->where($timestamp, '<', $range[1])
                ->selectRaw("date({$timestamp}, '+7 hours') AS local_day, COUNT(*) AS total")->groupBy('local_day')->pluck('total', 'local_day');
            $target = $kind === 'export' ? 'exams.id' : $id;
            $rows = (clone $query)->whereNotNull($timestamp)->latest($timestamp)->latest($id)->limit(5)
                ->get(["{$id} as id", "{$target} as target", "{$title} as title", "{$timestamp} as time"]);
            $recent = $recent->concat($rows->map(fn (object $row): array => [
                'key' => $kind.'-'.$row->id, 'kind' => $kind, 'title' => $row->title, 'time' => $row->time,
                'url' => route($route, $row->target, absolute: false),
            ]));
        }

        $activity = [];
        $step = $days === 7 ? 1 : 7;
        for ($offset = 0; $offset < $days; $offset += $step) {
            $first = $start->copy()->addDays($offset);
            $length = min($step, $days - $offset);
            $counts = array_fill_keys(array_keys($sources), 0);
            for ($index = 0; $index < $length; $index++) {
                $date = $first->copy()->addDays($index)->toDateString();
                foreach ($daily as $kind => $totals) {
                    $counts[$kind] += (int) $totals->get($date, 0);
                }
            }
            $last = $first->copy()->addDays($length - 1);
            $activity[] = [
                'start' => $first->format('d/m'), 'end' => $last->format('d/m'), ...$counts,
            ];
        }

        return [$activity, $recent->sortByDesc('time')->take(5)->values()];
    }
}
