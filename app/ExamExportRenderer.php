<?php

namespace App;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\Style\Tab;
use RuntimeException;
use ZipArchive;

class ExamExportRenderer
{
    private const FONT = 'Times New Roman';

    private const FONT_SIZE = 12;

    private const A4_CONTENT_WIDTH_TWIPS = 10772;

    private const COLUMN_GAP_POINTS = 8;

    private const PARAGRAPH = [
        'spaceBefore' => 0,
        'spaceAfter' => 40,
        'lineHeight' => 1.2,
        'widowControl' => false,
        'keepNext' => false,
        'keepLines' => false,
        'pageBreakBefore' => false,
    ];

    public function write(string $path, string $format, array $document, bool $questions, bool $answers): void
    {
        $document['correctionDate'] ??= null;
        $document['subtitle'] = count($document['questions']).' câu'.($document['minutes'] === null ? '' : ' · Thời gian: '.$document['minutes'].' phút');
        $fontDirectory = $this->fontDirectory();
        foreach ($document['questions'] as &$question) {
            $question['rows'] = $this->choiceRows($question['options'], $fontDirectory === null ? null : $fontDirectory.'/times.ttf');
        }
        unset($question);

        if ($format === 'pdf') {
            $this->writePdf($path, $document, $questions, $answers, $fontDirectory);

            return;
        }

        $this->writeWord($path, $document, $questions, $answers);
    }

    private function fontDirectory(): ?string
    {
        $directories = [storage_path('app/private/fonts')];
        if (PHP_OS_FAMILY === 'Windows') {
            $directories[] = (getenv('WINDIR') ?: 'C:/Windows').'/Fonts';
        }

        $fallback = config('app.pdf_font_directory');
        if (is_string($fallback) && $fallback !== '') {
            $directories[] = $fallback;
        }

        foreach ($directories as $directory) {
            if (is_readable($directory.'/times.ttf') && is_readable($directory.'/timesbd.ttf')) {
                return $directory;
            }
        }

        return null;
    }

    private function writePdf(string $path, array $document, bool $questions, bool $answers, ?string $fontDirectory): void
    {
        if ($fontDirectory === null) {
            throw ValidationException::withMessages([
                'export' => 'Để xuất PDF bằng Times New Roman, hãy đặt times.ttf và timesbd.ttf trong thư mục storage/app/private/fonts hoặc cài font này trên Windows.',
            ]);
        }

        $cache = storage_path('framework/cache/print-fonts');
        File::ensureDirectoryExists($cache);
        $pdf = new Dompdf(new Options([
            'defaultFont' => self::FONT,
            'fontDir' => $cache,
            'fontCache' => $cache,
            'chroot' => [$fontDirectory],
            'isFontSubsettingEnabled' => true,
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
        ]));
        $metrics = $pdf->getFontMetrics();
        foreach (['normal' => 'times.ttf', 'bold' => 'timesbd.ttf'] as $weight => $name) {
            if (! $metrics->registerFont(['family' => self::FONT, 'weight' => $weight, 'style' => 'normal'], $fontDirectory.'/'.$name)) {
                throw new RuntimeException('Could not register Times New Roman for PDF.');
            }
        }

        $pdf->setPaper('A4', 'portrait');
        $pdf->loadHtml(view('exams.print', [
            ...$document, 'showQuestions' => $questions, 'showAnswers' => $answers,
        ])->render(), 'UTF-8');
        $pdf->render();

        if (file_put_contents($path, $pdf->output()) === false) {
            throw new RuntimeException('Could not write exam PDF.');
        }
    }

    private function writeWord(string $path, array $document, bool $questions, bool $answers): void
    {
        $word = new PhpWord;
        $word->setDefaultFontName(self::FONT);
        $word->setDefaultFontSize(self::FONT_SIZE);
        $word->setDefaultParagraphStyle(self::PARAGRAPH);
        $word->getDocInfo()->setTitle($document['title']);
        $section = $word->addSection([
            'paperSize' => 'A4', 'marginTop' => 850, 'marginBottom' => 567, 'marginLeft' => 567, 'marginRight' => 567,
        ]);

        $usesTabs = false;
        if ($questions) {
            $this->wordLine($section, $document['title'], ['bold' => true], ['alignment' => 'center']);
            $this->wordLine($section, $document['subtitle'], [], ['alignment' => 'center']);
            $this->wordLine($section, 'Họ và tên: ..............................................................................................');

            foreach ($document['questions'] as $question) {
                $this->wordLine($section, 'Câu '.$question['position'].'. '.$question['prompt'], ['bold' => true]);
                $columns = count($question['rows'][0]);
                if ($columns === 1) {
                    foreach ($question['rows'] as [$choice]) {
                        $this->wordLine($section, $choice);
                    }

                    continue;
                }

                $usesTabs = true;
                $stops = array_map(fn (int $column): Tab => new Tab(
                    Tab::TAB_STOP_LEFT,
                    intdiv(self::A4_CONTENT_WIDTH_TWIPS * $column, $columns),
                ), range(1, $columns - 1));

                foreach ($question['rows'] as $choices) {
                    $run = $section->addTextRun([...self::PARAGRAPH, 'tabs' => $stops]);
                    foreach ($choices as $index => $choice) {
                        if ($index > 0) {
                            $run->addText("\t", ['name' => self::FONT, 'size' => self::FONT_SIZE]);
                        }
                        $run->addText($choice, ['name' => self::FONT, 'size' => self::FONT_SIZE]);
                    }
                }
            }
        }

        if ($answers) {
            if ($questions) {
                $section->addPageBreak();
            }
            $this->wordLine($section, 'Bảng đáp án', ['bold' => true], ['alignment' => 'center']);
            $this->wordLine($section, $document['title'], [], ['alignment' => 'center']);
            if ($document['correctionDate'] !== null) {
                $this->wordLine($section, 'Đính chính gần nhất: '.$document['correctionDate'], [], ['alignment' => 'center']);
            }

            $table = $section->addTable(['layout' => 'fixed', 'borderSize' => 5, 'borderColor' => 'C1C9BF', 'cellMargin' => 60]);
            foreach (array_chunk($document['answerKey'], 5, true) as $entries) {
                $row = $table->addRow();
                foreach ($entries as $position => $letter) {
                    $this->wordLine($row->addCell(intdiv(self::A4_CONTENT_WIDTH_TWIPS, 5)), $position.'. '.($letter ?? 'Chưa có đáp án'));
                }
            }
        }

        $escaped = Settings::isOutputEscapingEnabled();
        Settings::setOutputEscapingEnabled(true);
        try {
            IOFactory::createWriter($word, 'Word2007')->save($path);
        } finally {
            Settings::setOutputEscapingEnabled($escaped);
        }
        if ($usesTabs) {
            $this->writeWordTabElements($path);
        }
    }

    private function writeWordTabElements(string $path): void
    {
        $archive = new ZipArchive;
        if ($archive->open($path) !== true) {
            throw new RuntimeException('Could not open the generated Word document.');
        }

        try {
            // PHPWord writes the separator as text. Word needs an OOXML tab element to use the tab stop.
            $document = $archive->getFromName('word/document.xml');
            $updated = $document === false ? null : preg_replace('/<w:t(?: xml:space="preserve")?>(?:\t|&#9;|&#x9;)<\/w:t>/', '<w:tab/>', $document, -1, $count);
            if ($updated === null || $count === 0 || ! $archive->addFromString('word/document.xml', $updated)) {
                throw new RuntimeException('Could not write tab separators into the generated Word document.');
            }
        } finally {
            $closed = $archive->close();
        }
        if (! $closed) {
            throw new RuntimeException('Could not save the generated Word document.');
        }
    }

    private function choiceRows(array $options, ?string $font): array
    {
        $choices = [];
        $widest = 0;
        foreach ($options as $letter => $text) {
            $choice = $letter.'. '.$text;
            $choices[] = $choice;
            $width = mb_strlen($choice) * 7;
            if (preg_match('/\t|\R/u', $choice)) {
                $width = INF;
            } elseif ($font !== null && function_exists('imagettfbbox')) {
                $box = imagettfbbox(self::FONT_SIZE, 0, $font, $choice);
                if ($box !== false) {
                    $x = [$box[0], $box[2], $box[4], $box[6]];
                    $width = (max($x) - min($x)) * 72 / 96;
                }
            }
            $widest = max($widest, $width);
        }

        $availablePoints = self::A4_CONTENT_WIDTH_TWIPS / 20;
        if ($widest <= $availablePoints / 4 - self::COLUMN_GAP_POINTS) {
            return [$choices];
        }
        if ($widest <= $availablePoints / 2 - self::COLUMN_GAP_POINTS) {
            return [[$choices[0], $choices[2]], [$choices[1], $choices[3]]];
        }

        return array_chunk($choices, 1);
    }

    private function wordLine(AbstractContainer $container, string $text, array $font = [], array $paragraph = []): void
    {
        $run = $container->addTextRun([...self::PARAGRAPH, ...$paragraph]);
        foreach (preg_split('/\R/u', $text) as $index => $line) {
            if ($index > 0) {
                $run->addTextBreak();
            }
            $run->addText($line, ['name' => self::FONT, 'size' => self::FONT_SIZE, ...$font]);
        }
    }
}
