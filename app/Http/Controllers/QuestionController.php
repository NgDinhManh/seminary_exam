<?php

namespace App\Http\Controllers;

use App\QuestionManagement;
use App\QuestionWriter;
use Illuminate\Database\ForeignKeyConstraintViolationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class QuestionController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $filters = $request->validate([
            'topic' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:draft,ready,unanswered,archived'],
            'search' => ['nullable', 'string', 'max:150'],
            'document_id' => ['nullable', 'integer', Rule::exists('document_imports', 'id')->where('user_id', $request->user()->id)],
        ]);

        $latest = DB::table('question_revisions')->select('question_id')
            ->selectRaw('MAX(id) AS revision_id')->groupBy('question_id');

        $questions = DB::table('questions')
            ->joinSub($latest, 'latest', 'latest.question_id', '=', 'questions.id')
            ->join('question_revisions', 'question_revisions.id', '=', 'latest.revision_id')
            ->join('topics', 'topics.id', '=', 'questions.topic_id')
            ->select('questions.id', 'topics.name as topic_name', 'question_revisions.prompt')
            ->selectRaw("CASE WHEN questions.archived_at IS NULL THEN questions.status ELSE 'archived' END AS status")
            ->selectRaw('COALESCE((SELECT correct_option FROM answer_corrections WHERE question_revision_id = question_revisions.id ORDER BY id DESC LIMIT 1), question_revisions.correct_option) AS correct_option')
            ->when($filters['topic'] ?? null, fn ($query, $topic) => $query->where('questions.topic_id', $topic))
            ->when(($filters['status'] ?? null) === 'archived', fn ($query) => $query->whereNotNull('questions.archived_at'),
                fn ($query) => $query->whereNull('questions.archived_at')->when($filters['status'] ?? null, fn ($query, $status) => $query->where('questions.status', $status)))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->whereLike('question_revisions.prompt', '%'.$search.'%'))
            ->when($filters['document_id'] ?? null, fn ($query, $document) => $query->whereExists(
                DB::table('document_import_items as items')->join('question_revisions as sourced', 'sourced.id', '=', 'items.question_revision_id')
                    ->whereColumn('sourced.question_id', 'questions.id')->where('items.document_import_id', $document)
            ))
            ->orderByDesc('questions.id')->paginate(QuestionManagement::PAGE_SIZE)->withQueryString();

        if ($questions->currentPage() > $questions->lastPage()) {
            $request->session()->keep(['notice', 'notice_type']);

            return redirect()->to($questions->url($questions->lastPage()));
        }

        return Inertia::render('Questions', [
            'topics' => DB::table('topics')->orderBy('position')->orderBy('name')->get(['id', 'name']),
            'sources' => DB::table('document_imports')->where('user_id', $request->user()->id)
                ->orderBy('original_name')->latest('id')->get(['id', 'original_name as name']),
            'questions' => $questions,
            'filters' => $filters,
        ]);
    }

    public function create(): Response
    {
        return $this->editor();
    }

    public function edit(QuestionWriter $writer, int $question): Response
    {
        $record = DB::table('questions')->find($question);
        abort_unless($record, 404);

        $revision = DB::table('question_revisions')->where('question_id', $question)->latest('version')->first();
        $correction = $writer->corrections($revision->id)->first();

        return $this->editor([
            ...array_intersect_key((array) $revision, array_flip(QuestionWriter::FIELDS)),
            'correct_option' => $correction->correct_option ?? $revision->correct_option,
            'answer_version' => $writer->answerVersion($revision, $correction),
            'answer_known_before' => $writer->hasAnswerHistory($question) ? 1 : 0,
            'id' => $record->id,
            'topic_id' => $record->topic_id,
            'status' => $record->status,
        ]);
    }

    public function store(Request $request, QuestionWriter $writer): RedirectResponse
    {
        $writer->save($request->all());

        return to_route('questions.index', ['topic' => $request->integer('topic_id')])->with('notice', 'Đã lưu câu hỏi.');
    }

    public function update(Request $request, QuestionWriter $writer, int $question): RedirectResponse
    {
        $writer->save($request->all(), $question);

        return back()->with('notice', 'Đã cập nhật câu hỏi.');
    }

    public function correction(Request $request, QuestionWriter $writer, int $question): Response
    {
        abort_unless(DB::table('questions')->where('id', $question)->exists(), 404);
        $filters = $request->validate(['revision' => ['nullable', 'integer']]);
        $revisions = DB::table('question_revisions')->where('question_id', $question)->latest('version');
        $revision = (clone $revisions)->when(isset($filters['revision']), fn ($query) => $query->where('id', $filters['revision']))->first();
        abort_unless($revision, 404);
        $history = $writer->corrections($revision->id)->get();
        $latest = $history->first();

        return Inertia::render('QuestionCorrection', [
            'questionId' => $question,
            'revisions' => $revisions->get(['id', 'version', 'created_at']),
            'revision' => [
                'id' => $revision->id,
                'prompt' => $revision->prompt,
                'options' => array_combine(QuestionWriter::OPTIONS, [$revision->option_a, $revision->option_b, $revision->option_c, $revision->option_d]),
                'correct_option' => $latest->correct_option ?? $revision->correct_option,
                'answer_version' => $writer->answerVersion($revision, $latest),
                'can_correct' => $writer->canCorrect($revision),
            ],
            'history' => $history,
        ]);
    }

    public function storeCorrection(Request $request, QuestionWriter $writer, int $question): RedirectResponse
    {
        $data = $request->validate([
            'revision_id' => ['required', 'integer'],
            'answer_version' => ['required', 'string', 'max:50'],
            'correct_option' => ['required', Rule::in(QuestionWriter::OPTIONS)],
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'correct_option.required' => 'Hãy chọn đáp án đúng mới.',
            'correct_option.in' => 'Đáp án đúng phải là A, B, C hoặc D.',
            'reason.required' => 'Hãy ghi lý do đính chính.',
            'reason.max' => 'Lý do đính chính không được dài quá 1.000 ký tự.',
        ]);

        $writer->correct($question, (int) $data['revision_id'], $data['answer_version'], $data['correct_option'], $data['reason']);

        return to_route('questions.correction', ['question' => $question, 'revision' => $data['revision_id']])->with('notice', 'Đã cập nhật đáp án.');
    }

    public function changeStatus(Request $request, QuestionManagement $management): RedirectResponse
    {
        $data = $request->validate([
            ...$this->selectionRules(),
            'status' => ['required', Rule::in(['draft', 'ready', 'archive', 'restore'])],
            'return_to_list' => ['sometimes', 'boolean'],
        ]);
        $management->changeStatus($data['ids'], $data['status']);

        return (($data['return_to_list'] ?? false) ? to_route('questions.index') : back())
            ->with('notice', 'Đã cập nhật trạng thái '.count($data['ids']).' câu hỏi.');
    }

    public function previewDeletion(Request $request, QuestionManagement $management): Response|RedirectResponse|JsonResponse
    {
        $data = $request->validate($this->selectionRules());
        try {
            $preview = $management->preview($data['ids'], $request->session()->getId());
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return to_route('questions.index')->withErrors($exception->errors());
        }

        return $request->expectsJson() ? response()->json($preview)->header('Cache-Control', 'no-store') : Inertia::render('QuestionDeletion', $preview);
    }

    public function destroy(Request $request, QuestionManagement $management): RedirectResponse
    {
        $data = $request->validate($this->selectionRules());
        $bulk = count($data['ids']) > 1;
        $confirmation = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'password' => $bulk ? ['bail', 'required', 'string', 'current_password'] : ['exclude'],
            'confirmation' => $bulk ? ['required', 'string', 'max:20'] : ['exclude'],
        ], [
            'password.required' => 'Hãy nhập mật khẩu hiện tại.',
            'password.current_password' => 'Mật khẩu hiện tại không đúng.',
            'confirmation.required' => 'Hãy nhập cụm từ xác nhận.',
        ]);

        try {
            $count = $management->delete($data['ids'], $request->session()->getId(), $confirmation['token'], $confirmation['confirmation'] ?? null);
        } catch (QueryException $exception) {
            if (! ($exception instanceof ForeignKeyConstraintViolationException)) {
                report($exception);
            }

            return to_route('questions.index')->withErrors(['questions' => 'Không thể hoàn tất lượt xóa. Hệ thống đã hoàn tác giao dịch.']);
        }

        return to_route('questions.index')->with('notice', "Đã xóa vĩnh viễn {$count} câu hỏi.");
    }

    private function selectionRules(): array
    {
        return [
            'ids' => ['required', 'array', 'list', 'min:1', 'max:'.QuestionManagement::PAGE_SIZE],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }

    private function editor(?array $question = null): Response
    {
        return Inertia::render('QuestionEditor', [
            'question' => $question,
            'topics' => DB::table('topics')->whereNull('archived_at')->orderBy('position')->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
