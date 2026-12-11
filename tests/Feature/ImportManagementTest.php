<?php

namespace Tests\Feature;

use App\Models\User;
use App\QuestionWriter;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;
use ZipArchive;

class ImportManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_automatic_word_choices_keep_letters_in_two_columns_and_identify_topics(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        Storage::fake('local');
        $fallback = DB::table('topics')->insertGetId(['name' => 'Khác']);
        $this->post('/topics', ['name' => 'Giáo lý', 'position' => 0, 'aliases' => "GLHTCG\nSGLHTCG, Theo Sách GLHTCG"]);
        $catechism = DB::table('topics')->where('name', 'Giáo lý')->value('id');
        $this->post('/topics', ['name' => 'Kinh Thánh', 'position' => 0, 'aliases' => 'KT']);

        $document = $this->upload();
        $this->get('/imports/'.$document)->assertInertia(fn (Assert $page) => $page
            ->where('hasPending', true)
            ->where('items.data.0.candidate.prompt', 'Theo sglhtcg, chọn đáp án.')
            ->where('items.data.0.candidate.option_a', 'Một')
            ->where('items.data.0.candidate.option_b', 'Hai qua dòng mới')
            ->where('items.data.0.candidate.option_c', 'Ba')
            ->where('items.data.0.candidate.option_d', 'Bốn')
            ->where('items.data.0.candidate.correct_option', 'C')
            ->where('items.data.0.topic_id', $catechism)
            ->where('items.data.0.topic_match', 'SGLHTCG')
            ->where('items.data.1.topic_id', null)
            ->where('items.data.1.issues.1', 'Khớp nhiều chủ đề: SGLHTCG, KT. Hãy chọn chủ đề.')
            ->where('items.data.2.topic_id', $fallback));
    }

    public function test_reread_previews_and_updates_only_pending_rows_and_rejects_stale_confirmation(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        Storage::fake('local');
        DB::table('topics')->insert(['name' => 'Khác']);
        $document = $this->upload();
        $url = '/imports/'.$document.'/reread';

        $pending = DB::table('document_import_items')->where('document_import_id', $document)->where('position', 1);
        $pending->update(['candidate' => '{"prompt":"Nội dung gộp cũ"}']);
        DB::table('document_import_items')->where('document_import_id', $document)->where('position', 2)
            ->update(['status' => 'accepted', 'candidate' => '{"prompt":"Câu đã lưu"}']);
        DB::table('document_import_items')->where('document_import_id', $document)->where('position', 3)->update(['status' => 'skipped']);

        $preview = $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->component('ImportReread')->where('changes.total', 1)
            ->where('changes.data.0.before.candidate.prompt', 'Nội dung gộp cũ')
            ->where('changes.data.0.after.candidate.option_c', 'Ba'));
        $token = $preview->viewData('page')['props']['token'];
        $oldId = $pending->value('id');

        $this->patch($url, ['token' => $token])->assertRedirect('/imports/'.$document);
        $this->assertDatabaseMissing('document_import_items', ['id' => $oldId]);
        $this->assertDatabaseHas('document_import_items', ['document_import_id' => $document, 'position' => 2, 'status' => 'accepted', 'candidate' => '{"prompt":"Câu đã lưu"}']);
        $this->assertDatabaseHas('document_import_items', ['document_import_id' => $document, 'position' => 3, 'status' => 'skipped']);
        $this->patch($url, ['token' => $token])->assertSessionHasErrors('document');
    }

    public function test_bulk_ready_saves_edited_valid_rows_and_keeps_invalid_or_other_page_rows_pending(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        Storage::fake('local');
        $topic = DB::table('topics')->insertGetId(['name' => 'Khác']);
        $document = $this->upload();
        $rows = DB::table('document_import_items')->where('document_import_id', $document)->orderBy('position')->get();
        $remote = DB::table('document_import_items')->insertGetId([
            'document_import_id' => $document,
            'source_number' => '11',
            'position' => 11,
            'candidate' => '{}',
        ]);
        foreach (range(4, 10) as $position) {
            DB::table('document_import_items')->insert([
                'document_import_id' => $document, 'source_number' => (string) $position, 'position' => $position, 'candidate' => '{}',
            ]);
        }
        $valid = [
            'topic_id' => $topic, 'prompt' => 'Nội dung chỉnh tại màn duyệt',
            'option_a' => 'A1', 'option_b' => 'B1', 'option_c' => 'C1', 'option_d' => 'D1', 'correct_option' => 'D',
        ];

        $this->post('/imports/'.$document.'/bulk', [
            'page' => 1,
            'action' => 'ready',
            'items' => [
                ['id' => $rows[0]->id, 'data' => $valid],
                ['id' => $rows[1]->id, 'data' => ['topic_id' => $topic, 'prompt' => 'Thiếu các lựa chọn']],
                ['id' => $remote, 'data' => $valid],
            ],
        ])->assertSessionHas('notice_type', 'warning')
            ->assertSessionHas('review_errors.'.$rows[1]->id.'.option_a')
            ->assertSessionHas('review_errors.'.$remote.'.action');

        $this->get('/imports?page=1')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('notification.type', 'warning')->where('notification.message', 'Đã lưu 1 câu. Còn 2 câu cần kiểm tra.'));
        $this->assertDatabaseCount('questions', 1);
        $this->assertDatabaseHas('question_revisions', ['prompt' => $valid['prompt'], 'correct_option' => 'D']);
        $this->assertDatabaseHas('document_import_items', ['id' => $rows[1]->id, 'status' => 'pending']);
        $this->assertDatabaseHas('document_import_items', ['id' => $remote, 'status' => 'pending']);
    }

    public function test_document_archive_and_deletion_preserve_sources_with_accepted_questions(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        Storage::fake('local');
        $topic = DB::table('topics')->insertGetId(['name' => 'Khác']);
        $document = $this->upload();
        $path = DB::table('document_imports')->where('id', $document)->value('storage_path');

        $this->get('/imports/'.$document.'/download')->assertDownload('tu-dong.docx');
        $this->patch('/imports/'.$document.'/archive', ['archived' => true])->assertSessionHasNoErrors();
        $this->get('/imports?status=archived&search=tu-dong')->assertInertia(fn (Assert $page) => $page
            ->where('documents.data.0.id', $document)->where('documents.data.0.pending', 3));
        $this->patch('/imports/'.$document.'/archive', ['archived' => false])->assertSessionHasNoErrors();
        $item = DB::table('document_import_items')->where('document_import_id', $document)->where('position', 1)->first();
        $this->patch('/imports/'.$document.'/items/'.$item->id, [
            ...json_decode($item->candidate, true, flags: JSON_THROW_ON_ERROR), 'topic_id' => $topic, 'action' => 'ready',
        ])->assertSessionHasNoErrors();
        $previewUrl = '/imports/deletion?'.http_build_query(['ids' => [$document]]);
        $preview = $this->withCredentials()->getJson($previewUrl)->assertOk()
            ->assertJsonPath('documents.0.accepted', 1)->assertJsonPath('documents.0.pending', 2);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->from('/imports')->delete('/imports/deletion', ['ids' => [$document], 'token' => $preview->json('token')])->assertSessionHasNoErrors();

        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseCount('questions', 1);
        $this->assertDatabaseHas('document_import_items', ['id' => $item->id, 'source_number' => '1', 'status' => 'accepted']);
        $this->assertDatabaseMissing('document_import_items', ['document_import_id' => $document, 'status' => 'pending']);
        $this->get('/imports')->assertInertia(fn (Assert $page) => $page->has('documents.data', 0));
        $this->get('/imports?status=archived')->assertInertia(fn (Assert $page) => $page->has('documents.data', 0));
        $this->get('/imports/'.$document)->assertNotFound();
        $this->get('/imports/'.$document.'/download')->assertNotFound();
        $this->get('/imports/'.$document.'/reread')->assertNotFound();
        $this->patch('/imports/'.$document.'/archive', ['archived' => false])->assertNotFound();
        $this->get('/questions?document_id='.$document)->assertInertia(fn (Assert $page) => $page
            ->where('sources.0.name', 'tu-dong.docx')->has('questions.data', 1));
    }

    public function test_bulk_import_deletion_checks_password_selection_and_latest_review_progress(): void
    {
        $this->withoutVite()->actingAs($owner = User::factory()->create());
        Storage::fake('local');
        $ids = [$this->upload(), $this->upload()];
        $paths = DB::table('document_imports')->whereIn('id', $ids)->pluck('storage_path')->all();
        $query = '/imports/deletion?'.http_build_query(['ids' => $ids]);
        $preview = $this->withCredentials()->getJson($query)->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $payload = ['ids' => $ids, 'token' => $preview->json('token'), 'confirmation' => 'XÓA 2 TÀI LIỆU'];
        $this->delete('/imports/deletion', $payload)->assertSessionHasErrors('password');
        $this->delete('/imports/deletion', [...$payload, 'password' => 'password', 'confirmation' => 'XÓA 1 TÀI LIỆU'])
            ->assertSessionHasErrors('confirmation');

        $item = DB::table('document_import_items')->where('document_import_id', $ids[0])->value('id');
        $this->patch('/imports/'.$ids[0].'/items/'.$item, ['action' => 'skip'])->assertSessionHasNoErrors();
        $this->delete('/imports/deletion', [...$payload, 'password' => 'password'])->assertSessionHasErrors('deletion');
        Storage::disk('local')->assertExists($paths);

        $this->actingAs(User::factory()->create())->getJson($query)->assertUnprocessable()->assertJsonValidationErrors('deletion');
        $preview = $this->actingAs($owner)->getJson($query)->assertOk()->assertJsonPath('documents.0.pending', 2);
        $this->from('/imports')->delete('/imports/deletion', [...$payload, 'token' => $preview->json('token'), 'password' => 'password'])
            ->assertRedirect('/imports')->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($paths);
        $this->assertDatabaseCount('document_imports', 0);
        $this->assertDatabaseCount('document_import_items', 0);
        $this->assertDatabaseCount('import_file_cleanup', 0);
    }

    public function test_recall_processes_a_whole_import_and_preserves_questions_linked_to_history(): void
    {
        $this->withoutVite()->actingAs($owner = User::factory()->create());
        Storage::fake('local');
        $topic = DB::table('topics')->insertGetId(['name' => 'Khác']);
        $document = $this->upload();
        $other = $this->upload();
        $path = DB::table('document_imports')->where('id', $document)->value('storage_path');
        $url = '/imports/'.$document.'/recall';

        $writer = new QuestionWriter;
        $content = ['topic_id' => $topic, 'status' => 'ready', 'prompt' => 'Câu trong lô',
            'option_a' => 'Một', 'option_b' => 'Hai', 'option_c' => 'Ba', 'option_d' => 'Bốn', 'correct_option' => 'A'];
        $manual = $writer->save([...$content, 'prompt' => 'Câu nhập tay']);
        $questions = [];
        foreach (range(4, 25) as $position) {
            $question = $writer->save([...$content, 'prompt' => 'Câu '.$position]);
            $revision = DB::table('question_revisions')->where('question_id', $question)->value('id');
            $questions[] = ['question' => $question, 'revision' => $revision];
            DB::table('document_import_items')->insert([
                'document_import_id' => $document, 'position' => $position, 'candidate' => '{}',
                'status' => 'accepted', 'question_revision_id' => $revision,
            ]);
        }
        [$withExam, $withUsage, $corrected, $shared, $alreadyArchived, $unused] = $questions;
        $writer->save([...$content, 'prompt' => 'Bản chỉnh mới nhất'], $unused['question']);
        $writer->correct($corrected['question'], $corrected['revision'], $corrected['revision'].':0', 'B', 'Đối chiếu');
        DB::table('document_import_items')->insert([
            'document_import_id' => $other, 'position' => 4, 'candidate' => '{}',
            'status' => 'accepted', 'question_revision_id' => $shared['revision'],
        ]);
        DB::table('questions')->where('id', $alreadyArchived['question'])->update(['archived_at' => '2026-12-01 12:00:00']);
        DB::table('exam_question_usage')->insert([
            'user_id' => $owner->id, 'question_id' => $withUsage['question'], 'type' => 'custom', 'uses' => 1,
        ]);
        DB::table('exam_question_usage')->insert([
            'user_id' => $owner->id, 'question_id' => $alreadyArchived['question'], 'type' => 'custom', 'uses' => 1,
        ]);
        $preview = $this->withCredentials()->getJson($url)->assertOk()->assertJsonPath('deleteCount', 18);
        $this->withCookie(config('session.cookie'), session()->getId());
        $payload = ['token' => $preview->json('token'), 'password' => 'password', 'confirmation' => 'THU HỒI 21 CÂU'];
        $this->delete($url, [...$payload, 'password' => 'incorrect'])->assertSessionHasErrors('password');
        $this->assertNull(session()->getOldInput('password'));

        $exam = DB::table('exams')->insertGetId(['user_id' => $owner->id, 'title' => 'Đề cũ', 'type' => 'custom', 'settings' => '{}']);
        DB::table('exam_questions')->insert([
            'exam_id' => $exam, 'question_id' => $withExam['question'], 'question_revision_id' => $withExam['revision'],
            'topic_name' => 'Khác', 'position' => 1, 'option_order' => '["A","B","C","D"]', 'correct_option_at_creation' => 'A',
        ]);
        $this->delete($url, $payload)->assertSessionHasErrors('recall');
        $this->assertDatabaseCount('questions', 23);
        $this->actingAs(User::factory()->create())->getJson($url)->assertNotFound();
        $this->delete($url, $payload)->assertNotFound();

        $preview = $this->actingAs($owner)->getJson($url)->assertOk()
            ->assertJsonPath('deleteCount', 17)->assertJsonPath('archiveCount', 4)->assertJsonPath('archivedCount', 1)
            ->assertJsonPath('questions.0.reasons.0', 'Đã có trong đề lưu')
            ->assertJsonPath('questions.1.reasons.0', 'Đã dùng trong đề đã xóa')
            ->assertJsonPath('questions.2.reasons.0', 'Có lịch sử bổ sung hoặc đính chính đáp án')
            ->assertJsonPath('questions.3.reasons.0', 'Còn liên kết với lô nhập khác')
            ->assertJsonPath('questions.5.prompt', 'Bản chỉnh mới nhất');
        $payload['token'] = $preview->json('token');
        $this->delete($url, [...$payload, 'confirmation' => 'THU HỒI 20 CÂU'])->assertSessionHasErrors('confirmation');
        $sourceFilter = '/questions?document_id='.$document;
        $this->from($sourceFilter.'&page=2')->delete($url, $payload)->assertRedirect($sourceFilter.'&page=2')->assertSessionHasNoErrors();
        $this->get($sourceFilter.'&page=2')->assertRedirect($sourceFilter.'&page=1')->assertSessionHas('notice');

        $this->assertDatabaseCount('questions', 6);
        $this->assertDatabaseCount('question_revisions', 6);
        $this->assertDatabaseHas('questions', ['id' => $manual, 'archived_at' => null]);
        $this->assertSame(5, DB::table('questions')->whereNotNull('archived_at')->count());
        $this->assertDatabaseHas('questions', ['id' => $alreadyArchived['question'], 'archived_at' => '2026-12-01 12:00:00']);
        $this->assertDatabaseHas('exam_questions', ['exam_id' => $exam, 'question_revision_id' => $withExam['revision']]);
        $this->assertDatabaseCount('exam_question_usage', 2);
        $this->assertDatabaseHas('answer_corrections', ['question_revision_id' => $corrected['revision'], 'correct_option' => 'B']);
        $this->assertDatabaseHas('document_import_items', [
            'document_import_id' => $document, 'position' => 25, 'question_revision_id' => null, 'status' => 'skipped',
        ]);
        $this->assertDatabaseHas('document_import_items', ['document_import_id' => $document, 'position' => 1, 'status' => 'pending']);
        $this->assertDatabaseHas('document_import_items', ['document_import_id' => $other, 'question_revision_id' => $shared['revision']]);
        Storage::disk('local')->assertExists($path);
        $this->get('/exams/create')->assertInertia(fn (Assert $page) => $page->where('topics.0.available', 1));
        $this->getJson($url)->assertOk()->assertJsonPath('archiveCount', 0)->assertJsonPath('deleteCount', 0);
        $this->delete($url, $payload)->assertSessionHasErrors('recall');
    }

    public function test_questions_can_be_recalled_from_the_retained_source_after_a_file_was_deleted(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        Storage::fake('local');
        $topic = DB::table('topics')->insertGetId(['name' => 'Khác']);
        $document = $this->upload();
        $item = DB::table('document_import_items')->where('document_import_id', $document)->where('position', 1)->first();
        $this->patch('/imports/'.$document.'/items/'.$item->id, [
            ...json_decode($item->candidate, true, flags: JSON_THROW_ON_ERROR), 'topic_id' => $topic, 'action' => 'ready',
        ])->assertSessionHasNoErrors();
        $token = $this->withCredentials()->getJson('/imports/deletion?ids[]='.$document)->assertOk()->json('token');
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->delete('/imports/deletion', ['ids' => [$document], 'token' => $token])->assertSessionHasNoErrors();
        $this->get('/imports/'.$document)->assertNotFound();

        $url = '/imports/'.$document.'/recall';
        $preview = $this->getJson($url)->assertOk()->assertJsonPath('deleteCount', 1);
        $sourceFilter = '/questions?document_id='.$document;
        $this->from($sourceFilter)->delete($url, [
            'token' => $preview->json('token'), 'password' => 'password', 'confirmation' => 'THU HỒI 1 CÂU',
        ])->assertRedirect($sourceFilter)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('questions', 0);
        $this->get($sourceFilter)->assertInertia(fn (Assert $page) => $page->has('questions.data', 0));
    }

    public function test_topic_can_be_deleted_only_if_unused_and_questions_can_be_moved(): void
    {
        $this->actingAs(User::factory()->create());
        $source = DB::table('topics')->insertGetId(['name' => 'Chủ đề nguồn']);
        $target = DB::table('topics')->insertGetId(['name' => 'Chủ đề đích']);
        $unused = DB::table('topics')->insertGetId(['name' => 'Tạo nhầm']);
        $question = DB::table('questions')->insertGetId(['topic_id' => $source]);

        $this->delete('/topics/'.$unused)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('topics', ['id' => $unused]);
        $this->delete('/topics/'.$source)->assertSessionHasErrors('delete');
        $this->post('/topics/'.$source.'/move', ['topic_id' => $target])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('questions', ['id' => $question, 'topic_id' => $target]);
        $this->assertNotNull(DB::table('topics')->where('id', $source)->value('archived_at'));
    }

    private function upload(): int
    {
        $word = new PhpWord;
        $word->addNumberingStyle('leftColumn', ['type' => 'singleLevel', 'levels' => [['format' => 'upperLetter', 'text' => '%1.', 'start' => 1]]]);
        $word->addNumberingStyle('rightColumn', ['type' => 'singleLevel', 'levels' => [['format' => 'upperLetter', 'text' => '%1.', 'start' => 3]]]);
        $section = $word->addSection();
        $section->addText('Câu 1. Theo sglhtcg, chọn đáp án.');
        $section->addListItemRun(0, 'leftColumn');
        $table = $section->addTable();
        $table->addRow()->addCell()->addListItemRun(0, 'leftColumn')->addText('Một');
        $table->addCell()->addListItemRun(0, 'rightColumn')->addText('Ba', ['color' => 'FF0000']);
        $second = $table->addRow()->addCell()->addListItemRun(0, 'leftColumn');
        $second->addText('Hai');
        $second->addTextBreak();
        $second->addText('qua dòng mới');
        $table->addCell()->addListItemRun(0, 'rightColumn')->addText('Bốn');
        $section->addText('Câu 2. SGLHTCG và KT.');
        $section->addText('A. Một');
        $section->addText('B. Hai');
        $section->addText('C. Ba');
        $section->addText('D. Bốn');
        $section->addText('Câu 3. ASGLHTCG nằm trong từ khác.');
        $section->addText('A. Một');
        $section->addText('B. Hai');
        $section->addText('C. Ba');
        $section->addText('D. Bốn');

        $path = tempnam(sys_get_temp_dir(), 'seminary-word-');
        try {
            $word->save($path);
            $archive = new ZipArchive;
            $archive->open($path);
            $markup = $archive->getFromName('word/document.xml');
            $archive->addFromString('word/document.xml', str_replace('<w:br/>', '<w:r><w:br/></w:r>', $markup));

            $namespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
            $numbering = new DOMDocument;
            $numbering->loadXML($archive->getFromName('word/numbering.xml'));
            $xpath = new DOMXPath($numbering);
            $xpath->registerNamespace('w', $namespace);
            $start = $xpath->query('//w:abstractNum/w:lvl/w:start[@w:val="3"]')->item(0);
            $abstractId = $xpath->evaluate('string(../../@w:abstractNumId)', $start);
            $start->setAttributeNS($namespace, 'w:val', '1');
            $override = $numbering->createElementNS($namespace, 'w:lvlOverride');
            $override->setAttributeNS($namespace, 'w:ilvl', '0');
            $overrideStart = $numbering->createElementNS($namespace, 'w:startOverride');
            $overrideStart->setAttributeNS($namespace, 'w:val', '3');
            $override->appendChild($overrideStart);
            $xpath->query('//w:num[w:abstractNumId/@w:val="'.$abstractId.'"]')->item(0)->appendChild($override);
            $archive->addFromString('word/numbering.xml', $numbering->saveXML());
            $archive->close();
            $this->post('/imports', [
                'document' => new UploadedFile($path, 'tu-dong.docx', null, null, true),
                'topic_id' => DB::table('topics')->where('name', 'Khác')->value('id'),
            ])->assertSessionHasNoErrors();
        } finally {
            unlink($path);
        }

        return DB::table('document_imports')->max('id');
    }
}
