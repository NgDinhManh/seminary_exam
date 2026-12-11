<?php

namespace Tests\Feature;

use App\ExamExportRenderer;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class ExamExportTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_generating_a_printed_pdf_counts_once_and_allows_playing_the_same_exam_online(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        Storage::fake('local');
        $topic = $this->topic();
        $this->question($topic, 'Các bí tích có ý nghĩa gì?');
        $this->question($topic, 'Câu thứ hai');

        $this->post('/exams', [
            ...$this->settings($topic), 'delivery' => 'print', 'format' => 'pdf', 'layout' => 'answer_key_at_end',
        ])->assertSessionHasNoErrors();
        $exam = DB::table('exams')->first();
        $export = DB::table('exam_exports')->first();
        $files = json_decode($export->files, true, flags: JSON_THROW_ON_ERROR);
        $pdf = Storage::disk('local')->get($files['exam']['path']);

        $this->assertNotNull($exam->counted_at);
        $this->assertDatabaseCount('exam_attempts', 0);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('TimesNewRoman', $pdf);
        $this->assertGreaterThanOrEqual(2, preg_match_all('/\/Type\s*\/Page\b/', $pdf));
        $this->get('/exams/'.$exam->id)->assertInertia(fn (Assert $page) => $page
            ->where('exports.data.0.format', 'pdf')->where('exports.data.0.files.0.part', 'exam')
            ->missing('exports.data.0.files.0.path')->has('attempts.data', 0));

        $printedQuestion = DB::table('exam_questions')->value('question_id');
        $this->post('/exams', $this->settings($topic))->assertSessionHasNoErrors();
        $this->assertNotSame($printedQuestion, DB::table('exam_questions')->latest('id')->value('question_id'));
        $this->travel(1)->hours();
        $this->post('/exams/'.$exam->id.'/retry')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('exam_attempts', ['exam_id' => $exam->id]);
        $this->assertDatabaseHas('exams', ['id' => $exam->id, 'counted_at' => $exam->counted_at]);
    }

    public function test_word_files_use_the_saved_answer_order_and_previous_download_is_unchanged(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        Storage::fake('local');
        $topic = $this->topic();
        $question = $this->question($topic, 'Giáo lý & Kinh Thánh');
        $this->post('/exams', $this->settings($topic))->assertSessionHasNoErrors();
        $exam = DB::table('exams')->first();
        DB::table('exam_questions')->where('exam_id', $exam->id)->update(['option_order' => '["D","B","A","C"]']);
        DB::table('question_revisions')->insert([
            'question_id' => $question, 'version' => 2, 'prompt' => 'Câu đã sửa',
            'option_a' => 'Một', 'option_b' => 'Hai', 'option_c' => 'Ba', 'option_d' => 'Bốn', 'correct_option' => 'B',
        ]);

        $url = '/exams/'.$exam->id.'/exports';
        $this->post($url, ['format' => 'docx', 'layout' => 'separate_answer_key'])->assertSessionHasNoErrors();
        $old = DB::table('exam_exports')->first();
        $files = json_decode($old->files, true, flags: JSON_THROW_ON_ERROR);
        $oldExamXml = $this->wordXml($files['exam']['path']);
        $oldAnswerXml = $this->wordXml($files['answer_key']['path']);

        $this->assertStringContainsString('Giáo lý &amp; Kinh Thánh', $oldExamXml);
        $this->assertStringContainsString('A. Bốn', $oldExamXml);
        $this->assertStringNotContainsString('Bảng đáp án', $oldExamXml);
        $this->assertStringContainsString('1. C', $oldAnswerXml);
        $this->assertStringNotContainsString('Giáo lý &amp; Kinh Thánh', $oldAnswerXml);
        $this->assertSame(['1' => 'C'], json_decode($old->answer_key, true, flags: JSON_THROW_ON_ERROR));

        $revision = DB::table('exam_questions')->where('exam_id', $exam->id)->value('question_revision_id');
        $this->freezeTime();
        $this->post('/questions/'.$question.'/correction', [
            'revision_id' => $revision, 'answer_version' => $revision.':0',
            'correct_option' => 'B', 'reason' => 'Đối chiếu tài liệu gốc',
        ])->assertSessionHasNoErrors();
        $this->post($url, ['format' => 'docx', 'layout' => 'separate_answer_key'])->assertSessionHasNoErrors();
        $updated = DB::table('exam_exports')->latest('id')->first();
        $newFiles = json_decode($updated->files, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($oldExamXml, $this->wordXml($newFiles['exam']['path']));
        $newAnswerXml = $this->wordXml($newFiles['answer_key']['path']);
        $this->assertStringContainsString('1. B', $newAnswerXml);
        $this->assertStringContainsString('Đính chính gần nhất: '.now('Asia/Bangkok')->format('d/m/Y'), $newAnswerXml);
        $this->assertSame($oldAnswerXml, $this->wordXml($files['answer_key']['path']));

        $this->travel(1)->hours();
        $this->post($url, ['format' => 'docx', 'layout' => 'questions_only'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('exam_exports', ['exam_id' => $exam->id, 'layout' => 'questions_only', 'answer_key' => null]);
        $this->assertDatabaseHas('exams', ['id' => $exam->id, 'counted_at' => $exam->counted_at]);

        $download = $url.'/'.$old->id.'/answer_key';
        $saved = Storage::disk('local')->get($files['answer_key']['path']);
        $response = $this->get($download)->assertDownload('de-giao-ly-dap-an.docx');
        $this->assertSame(hash('sha256', $saved), hash('sha256', $response->streamedContent()));
        $this->actingAs(User::factory()->create())->get($download)->assertNotFound();
        $this->post($url, ['format' => 'pdf', 'layout' => 'questions_only'])->assertNotFound();
    }

    public function test_print_exam_waits_for_answers_from_the_saved_revisions_before_it_can_be_taken_online(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        Storage::fake('local');
        $topic = $this->topic();
        $this->question($topic, 'Câu sẵn sàng');
        $question = $this->question($topic, 'Câu chưa có đáp án');
        $revision = DB::table('question_revisions')->where('question_id', $question)->value('id');
        DB::table('questions')->where('id', $question)->update(['status' => 'unanswered']);
        DB::table('question_revisions')->where('id', $revision)->update(['correct_option' => null]);
        $settings = [...$this->settings($topic), 'total' => 2];
        $print = [...$settings, 'delivery' => 'print', 'format' => 'docx', 'layout' => 'answer_key_at_end'];

        $this->post('/exams', [...$settings, 'allow_unanswered' => true])->assertSessionHasErrors('availability');
        $this->post('/exams', $print)->assertSessionHasErrors('availability');
        $this->assertDatabaseCount('exams', 0);

        $this->post('/exams', [...$print, 'allow_unanswered' => true])->assertSessionHasNoErrors();
        $exam = DB::table('exams')->first();
        $url = '/exams/'.$exam->id;
        $snapshot = DB::table('exam_questions')->where('question_id', $question)->first();
        $old = DB::table('exam_exports')->first();
        $oldFiles = json_decode($old->files, true, flags: JSON_THROW_ON_ERROR);
        $this->assertNull($snapshot->correct_option_at_creation);
        $this->assertNull(json_decode($old->answer_key, true, flags: JSON_THROW_ON_ERROR)[$snapshot->position]);
        $this->assertStringContainsString($snapshot->position.'. Chưa có đáp án', $this->wordXml($oldFiles['exam']['path']));
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('exam.unanswered_count', 1));
        $this->post($url.'/retry')->assertSessionHasErrors('exam');
        $this->assertDatabaseCount('exam_attempts', 0);

        $this->get('/questions?status=unanswered')->assertInertia(fn (Assert $page) => $page
            ->has('questions.data', 1)->where('questions.data.0.id', $question));
        $questionUrl = '/questions/'.$question;
        $this->post($questionUrl.'/correction', [
            'revision_id' => $revision, 'answer_version' => $revision.':0',
            'correct_option' => 'B', 'reason' => 'Đối chiếu tài liệu gốc',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('questions', ['id' => $question, 'status' => 'ready']);
        $this->assertDatabaseHas('answer_corrections', ['question_revision_id' => $revision, 'previous_correct_option' => null, 'correct_option' => 'B']);
        $this->assertDatabaseHas('exam_questions', ['id' => $snapshot->id, 'correct_option_at_creation' => null]);
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('exam.unanswered_count', 0));
        $this->post($url.'/retry')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('exam_attempts', ['exam_id' => $exam->id]);

        $this->post($url.'/exports', ['format' => 'docx', 'layout' => 'answer_key_at_end'])->assertSessionHasNoErrors();
        $updated = DB::table('exam_exports')->latest('id')->first();
        $this->assertSame('B', json_decode($updated->answer_key, true, flags: JSON_THROW_ON_ERROR)[$snapshot->position]);
        $this->assertStringContainsString($snapshot->position.'. Chưa có đáp án', $this->wordXml($oldFiles['exam']['path']));
    }

    public function test_a_failed_second_file_rolls_back_the_new_exam_and_removes_partial_files(): void
    {
        $this->actingAs(User::factory()->create());
        Storage::fake('local');
        $topic = $this->topic();
        $this->question($topic, 'Câu thử');
        $this->mock(ExamExportRenderer::class, function (MockInterface $mock): void {
            $mock->shouldReceive('write')->once()->ordered()->andReturnUsing(
                fn (string $path) => file_put_contents($path, 'partial file'),
            );
            $mock->shouldReceive('write')->once()->ordered()->andThrow(new RuntimeException('Disk failure'));
        });

        $this->post('/exams', [
            ...$this->settings($topic), 'delivery' => 'print', 'format' => 'docx', 'layout' => 'separate_answer_key',
        ])->assertSessionHasErrors('export');

        $this->assertDatabaseCount('exams', 0);
        $this->assertDatabaseCount('exam_exports', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('exam-exports'));
    }

    public function test_word_print_settings_and_adaptive_columns_match_the_print_format(): void
    {
        Storage::fake('local');
        $file = Storage::disk('local')->path('print-layout.docx');
        $sample = [
            1 => ['A' => 'Lạc giáo', 'B' => 'Vô đạo', 'C' => 'Bội giáo', 'D' => 'Mê tín'],
            2 => [
                'A' => 'Đức tin và cầu nguyện',
                'B' => 'Kinh nguyện và bài hát',
                'C' => 'Chúa Cha và Chúa Con',
                'D' => 'Lời Phụng vụ và hành động phụng vụ',
            ],
            3 => [
                'A' => 'Giữ ngày Chúa nhật và tham dự Thánh lễ',
                'B' => 'Vì việc sùng kính ảnh tượng đặt nền tảng trên mầu nhiệm Nhập Thể của Ngôi Lời Thiên Chúa',
                'C' => 'Thờ phượng Thiên Chúa',
                'D' => 'Tạ ơn Thiên Chúa',
            ],
        ];

        (new ExamExportRenderer)->write($file, 'docx', [
            'title' => 'Đề Giáo lý', 'minutes' => 42,
            'questions' => array_map(
                fn (int $position): array => ['position' => $position, 'prompt' => 'Chọn một đáp án.', 'options' => $sample[$position]],
                array_keys($sample),
            ),
            'answerKey' => [],
        ], true, false);

        $xml = new DOMDocument;
        $xml->loadXML($this->wordXml('print-layout.docx'));
        $word = new DOMXPath($xml);
        $word->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $margins = '//w:sectPr/w:pgMar';
        $this->assertSame('850', $word->evaluate("string($margins/@w:top)"));
        foreach (['right', 'bottom', 'left'] as $side) {
            $this->assertSame('567', $word->evaluate("string($margins/@w:$side)"));
        }
        $this->assertEqualsWithDelta(11906, (int) $word->evaluate('string(//w:sectPr/w:pgSz/@w:w)'), 1);
        $this->assertEqualsWithDelta(16838, (int) $word->evaluate('string(//w:sectPr/w:pgSz/@w:h)'), 1);
        $this->assertSame('Times New Roman', $word->evaluate('string((//w:rFonts)[1]/@w:ascii)'));
        $this->assertSame('24', $word->evaluate('string((//w:sz)[1]/@w:val)'));
        $this->assertSame('0', $word->evaluate('string((//w:spacing)[1]/@w:before)'));
        $this->assertSame('40', $word->evaluate('string((//w:spacing)[1]/@w:after)'));
        $this->assertSame('288', $word->evaluate('string((//w:spacing)[1]/@w:line)'));
        $this->assertSame('auto', $word->evaluate('string((//w:spacing)[1]/@w:lineRule)'));
        $this->assertGreaterThan(0, $word->query('//w:widowControl[@w:val="0"]')->length);
        $this->assertSame(0, $word->query('//w:keepNext | //w:keepLines | //w:pageBreakBefore | //w:ind')->length);

        $this->assertStringContainsString('3 câu · Thời gian: 42 phút', $xml->textContent);
        $rows = $word->query('//w:body/w:p[w:pPr/w:tabs]');
        $labels = array_map(fn (DOMElement $row): array => array_map(
            fn (DOMElement $text): string => substr($text->textContent, 0, 1),
            iterator_to_array($word->query('w:r/w:t', $row)),
        ), iterator_to_array($rows));
        $this->assertSame([['A', 'B', 'C', 'D'], ['A', 'C'], ['B', 'D']], $labels);
        $this->assertSame(5, $word->query('//w:r/w:tab')->length);
        $this->assertSame(0, $word->query('//w:tbl')->length);
        $this->assertSame('A. Giữ ngày Chúa nhật và tham dự Thánh lễ', $word->evaluate('string(//w:body/w:p[.//w:t[starts-with(., "A. Giữ ngày")]])'));
    }

    public function test_pdf_print_view_renders_the_exam_subtitle_as_text(): void
    {
        $printed = view('exams.print', [
            'title' => 'Đề thi',
            'subtitle' => '100 câu · Thời gian: 60 phút',
            'questions' => [],
            'answerKey' => [],
            'showQuestions' => true,
            'showAnswers' => false,
        ])->render();

        $this->assertStringContainsString('<p class="subtitle">100 câu · Thời gian: 60 phút</p>', $printed);
        $this->assertStringNotContainsString('@if', $printed);
        $this->assertStringNotContainsString('@endif', $printed);
    }

    private function topic(): int
    {
        return DB::table('topics')->insertGetId(['name' => 'Giáo lý']);
    }

    private function question(int $topic, string $prompt): int
    {
        $id = DB::table('questions')->insertGetId(['topic_id' => $topic, 'status' => 'ready']);
        DB::table('question_revisions')->insert([
            'question_id' => $id, 'version' => 1, 'prompt' => $prompt,
            'option_a' => 'Một', 'option_b' => 'Hai', 'option_c' => 'Ba', 'option_d' => 'Bốn', 'correct_option' => 'A',
        ]);

        return $id;
    }

    private function settings(int $topic): array
    {
        return [
            'title' => 'Đề Giáo lý', 'type' => 'custom', 'mode' => 'total', 'total' => 1,
            'topics' => [['topic_id' => $topic]], 'scope' => 'all', 'order' => 'grouped', 'shuffle_options' => false,
        ];
    }

    private function wordXml(string $path): string
    {
        $archive = new ZipArchive;
        $this->assertTrue($archive->open(Storage::disk('local')->path($path), ZipArchive::RDONLY));
        try {
            $content = $archive->getFromName('word/document.xml');
            $this->assertIsString($content);

            return $content;
        } finally {
            $archive->close();
        }
    }
}
