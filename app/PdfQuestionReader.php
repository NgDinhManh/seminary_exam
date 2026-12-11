<?php

namespace App;

use Generator;
use InvalidArgumentException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class PdfQuestionReader
{
    public function read(string $path, array $sectionNames = [], ?string $ignoredLines = null): array
    {
        $text = $this->extract($path);

        $pages = preg_split('/\f/u', rtrim($text, "\f\r\n"));
        $lines = $this->withoutPageMargins($pages, $sectionNames, $ignoredLines);

        return (new QuestionDocumentParser)->parse($this->documentLines($lines), $sectionNames);
    }

    private function extract(string $path): string
    {
        $gitDirectories = PHP_OS_FAMILY === 'Windows'
            ? [(getenv('ProgramFiles') ?: 'C:/Program Files').'/Git/mingw64/bin']
            : [];
        $binary = config('app.pdftotext_binary') ?: (new ExecutableFinder)->find('pdftotext', null, $gitDirectories);
        if ($binary === null) {
            throw new InvalidArgumentException('Máy chủ chưa có công cụ pdftotext để đọc lớp văn bản PDF.');
        }

        $process = new Process([$binary, '-layout', '-enc', 'UTF-8', '-l', '501', $path, '-'], timeout: 25);
        try {
            $bytes = 0;
            $process->run(function (string $type, string $chunk) use (&$bytes): void {
                $bytes += strlen($chunk);
                if ($bytes > 8 * 1024 * 1024) {
                    throw new InvalidArgumentException('Nội dung trích xuất từ PDF vượt giới hạn. Hãy tách tệp trước khi nhập.');
                }
            });
        } catch (ProcessTimedOutException) {
            throw new InvalidArgumentException('Đọc PDF mất quá nhiều thời gian. Hãy tách tệp trước khi nhập.');
        }

        if (! $process->isSuccessful()) {
            throw new InvalidArgumentException('Không đọc được tệp PDF. Hãy kiểm tra tệp có mở được và cho phép sao chép văn bản.');
        }

        $text = $process->getOutput();
        if (substr_count($text, "\f") > 500) {
            throw new InvalidArgumentException('Tệp PDF vượt quá 500 trang. Hãy tách tệp trước khi nhập.');
        }
        if (trim($text, " \t\n\r\f") === '') {
            throw new InvalidArgumentException('PDF chưa có lớp văn bản có thể đọc. Nếu đây là bản scan, cần nhận dạng chữ (OCR) trước khi nhập.');
        }
        if (! mb_check_encoding($text, 'UTF-8')) {
            throw new InvalidArgumentException('Không giải mã được chữ trong tệp PDF. Hãy thử lưu lại tệp bằng một font có thể sao chép văn bản.');
        }

        return $text;
    }

    private function withoutPageMargins(array $pages, array $sectionNames, ?string $ignoredLines): Generator
    {
        $ignored = array_filter(array_map($this->marginKey(...), preg_split('/\R/u', $ignoredLines ?? '')));
        $hits = [];
        $counts = [0, 0];
        foreach ($pages as $index => &$page) {
            $page = preg_split('/\R/u', trim($page, "\r\n"));
            $counts[$index % 2]++;
            foreach ($this->marginCandidates($page, $sectionNames) as $edge => $candidates) {
                foreach (array_unique($candidates) as $key) {
                    $hits[$edge][$key][] = $index % 2;
                }
            }
        }
        unset($page);

        foreach ($pages as $page) {
            foreach ($this->marginCandidates($page, $sectionNames) as $edge => $candidates) {
                foreach ($candidates as $line => $key) {
                    $repeats = array_count_values($hits[$edge][$key]);
                    $recurring = array_sum($repeats) >= max(2, (int) ceil(count($pages) * 0.6));
                    foreach ($counts as $parity => $count) {
                        $recurring = $recurring || ($count >= 2 && ($repeats[$parity] ?? 0) >= max(2, (int) ceil($count * 0.75)));
                    }
                    if ($recurring || in_array($key, $ignored, true)) {
                        unset($page[$line]);
                    }
                }
            }

            yield from $page;
            yield '';
        }
    }

    private function marginCandidates(array $page, array $sectionNames): array
    {
        $nonempty = array_filter($page, fn (string $line): bool => trim($line) !== '');
        $edges = ['top' => array_slice($nonempty, 0, 2, true), 'bottom' => array_slice($nonempty, -2, null, true)];
        foreach ($edges as &$lines) {
            foreach ($lines as $index => $line) {
                $key = $this->marginKey($line);
                if ($key === '' || $this->startsQuestionOrOption(trim($line))
                    || preg_match('/^(?:(?:phần|section)\h|(?:bảng\h+)?đáp\h*án\b|answer\h+key\b)/iu', trim($line))
                    || in_array(QuestionDocumentParser::sectionName($key), $sectionNames, true)) {
                    unset($lines[$index]);
                } else {
                    $lines[$index] = $key;
                }
            }
        }

        return $edges;
    }

    private function marginKey(string $line): string
    {
        $line = mb_strtolower(trim(preg_replace('/\h+/u', ' ', $line)));

        return trim(preg_replace('/^\d+\h+|\h+\d+$/u', '', $line));
    }

    private function documentLines(iterable $lines): Generator
    {
        $columns = [];
        foreach ($lines as $line) {
            $normalized = trim(preg_replace('/\h+/u', ' ', $line));
            $pageNumber = preg_match('/^(?:(?:trang|page)\h+\d+(?:\h*(?:\/|of)\h*\d+)?|\d+\h*\/\h*\d+)$/iu', $normalized);
            if ($columns !== [] && $normalized !== '' && ! $pageNumber && $this->appendColumnContinuations($columns, $line)) {
                continue;
            }

            foreach ($columns as $column) {
                yield [['text' => $column['text'], 'marks' => []]];
            }
            $columns = [];
            if ($normalized === '' || $pageNumber) {
                continue;
            }

            if (preg_match('/^'.QuestionDocumentParser::OPTION_LABEL.'/u', $normalized)) {
                preg_match_all('/(?:^\h*|\h{2,})\K'.QuestionDocumentParser::OPTION_LABEL.'/u', $line, $matches, PREG_OFFSET_CAPTURE);
                $starts = array_column($matches[0], 1);
                if (count($starts) > 1) {
                    foreach ($starts as $index => $start) {
                        $end = $starts[$index + 1] ?? strlen($line);
                        $columns[] = [
                            'start' => mb_strlen(substr($line, 0, $start)),
                            'text' => trim(preg_replace('/\h+/u', ' ', substr($line, $start, $end - $start))),
                        ];
                    }

                    continue;
                }
            }

            yield [['text' => $normalized, 'marks' => []]];
        }

        foreach ($columns as $column) {
            yield [['text' => $column['text'], 'marks' => []]];
        }
    }

    private function startsQuestionOrOption(string $line): bool
    {
        return preg_match('/^'.QuestionDocumentParser::QUESTION_LABEL.'/iu', $line) === 1
            || preg_match('/^'.QuestionDocumentParser::OPTION_LABEL.'/u', $line) === 1;
    }

    private function appendColumnContinuations(array &$columns, string $line): bool
    {
        $text = ltrim($line);
        if ($this->startsQuestionOrOption($text) || preg_match('/^(?:phần|section|bảng đáp án|đáp án|answer key)\b/iu', $text)) {
            return false;
        }

        preg_match_all('/\S+(?:\h\S+)*/u', $line, $matches, PREG_OFFSET_CAPTURE);
        $positions = [];
        foreach ($matches[0] as [$part, $offset]) {
            $start = mb_strlen(substr($line, 0, $offset));
            foreach ($columns as $index => $column) {
                if (abs($column['start'] - $start) <= 4) {
                    $positions[$index][] = $part;

                    continue 2;
                }
            }

            return false;
        }
        foreach ($positions as $index => $parts) {
            $columns[$index]['text'] .= ' '.implode(' ', $parts);
        }

        return $positions !== [];
    }
}
