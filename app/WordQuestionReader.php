<?php

namespace App;

use Generator;
use InvalidArgumentException;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\Element\Text;
use PhpOffice\PhpWord\Element\TextBreak;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\Element\Title;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\Style;
use PhpOffice\PhpWord\Style\Font;
use ZipArchive;

class WordQuestionReader
{
    public function read(string $path, array $sectionNames = []): array
    {
        $this->validateArchive($path);
        Style::resetStyles();

        return (new QuestionDocumentParser)->parse($this->documentLines($path), $sectionNames);
    }

    private function documentLines(string $path): Generator
    {
        $reader = IOFactory::createReader('Word2007');
        $reader->setImageLoading(false);
        $labels = new WordListLabels($path);

        foreach ($reader->load($path)->getSections() as $section) {
            yield from $this->lines($section->getElements(), $labels);
        }
    }

    private function validateArchive(string $path): void
    {
        if (! class_exists(ZipArchive::class)) {
            throw new InvalidArgumentException('Cần bật extension ZIP của PHP để đọc tệp Word.');
        }

        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidArgumentException('Tệp Word không đọc được.');
        }

        try {
            if ($archive->numFiles > 1000 || $archive->locateName('word/document.xml') === false) {
                throw new InvalidArgumentException('Tệp Word không hợp lệ hoặc có quá nhiều thành phần.');
            }

            $size = 0;
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $size += $archive->statIndex($index)['size'] ?? 0;
                if ($size > 48 * 1024 * 1024) {
                    throw new InvalidArgumentException('Nội dung Word sau giải nén vượt giới hạn 48 MB.');
                }
            }
        } finally {
            $archive->close();
        }
    }

    private function lines(array $elements, WordListLabels $labels): Generator
    {
        foreach ($elements as $element) {
            if ($element instanceof Table) {
                foreach ($element->getRows() as $row) {
                    foreach ($row->getCells() as $cell) {
                        yield from $this->lines($cell->getElements(), $labels);
                    }
                }

                continue;
            }

            if ($element instanceof Title) {
                $title = $element->getText();
                $text = is_string($title) ? $title : implode('', array_map(
                    fn ($run): string => $run instanceof Text ? (string) $run->getText() : '',
                    $title->getElements(),
                ));
                yield [['text' => htmlspecialchars_decode($text, ENT_QUOTES), 'marks' => [], 'heading' => true]];

                continue;
            }

            $runs = $element instanceof TextRun ? $element->getElements() : [$element];
            $line = [];
            // Word can carry list formatting on an empty paragraph used to switch columns.
            $hasText = collect($runs)->contains(fn ($run): bool => $run instanceof Text && trim((string) $run->getText()) !== '');
            $label = $element instanceof TextRun && $hasText ? $labels->label($element) : null;
            if ($label !== null) {
                $line[] = ['text' => $label === '' ? '' : $label.'. ', 'marks' => [], 'unresolved' => $label === ''];
            }

            foreach ($runs as $run) {
                if ($run instanceof TextBreak) {
                    yield $line;
                    $line = [];
                } elseif ($run instanceof Text) {
                    $line[] = ['text' => htmlspecialchars_decode($run->getText() ?? '', ENT_QUOTES), 'marks' => $this->marks($run)];
                }
            }

            if ($line !== []) {
                yield $line;
            }
        }
    }

    private function marks(Text $text): array
    {
        $style = $text->getFontStyle();
        if (is_string($style)) {
            $style = Style::getStyle($style);
        }

        if (! $style instanceof Font) {
            return [];
        }

        $marks = [];
        $color = strtoupper((string) $style->getColor());
        if ($color !== '' && ! in_array($color, ['000000', 'AUTO'], true)) {
            $marks[] = 'màu #'.$color;
        }
        if ($style->isBold()) {
            $marks[] = 'in đậm';
        }
        if (! in_array($style->getUnderline(), [null, '', 'none'], true)) {
            $marks[] = 'gạch chân';
        }
        if ($style->getFgColor()) {
            $marks[] = 'tô nền '.$style->getFgColor();
        }

        return $marks;
    }
}
