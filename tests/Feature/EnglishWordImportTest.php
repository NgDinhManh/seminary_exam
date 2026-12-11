<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;

class EnglishWordImportTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_word_import_assigns_english_from_section_or_content_and_flags_conflicting_topics(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        Storage::fake('local');
        $english = DB::table('topics')->insertGetId(['name' => 'Ngoại ngữ']);
        $catechism = DB::table('topics')->insertGetId(['name' => 'Giáo lý', 'aliases' => '["SGLHTCG"]']);
        $fallback = DB::table('topics')->insertGetId(['name' => 'Phổ thông']);
        $this->patch('/topics/'.$english, [
            'name' => 'Tiếng Anh', 'position' => 0, 'detect_english' => true,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('topics', ['id' => $english, 'detect_english' => true]);

        $word = new PhpWord;
        $word->addTitleStyle(1, ['bold' => true]);
        $section = $word->addSection();
        $this->question($section, 1, 'Choose the correct verb to complete the sentence');
        $this->question($section, 2, 'Từ “book” có nghĩa gì');
        $section->addTitle('ENGLISH SECTION', 1);
        $this->question($section, 3, 'Vocabulary');
        $this->question($section, 4, 'Theo SGLHTCG, hãy chọn đáp án');
        $section->addText('Đáp án: 1B 2B 3B 4B');
        $section->addTitle('PHẦN II: GIÁO LÝ', 1);
        $this->question($section, 5, 'Chọn đáp án theo nội dung đã học');
        $section->addText('PHẦN KIẾN THỨC CHUNG');
        $this->question($section, 6, 'Chọn một đáp án');

        $url = $this->upload($word, $fallback);

        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->component('ImportReview')
            ->where('items.data.0.topic_id', $english)
            ->where('items.data.0.topic_match', 'nội dung tiếng Anh')
            ->where('items.data.1.topic_id', $fallback)
            ->where('items.data.1.candidate.option_d', 'Next')
            ->where('items.data.2.topic_id', $english)
            ->where('items.data.2.topic_match', 'tiêu đề phần english')
            ->where('items.data.3.topic_id', null)
            ->where('items.data.3.issues.0', 'Khớp nhiều chủ đề: SGLHTCG, tiêu đề phần english. Hãy chọn chủ đề.')
            ->where('items.data.4.topic_id', $catechism)
            ->where('items.data.5.topic_id', $fallback));
    }

    public function test_english_detection_includes_short_questions_and_checks_every_option(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        Storage::fake('local');
        $english = DB::table('topics')->insertGetId(['name' => 'Tiếng Anh']);
        $fallback = DB::table('topics')->insertGetId(['name' => 'Khác']);

        $word = new PhpWord;
        $section = $word->addSection();
        $this->question($section, 1, 'Which word has the same meaning as the word in bold');
        $section->addText('PHẦN I: KHÁC');
        $this->question($section, 2, 'Synonym');
        $this->question($section, 3, 'Choose the correct translation', 'Quyển sách');
        $this->question($section, 4, 'Choose the correct greeting', 'Xin chao');
        $this->question($section, 5, 'Chon dap an dung');

        $first = $this->upload($word, $fallback);
        $this->get($first)->assertInertia(fn (Assert $page) => $page->where('items.data.0.topic_id', $fallback));

        $this->patch('/topics/'.$english, ['name' => 'Tiếng Anh', 'position' => 0, 'detect_english' => true])->assertSessionHasNoErrors();
        $second = $this->upload($word, $fallback);

        $this->get($second)->assertInertia(fn (Assert $page) => $page
            ->where('items.data.0.topic_id', $english)
            ->where('items.data.1.topic_id', $english)
            ->where('items.data.1.topic_match', 'nội dung tiếng Anh')
            ->where('items.data.2.topic_id', $fallback)
            ->where('items.data.3.topic_id', $fallback)
            ->where('items.data.4.topic_id', $fallback));
    }

    private function question(Section $section, int $number, string $prompt, string $lastOption = 'Next'): void
    {
        $section->addText("Câu {$number}. {$prompt}?");
        foreach (['A. Some', 'B. Other', 'C. More', 'D. '.$lastOption] as $option) {
            $section->addText($option);
        }
    }

    private function upload(PhpWord $word, int $topic): string
    {
        $path = tempnam(sys_get_temp_dir(), 'seminary-english-');
        try {
            $word->save($path);
            $this->post('/imports', [
                'document' => new UploadedFile($path, 'english.docx', null, null, true),
                'topic_id' => $topic,
            ])->assertSessionHasNoErrors();
        } finally {
            unlink($path);
        }

        return '/imports/'.DB::table('document_imports')->max('id');
    }
}
