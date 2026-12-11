<?php

namespace Tests\Feature;

use App\Models\User;
use Dompdf\Dompdf;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PdfImportTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_pdf_questions_are_reviewed_with_topic_suggestions_and_a_text_answer_key(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        Storage::fake('local');
        $topic = DB::table('topics')->insertGetId(['name' => 'Giáo lý', 'aliases' => '["GLHTCG"]']);
        $english = DB::table('topics')->insertGetId(['name' => 'Tiếng Anh', 'detect_english' => true]);

        $file = $this->pdf(<<<'HTML'
            <p>Câu 1. Theo GLHTCG, chọn lựa chọn phù hợp.</p>
            <table style="width:100%">
                <tr><td>A. Lựa chọn một<br>gồm hai dòng</td><td>C.Lựa chọn ba<br>cũng dài hai dòng</td></tr>
                <tr><td>B.Lựa chọn hai</td><td>D. Lựa chọn bốn</td></tr>
            </table>
            <p>2: Synonym.</p>
            <p>A.First &emsp; B. Second &emsp; C.Third &emsp; D.Fourth</p>
            <p>Câu 3. Câu chưa có đáp án.</p>
            <p>A. Một</p><p>B. Hai</p><p>C. Ba</p><p>D. Sách của C.S. Lewis</p>
            <div style="page-break-before: always">
                <p>Bảng đáp án</p>
                <table><tr><td>1. C</td><td>2B</td><td>3. Chưa có đáp án</td></tr></table>
            </div>
            HTML);
        $response = $this->post('/imports', ['document' => $file])->assertSessionHasNoErrors();
        $record = DB::table('document_imports')->first();
        $url = '/imports/'.$record->id;

        $response->assertRedirect($url);
        $this->assertSame('pdf', $record->format);
        Storage::disk('local')->assertExists($record->storage_path);
        $this->assertDatabaseCount('questions', 0);
        $this->get($url)->assertInertia(fn (Assert $page) => $page->component('ImportReview')
            ->has('items.data', 3)
            ->where('items.data.0.topic_id', $topic)->where('items.data.0.topic_match', 'GLHTCG')
            ->where('items.data.0.candidate.prompt', 'Theo GLHTCG, chọn lựa chọn phù hợp.')
            ->where('items.data.0.candidate.option_a', 'Lựa chọn một gồm hai dòng')
            ->where('items.data.0.candidate.option_b', 'Lựa chọn hai')
            ->where('items.data.0.candidate.option_c', 'Lựa chọn ba cũng dài hai dòng')
            ->where('items.data.0.candidate.correct_option', 'C')
            ->where('items.data.1.topic_id', $english)->where('items.data.1.topic_match', 'nội dung tiếng Anh')
            ->where('items.data.1.candidate.option_d', 'Fourth')
            ->where('items.data.1.candidate.correct_option', 'B')
            ->where('items.data.2.candidate.correct_option', null)
            ->where('items.data.2.candidate.option_d', 'Sách của C.S. Lewis')
            ->where('items.data.2.issues', ['Chưa nhận diện được đáp án.']));

        $this->get($url.'/download')->assertDownload('de-on-tap.pdf');
        $this->get($url.'/reread')->assertInertia(fn (Assert $page) => $page->component('ImportReread')->has('changes.data', 0));
        $item = DB::table('document_import_items')->where('position', 1)->first();
        $this->patch($url.'/items/'.$item->id, [
            ...json_decode($item->candidate, true, flags: JSON_THROW_ON_ERROR),
            'topic_id' => $topic,
            'action' => 'ready',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('question_revisions', ['prompt' => 'Theo GLHTCG, chọn lựa chọn phù hợp.', 'correct_option' => 'C']);

        $unanswered = DB::table('document_import_items')->where('position', 3)->first();
        $payload = [...json_decode($unanswered->candidate, true, flags: JSON_THROW_ON_ERROR), 'topic_id' => $topic, 'action' => 'unanswered'];
        $this->patch($url.'/items/'.$unanswered->id, [...$payload, 'option_a' => ''])->assertSessionHasErrors('option_a');
        $this->patch($url.'/items/'.$unanswered->id, $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('questions', ['topic_id' => $topic, 'status' => 'unanswered']);
        $this->assertDatabaseHas('question_revisions', ['prompt' => 'Câu chưa có đáp án.', 'correct_option' => null]);
    }

    public function test_pdf_strips_repeated_margin_text_and_keeps_choices_across_the_page_break(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        Storage::fake('local');
        $file = $this->pdf(<<<'HTML'
            <p>TRẮC NGHIỆM KINH THÁNH &amp; GIÁO LÝ</p>
            <p>Câu 85. Thánh Tông đồ nào viết nhiều Thư Tông Đồ nhất?</p>
            <p>A. Thánh Phao-lô.</p>
            <p style="text-align:right">CHÚT GÌ CHO NHAU 17</p>
            <div style="page-break-before:always">
                <p>TRẮC NGHIỆM KINH THÁNH &amp; GIÁO LÝ</p>
                <p>B. Thánh Gia-cô-bê.</p><p>C. Thánh Phê-rô.</p><p>D. Thánh Giu-đa.</p>
                <p style="text-align:right">CHÚT GÌ CHO NHAU 18</p>
            </div>
            HTML);
        $this->post('/imports', ['document' => $file])->assertSessionHasNoErrors();
        $id = DB::table('document_imports')->value('id');

        $this->get('/imports/'.$id)->assertInertia(fn (Assert $page) => $page->has('items.data', 1)
            ->where('items.data.0.source_number', '85')
            ->where('items.data.0.candidate.option_a', 'Thánh Phao-lô.')
            ->where('items.data.0.candidate.option_b', 'Thánh Gia-cô-bê.')
            ->where('items.data.0.candidate.option_d', 'Thánh Giu-đa.'));
    }

    public function test_pdf_margin_override_is_previewed_and_saved_per_document(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        Storage::fake('local');
        $file = $this->pdf(<<<'HTML'
            <p>Câu 1. Chọn một đáp án.</p>
            <p>A. Một</p><p>B. Hai</p><p>C. Ba</p><p>D. Bốn</p>
            <p style="text-align:right">DÒNG CHÂN TRANG RIÊNG 17</p>
            HTML);
        $this->post('/imports', ['document' => $file])->assertSessionHasNoErrors();
        $id = DB::table('document_imports')->value('id');
        $url = '/imports/'.$id.'/reread';
        $settings = ['pdf_ignore_lines' => 'DÒNG CHÂN TRANG RIÊNG'];
        $preview = $this->get($url.'?'.http_build_query($settings));
        $preview->assertInertia(fn (Assert $page) => $page->component('ImportReread')->where('settingsChanged', true)
            ->where('changes.data.0.before.candidate.option_d', 'Bốn DÒNG CHÂN TRANG RIÊNG 17')
            ->where('changes.data.0.after.candidate.option_d', 'Bốn'));
        $token = $preview->inertiaProps('token');
        $this->patch($url, [...$settings, 'token' => $token])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('document_imports', ['id' => $id, ...$settings]);
        $this->get($url)->assertInertia(fn (Assert $page) => $page->has('changes.data', 0));
    }

    public function test_pdf_without_a_text_layer_does_not_create_an_import_batch(): void
    {
        $this->actingAs(User::factory()->create());
        Storage::fake('local');
        $file = $this->pdf('<div style="width:80px;height:40px;background:#ededed"></div>');

        $this->post('/imports', ['document' => $file])->assertSessionHasErrors([
            'document' => 'PDF chưa có lớp văn bản có thể đọc. Nếu đây là bản scan, cần nhận dạng chữ (OCR) trước khi nhập.',
        ]);
        $this->assertDatabaseCount('document_imports', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    private function pdf(string $content): UploadedFile
    {
        $pdf = new Dompdf;
        $pdf->loadHtml('<html><meta charset="utf-8"><body style="font-family: DejaVu Sans">'.$content.'</body></html>', 'UTF-8');
        $pdf->render();

        return UploadedFile::fake()->createWithContent('de-on-tap.pdf', $pdf->output());
    }
}
