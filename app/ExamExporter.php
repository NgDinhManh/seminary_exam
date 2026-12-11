<?php

namespace App;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ExamExporter
{
    public const FORMATS = ['docx', 'pdf'];

    public const LAYOUTS = ['questions_only', 'answer_key_at_end', 'separate_answer_key'];

    public function __construct(private readonly ExamExportRenderer $renderer) {}

    public function create(int $user, Closure $resolveExam, string $format, string $layout): int
    {
        $disk = Storage::disk('local');
        $directory = 'exam-exports/'.Str::uuid();
        $writing = false;

        try {
            return DB::transaction(function () use ($user, $resolveExam, $format, $layout, $disk, $directory, &$writing): int {
                $exam = $resolveExam();
                $query = DB::table('exams')->where('id', $exam)->where('user_id', $user);
                $query->update(['counted_at' => DB::raw('counted_at')]);
                $record = $query->first();
                abort_unless($record, 404);

                $document = $this->document($record);
                $basename = Str::limit(Str::slug($record->title), 120, '') ?: 'de-on-tap';
                $parts = $layout === 'separate_answer_key' ? ['exam', 'answer_key'] : ['exam'];
                $files = [];

                try {
                    $writing = true;
                    if (! $disk->makeDirectory($directory)) {
                        throw new RuntimeException('Could not prepare the exam export directory.');
                    }
                    foreach ($parts as $part) {
                        $name = $basename.($part === 'answer_key' ? '-dap-an' : '').'.'.$format;
                        $path = $directory.'/'.$part.'.'.$format;
                        $this->renderer->write(
                            $disk->path($path), $format, $document,
                            $part === 'exam', $part === 'answer_key' || $layout === 'answer_key_at_end',
                        );
                        if (! $disk->exists($path) || $disk->size($path) === 0) {
                            throw new RuntimeException('The generated exam file was missing or empty.');
                        }
                        $files[$part] = ['name' => $name, 'path' => $path];
                    }
                } catch (ValidationException $exception) {
                    throw $exception;
                } catch (Throwable $exception) {
                    report($exception);

                    throw ValidationException::withMessages(['export' => 'Chưa tạo được file đề. Hãy thử xuất lại.']);
                }

                $exportedAt = now();
                DB::table('exam_exports')->insert([
                    'exam_id' => $exam,
                    'format' => $format,
                    'layout' => $layout,
                    'files' => json_encode($files, JSON_THROW_ON_ERROR),
                    'answer_key' => $layout === 'questions_only' ? null : json_encode($document['answerKey'], JSON_THROW_ON_ERROR),
                    'created_at' => $exportedAt,
                ]);
                if (! $record->is_mistake_review && $record->counted_at === null) {
                    $query->whereNull('counted_at')->update(['counted_at' => $exportedAt]);
                }

                return $exam;
            });
        } catch (Throwable $exception) {
            if ($writing) {
                $disk->deleteDirectory($directory);
            }

            throw $exception;
        }
    }

    private function document(object $exam): array
    {
        $latestCorrection = DB::table('answer_corrections')->select('question_revision_id')
            ->selectRaw('MAX(id) AS correction_id')->groupBy('question_revision_id');
        $rows = DB::table('exam_questions as questions')
            ->join('question_revisions as revisions', 'revisions.id', '=', 'questions.question_revision_id')
            ->leftJoinSub($latestCorrection, 'latest', 'latest.question_revision_id', '=', 'revisions.id')
            ->leftJoin('answer_corrections as correction', 'correction.id', '=', 'latest.correction_id')
            ->where('questions.exam_id', $exam->id)->orderBy('questions.position')
            ->select('questions.position', 'questions.option_order', 'revisions.prompt', 'revisions.option_a', 'revisions.option_b',
                'revisions.option_c', 'revisions.option_d', 'correction.created_at as corrected_at')
            ->selectRaw('COALESCE(correction.correct_option, questions.correct_option_at_creation) AS correct_option')->get();
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['export' => 'Đề chưa có câu hỏi để xuất.']);
        }

        $questions = [];
        $answerKey = [];
        foreach ($rows as $row) {
            $order = json_decode($row->option_order, true, flags: JSON_THROW_ON_ERROR);
            $options = [];
            $answerKey[$row->position] = null;
            foreach ($order as $index => $canonical) {
                $letter = QuestionWriter::OPTIONS[$index];
                $options[$letter] = $row->{'option_'.strtolower($canonical)};
                if ($canonical === $row->correct_option) {
                    $answerKey[$row->position] = $letter;
                }
            }
            $questions[] = ['position' => $row->position, 'prompt' => $row->prompt, 'options' => $options];
        }

        $correctedAt = $rows->max('corrected_at');

        return [
            'title' => $exam->title,
            'correctionDate' => $correctedAt === null ? null : CarbonImmutable::parse($correctedAt, 'UTC')->setTimezone('Asia/Bangkok')->format('d/m/Y'),
            'minutes' => $exam->time_limit_seconds === null ? null : (int) ceil($exam->time_limit_seconds / 60),
            'questions' => $questions,
            'answerKey' => $answerKey,
        ];
    }
}
