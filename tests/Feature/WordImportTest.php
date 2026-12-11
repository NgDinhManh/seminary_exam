<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use Tests\TestCase;

class WordImportTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_word_import_suggests_answers_and_requires_review_before_creating_questions(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        Storage::fake('local');
        $topic = DB::table('topics')->insertGetId(['name' => 'Giáo lý']);

        $word = new PhpWord;
        $section = $word->addSection();
        $section->addText('Câu 1. Chọn phương án theo màu & chữ.');
        $section->addText('A. Một');
        $row = $section->addTextRun();
        $row->addText('B. ', ['bold' => true]);
        $row->addText('Hai', ['color' => 'FF0000']);
        $section->addText('C. Ba');
        $section->addText('D. Cả A, B và C đều đúng.');
        $section->addText('2: Chọn phương án theo bảng.');
        $table = $section->addTable();
        $table->addRow()->addCell()->addText('A. Thứ nhất');
        $table->addCell()->addText('C.Thứ ba');
        $table->addRow()->addCell()->addText('B.Thứ hai');
        $table->addCell()->addText('D.Thứ tư', ['color' => 'FF0000']);
        $section->addText('Câu 3. Kiểm tra đáp án E.');
        foreach (['A. Một', 'B. Hai', 'C. Ba', 'D. Bốn', 'E. Năm'] as $choice) {
            $section->addText($choice);
        }
        $section->addText('Đáp án:');
        $key = $section->addTable();
        $key->addRow()->addCell()->addText('2D');
        $key->addCell()->addText('3E');

        $path = tempnam(sys_get_temp_dir(), 'seminary-docx-');
        $escape = Settings::isOutputEscapingEnabled();
        Settings::setOutputEscapingEnabled(true);
        try {
            $word->save($path, 'Word2007');
            $response = $this->post('/imports', [
                'document' => new UploadedFile($path, 'de-giao-ly.docx', null, null, true),
                'topic_id' => $topic,
            ]);
        } finally {
            Settings::setOutputEscapingEnabled($escape);
            unlink($path);
        }

        $response->assertSessionHasNoErrors();
        $document = DB::table('document_imports')->first();
        $response->assertRedirect('/imports/'.$document->id);
        Storage::disk('local')->assertExists($document->storage_path);
        $this->assertDatabaseCount('questions', 0);
        $this->get('/imports/'.$document->id)->assertInertia(fn (Assert $page) => $page
            ->component('ImportReview')
            ->where('items.data.0.candidate.correct_option', 'B')
            ->where('items.data.0.issues', ['Lựa chọn D tham chiếu lựa chọn khác. Hãy viết lựa chọn có nghĩa độc lập.'])
            ->where('items.data.0.candidate.prompt', 'Chọn phương án theo màu & chữ.')
            ->where('items.data.1.source_number', '2')
            ->where('items.data.1.candidate.prompt', 'Chọn phương án theo bảng.')
            ->where('items.data.1.issues', [])
            ->where('items.data.1.candidate.correct_option', 'D')
            ->where('items.data.1.candidate.option_b', 'Thứ hai')
            ->where('items.data.1.candidate.option_c', 'Thứ ba')
            ->where('items.data.2.candidate.correct_option', null)
            ->where('items.data.2.issues.1', 'Bảng đáp án có giá trị ngoài A–D: E.'));

        $item = DB::table('document_import_items')->where('position', 1)->first();
        $payload = [
            ...json_decode($item->candidate, true, flags: JSON_THROW_ON_ERROR),
            'topic_id' => $topic,
            'action' => 'ready',
        ];
        $url = '/imports/'.$document->id.'/items/'.$item->id;
        $this->patch($url, $payload)->assertSessionHasErrors(['option_d' => 'Hãy viết lựa chọn có nghĩa độc lập.']);
        $payload['option_d'] = 'Bốn';
        $this->patch($url, $payload)->assertSessionHasNoErrors();
        $this->patch($url, $payload)->assertSessionHasErrors('action');

        $this->assertDatabaseCount('questions', 1);
        $this->assertDatabaseHas('document_import_items', ['id' => $item->id, 'status' => 'accepted']);
    }

    public function test_document_review_is_unavailable_to_other_accounts(): void
    {
        $owner = User::factory()->create();
        $document = DB::table('document_imports')->insertGetId([
            'user_id' => $owner->id,
            'original_name' => 'de.docx',
            'storage_path' => 'word-imports/de.docx',
            'format' => 'docx',
        ]);

        $this->actingAs(User::factory()->create())
            ->get('/imports/'.$document)
            ->assertNotFound();
    }
}
