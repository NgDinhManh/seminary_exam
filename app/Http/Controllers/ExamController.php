<?php

namespace App\Http\Controllers;

use App\ExamAttempts;
use App\ExamExporter;
use App\ExamGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ExamController extends Controller
{
    public function index(Request $request): Response
    {
        $archived = $request->boolean('archived');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'type' => ['nullable', Rule::in(['standard', 'custom', 'review'])],
            'topics' => ['sometimes', 'array', 'list'],
            'topics.*' => ['required', 'string', 'max:255', 'distinct'],
            'sort' => ['nullable', Rule::in(['newest', 'oldest'])],
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from_date') ? ['after_or_equal:from_date'] : [])],
        ], [
            'to_date.after_or_equal' => 'Đến ngày phải bằng hoặc sau Từ ngày.',
        ]);
        $sort = ($filters['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc';
        $owned = DB::table('exams')->where('exams.user_id', $request->user()->id)
            ->when($archived, fn ($query) => $query->whereNotNull('exams.archived_at'), fn ($query) => $query->whereNull('exams.archived_at'));
        $topics = DB::table('exam_questions')->whereIn('exam_id', (clone $owned)->select('exams.id'))
            ->distinct()->orderBy('topic_name')->pluck('topic_name');

        $from = isset($filters['from_date']) ? CarbonImmutable::parse($filters['from_date'], 'Asia/Bangkok')->utc() : null;
        $until = isset($filters['to_date']) ? CarbonImmutable::parse($filters['to_date'], 'Asia/Bangkok')->addDay()->utc() : null;
        $exams = (clone $owned)
            ->when($from, fn ($query) => $query->where('exams.created_at', '>=', $from))
            ->when($until, fn ($query) => $query->where('exams.created_at', '<', $until))
            ->when(isset($filters['search']), fn ($query) => $query->whereLike('exams.title', '%'.$filters['search'].'%'))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query
                ->where('exams.is_mistake_review', $type === 'review')
                ->when($type !== 'review', fn ($query) => $query->where('exams.type', $type)))
            ->when($filters['topics'] ?? [], fn ($query, $selected) => $query->whereExists(
                DB::table('exam_questions')->selectRaw('1')->whereColumn('exam_id', 'exams.id')->whereIn('topic_name', $selected)
            ))
            ->orderBy('exams.created_at', $sort)->orderBy('exams.id', $sort);

        return Inertia::render('ExamHistory', [
            'archived' => $archived,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'type' => $filters['type'] ?? '',
                'topics' => $filters['topics'] ?? [],
                'sort' => $filters['sort'] ?? 'newest',
                'from_date' => $filters['from_date'] ?? '',
                'to_date' => $filters['to_date'] ?? '',
            ],
            'topics' => $topics,
            'exams' => $this->withActions($exams)->paginate(12)->withQueryString()
                ->through(fn (object $exam): array => $this->examSummary($exam)),
        ]);
    }

    public function show(Request $request, ExamAttempts $attempts, int $exam): Response
    {
        $record = $this->withActions(DB::table('exams')->where('exams.user_id', $request->user()->id))
            ->addSelect('exams.settings', 'exams.time_limit_seconds')
            ->where('exams.id', $exam)->first();
        abort_unless($record, 404);

        $topics = DB::table('exam_questions')->where('exam_id', $exam)->select('topic_name')
            ->selectRaw('COUNT(*) AS question_count')->groupBy('topic_name')->orderByRaw('MIN(position)')->get();

        $runs = DB::table('exam_attempts')->where('exam_id', $exam)->latest('id')->paginate(12, ['*'], 'attempt_page')->withQueryString();
        $answerCounts = DB::table('exam_answers as answers')->whereIn('answers.exam_attempt_id', $runs->getCollection()->pluck('id'))
            ->join('exam_questions as questions', 'questions.id', '=', 'answers.exam_question_id')
            ->select('answers.exam_attempt_id')->selectRaw('COUNT(*) AS answered')
            ->selectRaw('SUM(CASE WHEN answers.selected_option <> COALESCE(
                (SELECT correct_option FROM answer_corrections WHERE question_revision_id = questions.question_revision_id ORDER BY id DESC LIMIT 1),
                questions.correct_option_at_creation
            ) THEN 1 ELSE 0 END) AS incorrect')
            ->groupBy('answers.exam_attempt_id')->get()->keyBy('exam_attempt_id');
        $settings = json_decode($record->settings, true, flags: JSON_THROW_ON_ERROR);

        return Inertia::render('ExamDetail', [
            'exam' => [
                ...$this->examSummary($record),
                'time_limit_seconds' => $record->time_limit_seconds,
                'order' => $settings['order'] ?? null,
                'shuffle_options' => $settings['shuffle_options'] ?? null,
                'scope' => $record->is_mistake_review ? null : ($settings['scope'] ?? null),
            ],
            'topics' => $topics,
            'exports' => DB::table('exam_exports')->where('exam_id', $exam)->latest('id')
                ->paginate(8, ['id', 'format', 'layout', 'files', 'created_at'], 'export_page')->withQueryString()
                ->through(function (object $export): array {
                    $files = json_decode($export->files, true, flags: JSON_THROW_ON_ERROR);

                    return [
                        'id' => $export->id,
                        'format' => $export->format,
                        'layout' => $export->layout,
                        'created_at' => $export->created_at,
                        'files' => array_map(fn (string $part): array => [
                            'part' => $part, 'name' => $files[$part]['name'],
                        ], array_keys($files)),
                    ];
                }),
            'attempts' => $runs->through(function (object $attempt) use ($answerCounts, $attempts, $record): array {
                $answered = (int) ($answerCounts[$attempt->id]->answered ?? 0);
                $incorrect = (int) ($answerCounts[$attempt->id]->incorrect ?? 0);

                return [
                    'id' => $attempt->id,
                    'started_at' => $attempt->started_at,
                    'submitted_at' => $attempt->submitted_at,
                    'score' => $attempt->submitted_at === null ? null : $answered - $incorrect,
                    'original_score' => $attempt->original_correct_count,
                    'status' => $attempt->submitted_at !== null ? 'submitted' : ($attempts->expired($attempt) ? 'expired' : 'open'),
                    'incorrect' => $incorrect,
                    'blank' => $record->question_count - $answered,
                ];
            }),
        ]);
    }

    public function questions(Request $request, ExamAttempts $attempts, int $exam): Response
    {
        $record = DB::table('exams')->where('user_id', $request->user()->id)->where('id', $exam)
            ->first(['id', 'title']);
        abort_unless($record, 404);

        $filters = $request->validate([
            'topic' => ['nullable', 'string', 'max:255'],
            'search' => ['nullable', 'string', 'max:150'],
        ]);
        $snapshot = DB::table('exam_questions as questions')->where('questions.exam_id', $exam);
        $topics = (clone $snapshot)->select('questions.topic_name')->distinct()->orderBy('questions.topic_name')->pluck('topic_name');
        $showAnswers = $request->boolean('show_answers', true);
        $questions = $snapshot->join('question_revisions as revisions', 'revisions.id', '=', 'questions.question_revision_id')
            ->when(isset($filters['topic']), fn ($query) => $query->where('questions.topic_name', $filters['topic']))
            ->when(isset($filters['search']), fn ($query) => $query->whereLike('revisions.prompt', '%'.$filters['search'].'%'))
            ->select('questions.id', 'questions.position', 'questions.topic_name', 'questions.option_order', 'questions.question_id', 'questions.question_revision_id',
                'revisions.prompt', 'revisions.option_a', 'revisions.option_b', 'revisions.option_c', 'revisions.option_d')
            ->when($showAnswers, fn ($query) => $query->selectRaw('COALESCE(
                (SELECT correct_option FROM answer_corrections WHERE question_revision_id = questions.question_revision_id ORDER BY id DESC LIMIT 1),
                questions.correct_option_at_creation
            ) AS correct_option'))
            ->orderBy('questions.position')->paginate(10)->withQueryString()
            ->through(function (object $question) use ($attempts, $showAnswers): array {
                $order = json_decode($question->option_order, true, flags: JSON_THROW_ON_ERROR);

                return [
                    'id' => $question->id,
                    'position' => $question->position,
                    'prompt' => $question->prompt,
                    'topic' => $question->topic_name,
                    'options' => $attempts->displayOptions($question, $order),
                    ...($showAnswers ? [
                        'correct' => $attempts->displayedOption($order, $question->correct_option),
                        ...($question->correct_option === null ? ['answer_url' => route('questions.correction', [
                            'question' => $question->question_id, 'revision' => $question->question_revision_id,
                        ], absolute: false)] : []),
                    ] : []),
                ];
            });

        return Inertia::render('ExamQuestions', [
            'exam' => $record,
            'topics' => $topics,
            'filters' => ['topic' => $filters['topic'] ?? '', 'search' => $filters['search'] ?? ''],
            'showAnswers' => $showAnswers,
            'questions' => $questions,
        ]);
    }

    private function withActions(Builder $query): Builder
    {
        return $query->select('exams.id', 'exams.title', 'exams.type', 'exams.created_at', 'exams.archived_at', 'exams.counted_at', 'exams.is_mistake_review')
            ->selectSub(DB::table('exam_questions')->selectRaw('COUNT(*)')->whereColumn('exam_id', 'exams.id'), 'question_count')
            ->selectSub(ExamAttempts::unansweredQuestions()->selectRaw('COUNT(*)')->whereColumn('pending.exam_id', 'exams.id'), 'unanswered_count')
            ->selectSub(DB::table('exam_exports')->selectRaw('COUNT(*)')->whereColumn('exam_id', 'exams.id'), 'export_count')
            ->selectSub(DB::table('exam_attempts')->selectRaw('COUNT(*)')->whereColumn('exam_id', 'exams.id'), 'attempt_count')
            ->selectSub(DB::table('exam_attempts')->select('id')->whereColumn('exam_id', 'exams.id')->whereNull('submitted_at')
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->latest('id')->limit(1), 'open_attempt_id');
    }

    private function examSummary(object $exam): array
    {
        return [
            'id' => $exam->id,
            'title' => $exam->title,
            'type' => $exam->is_mistake_review ? 'review' : $exam->type,
            'created_at' => $exam->created_at,
            'archived' => $exam->archived_at !== null,
            'question_count' => $exam->question_count,
            'unanswered_count' => (int) $exam->unanswered_count,
            'has_attempts' => $exam->attempt_count > 0,
            'open_attempt_id' => $exam->open_attempt_id,
            'can_delete' => (bool) $exam->is_mistake_review || (! $exam->export_count && ! $exam->attempt_count),
        ];
    }

    public function create(Request $request): Response
    {
        $templates = DB::table('exam_templates')->where('user_id', $request->user()->id)->where('type', 'standard')
            ->orderBy('name')->get(['id', 'name', 'settings'])->map(fn (object $template): array => [
                'id' => $template->id,
                'name' => $template->name,
                'settings' => json_decode($template->settings, true, flags: JSON_THROW_ON_ERROR),
            ]);

        $selected = $request->integer('template');
        abort_if($selected !== 0 && ! $templates->contains('id', $selected), 404);

        return Inertia::render('ExamSetup', [
            'topics' => DB::table('topics')->whereNull('archived_at')->select('id', 'name')
                ->selectSub(DB::table('questions')->selectRaw('COUNT(*)')->whereColumn('topic_id', 'topics.id')->whereNull('questions.archived_at')->where('status', 'ready'), 'available')
                ->selectSub(DB::table('questions')->selectRaw('COUNT(*)')->whereColumn('topic_id', 'topics.id')->whereNull('questions.archived_at')->where('status', 'unanswered'), 'unanswered')
                ->orderBy('position')->orderBy('name')->get(),
            'templates' => $templates,
            'selectedTemplate' => $selected ?: null,
        ]);
    }

    public function store(Request $request, ExamGenerator $generator, ExamAttempts $attempts, ExamExporter $exporter): RedirectResponse
    {
        $user = $request->user()->id;
        $data = $request->validate([
            'template_id' => ['nullable', 'integer', Rule::exists('exam_templates', 'id')->where('user_id', $user)],
            'title' => ['nullable', 'string', 'max:150'],
            'delivery' => ['sometimes', Rule::in(['online', 'print'])],
            'allow_unanswered' => ['sometimes', 'boolean'],
            'format' => ['nullable', 'required_if:delivery,print', Rule::in(ExamExporter::FORMATS)],
            'layout' => ['nullable', 'required_if:delivery,print', Rule::in(ExamExporter::LAYOUTS)],
        ]);
        $template = isset($data['template_id']) ? (int) $data['template_id'] : null;
        $title = $data['title'] ?? ($template === null ? null : DB::table('exam_templates')->where('user_id', $user)->where('id', $template)->value('name'));
        $settings = $generator->settings($request->all());
        if (($data['delivery'] ?? 'online') === 'print' && ($data['allow_unanswered'] ?? false)) {
            $settings['allow_unanswered'] = true;
        }
        $generate = fn (): int => $generator->generate($user, $settings, $template, $title);

        if (($data['delivery'] ?? 'online') === 'print') {
            $exam = $exporter->create($user, $generate, $data['format'], $data['layout']);

            return redirect()->to(route('exams.show', $exam).'#exam-exports')
                ->with('notice', 'Đã tạo đề để in. Bạn có thể tải file trong Các lượt xuất.');
        }

        $attempt = DB::transaction(fn (): int => $attempts->start($generate(), $user));

        return to_route('exam-attempts.show', $attempt);
    }

    public function retry(Request $request, ExamAttempts $attempts, int $exam): RedirectResponse
    {
        return to_route('exam-attempts.show', $attempts->start($exam, $request->user()->id));
    }
}
