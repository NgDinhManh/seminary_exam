<?php

namespace App;

use DOMDocument;
use DOMXPath;
use PhpOffice\PhpWord\Element\ListItemRun;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\Style;
use PhpOffice\PhpWord\Style\Numbering;
use PhpOffice\PhpWord\Style\Paragraph;
use ZipArchive;

class WordListLabels
{
    private array $positions = [];

    private array $overrides = [];

    private array $paragraphLists = [];

    public function __construct(string $path)
    {
        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            return;
        }
        $numbering = $archive->getFromName('word/numbering.xml');
        $styles = $archive->getFromName('word/styles.xml');
        $archive->close();
        $this->readParagraphLists($styles);

        $xml = new DOMDocument;
        if ($numbering === false || ! $xml->loadXML($numbering, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return;
        }
        $xpath = new DOMXPath($xml);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        foreach ($xpath->query('/w:numbering/w:num/w:lvlOverride[w:startOverride]') as $level) {
            $id = $xpath->evaluate('string(../@w:numId)', $level);
            $depth = $xpath->evaluate('string(@w:ilvl)', $level);
            $start = $xpath->evaluate('string(w:startOverride/@w:val)', $level);
            if ($id !== '' && $depth !== '' && $start !== '') {
                $this->overrides[$id][$depth] = (int) $start;
            }
        }
    }

    public function label(TextRun $item): ?string
    {
        if ($item instanceof ListItemRun) {
            $name = $item->getStyle()->getNumStyle();
            $id = substr($name, strlen('PHPWordList'));
            $depth = (int) $item->getDepth();
        } else {
            $paragraph = $item->getParagraphStyle();
            $styleName = $paragraph instanceof Paragraph ? $paragraph->getStyleName() : $paragraph;
            [$id, $depth] = $this->paragraphLists[$styleName ?? ''] ?? [null, 0];
            $name = 'PHPWordList'.$id;
        }
        if ($id === null || $id === '0') {
            return null;
        }

        $style = Style::getStyle($name);
        $level = $style instanceof Numbering ? ($style->getLevels()[$depth] ?? null) : null;

        if ($level === null) {
            return '';
        }

        foreach ($style->getLevels() as $deeper => $child) {
            $restart = $child->getRestart();
            if ($deeper > $depth && ($restart === null || (int) $restart === $depth + 1)) {
                unset($this->positions[$name][$deeper]);
            }
        }
        $start = $this->overrides[$id][$depth] ?? $level->getStart() ?? 1;
        $position = ($this->positions[$name][$depth] ?? ((int) $start - 1)) + 1;
        $this->positions[$name][$depth] = $position;

        if (! in_array($level->getFormat(), ['upperLetter', 'lowerLetter'], true) || $position < 1 || $position > 26) {
            return '';
        }

        return chr(ord('A') + $position - 1);
    }

    private function readParagraphLists(string|false $styles): void
    {
        $xml = new DOMDocument;
        if ($styles === false || ! $xml->loadXML($styles, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return;
        }
        $xpath = new DOMXPath($xml);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $parents = [];
        foreach ($xpath->query('/w:styles/w:style[@w:type="paragraph"]') as $style) {
            $name = $xpath->evaluate('string(@w:styleId)', $style);
            $id = $xpath->evaluate('string(w:pPr/w:numPr/w:numId/@w:val)', $style);
            if ($id !== '') {
                $this->paragraphLists[$name] = [$id, (int) $xpath->evaluate('string(w:pPr/w:numPr/w:ilvl/@w:val)', $style)];
            } else {
                $parents[$name] = $xpath->evaluate('string(w:basedOn/@w:val)', $style);
            }
        }
        foreach ($parents as $name => $parent) {
            $seen = [$name => true];
            while ($parent !== '' && ! isset($seen[$parent])) {
                if (isset($this->paragraphLists[$parent])) {
                    $this->paragraphLists[$name] = $this->paragraphLists[$parent];
                    break;
                }
                $seen[$parent] = true;
                $parent = $parents[$parent] ?? '';
            }
        }
    }
}
