<?php

namespace App;

class QuestionDocumentParser
{
    public const QUESTION_LABEL = '(?:(?:câu|question)\h*(\d+)\b\h*[.:：)]?\h*|(\d+)(?:[.)]\h+|[:：](?:\h+|(?=\p{L}|$))))';

    public const OPTION_LABEL = '([A-Z])[.)](?:\h+|$|(?![A-Z][.)])(?=[\p{L}\p{N}“‘(]))';

    public function parse(iterable $lines, array $sectionNames = []): array
    {
        $questions = [];
        $answerKeys = [];
        $group = 0;
        $previousNumber = 0;
        $readingKey = false;

        $heading = null;

        foreach ($lines as $line) {
            $text = trim(implode('', array_column($line, 'text')));

            if (preg_match('/^(?:bảng\h+)?(?:đáp\h*án|answer\h*key)\b\h*(?:[:：]\h*|(?=\d|$))/iu', $text, $header)) {
                $readingKey = true;
                $text = trim(substr($text, strlen($header[0])));
            }

            if ($readingKey) {
                $text = trim(preg_replace('/\b\d+\h*[:.)-]?\h*chưa\h+có\h+đáp\h+án\b/iu', ' ', $text));
            }

            $keyEntry = '\d+\h*[:.)-]?\h*[A-Z]\b';
            if (preg_match('/^(?:'.$keyEntry.'[\h,;|]*)+$/u', $text)) {
                $readingKey = true;
                preg_match_all('/(\d+)\h*[:.)-]?\h*([A-Z])\b/u', $text, $entries, PREG_SET_ORDER);
                foreach ($entries as [, $number, $answer]) {
                    $answerKeys[$group][(int) $number][] = $answer;
                }

                continue;
            }

            if (preg_match('/^'.self::QUESTION_LABEL.'(.*)$/iu', $text, $match)) {
                $number = (int) ($match[1] ?: $match[2]);
                if ($readingKey || $number <= $previousNumber) {
                    $group++;
                }

                $previousNumber = $number;
                $readingKey = false;
                $questions[] = [
                    'number' => $number,
                    'group' => $group,
                    'heading' => $heading,
                    'prompt' => $match[3],
                    'choices' => [],
                    'evidence' => [],
                    'last_option' => null,
                    'issues' => [],
                    'unassigned' => [],
                ];

                continue;
            }

            $sectionName = self::sectionName($text);
            if (in_array($sectionName, $sectionNames, true)) {
                $heading = $sectionName;

                continue;
            }
            if (($line[0]['heading'] ?? false) || preg_match('/^(?:phần|section)\h+(?:\d+|[ivxlcdm]+|[a-h])(?:[.:)–—-]|\h|$)/iu', $text)
                || preg_match('/^(?:PHẦN|SECTION)\h+[^.!?]{1,90}$/u', $text)) {
                $heading = null;

                continue;
            }

            if (! $readingKey && $questions !== [] && $text !== '') {
                $index = array_key_last($questions);
                if (($line[0]['unresolved'] ?? false) && ! preg_match('/^'.self::OPTION_LABEL.'/u', $text)) {
                    $questions[$index]['unassigned'][] = $text;
                } else {
                    $this->appendLine($questions[$index], $line);
                }
            }
        }

        $groupsByNumber = [];
        foreach ($questions as $question) {
            $groupsByNumber[$question['number']][] = $question['group'];
        }

        return array_map(
            fn (array $question): array => $this->candidate($question, $answerKeys, $groupsByNumber[$question['number']]),
            $questions,
        );
    }

    public static function sectionName(string $text): string
    {
        $text = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
        $text = preg_replace('/^(?:phần|section)\b(?:\h+(?:[ivxlcdm]+|\d+|[a-h])(?=[.:)\h–—-]|$))?[\h.:)–—-]*/u', '', $text);
        $text = preg_replace('/\h+section[.:]?$|[.:]+$/u', '', $text);

        return trim($text);
    }

    private function appendLine(array &$question, array $line): void
    {
        $text = implode('', array_column($line, 'text'));
        preg_match_all('/(?<!\S)'.self::OPTION_LABEL.'/u', $text, $labels, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        if ($labels === []) {
            $this->appendContent($question, $line, 0, strlen($text));

            return;
        }

        $this->appendContent($question, $line, 0, $labels[0][0][1]);
        foreach ($labels as $index => [$label, $option]) {
            $letter = $option[0];
            if (array_key_exists($letter, $question['choices'])) {
                $question['issues'][] = 'Lựa chọn '.$letter.' xuất hiện nhiều lần.';
            }
            if (! in_array($letter, QuestionWriter::OPTIONS, true)) {
                $question['issues'][] = 'Tài liệu có lựa chọn '.$letter.' ngoài A–D.';
            }

            $question['last_option'] = $letter;
            $question['choices'][$letter] ??= '';
            $this->appendContent(
                $question,
                $line,
                $label[1] + strlen($label[0]),
                $labels[$index + 1][0][1] ?? strlen($text),
            );
        }
    }

    private function appendContent(array &$question, array $line, int $start, int $end): void
    {
        $parts = [];
        $offset = 0;
        foreach ($line as $run) {
            $next = $offset + strlen($run['text']);
            $from = max($start, $offset);
            $to = min($end, $next);
            if ($from < $to) {
                $parts[] = ['text' => substr($run['text'], $from - $offset, $to - $from), 'marks' => $run['marks']];
            }
            $offset = $next;
        }

        $text = trim(implode('', array_column($parts, 'text')));
        if ($text === '') {
            return;
        }

        $option = $question['last_option'];
        if ($option === null) {
            $question['prompt'] = trim($question['prompt'].' '.$text);

            return;
        }

        $question['choices'][$option] = trim($question['choices'][$option].' '.$text);
        foreach ($parts as $part) {
            if (trim($part['text']) !== '') {
                $question['evidence'][$option][] = $part['marks'];
            }
        }
    }

    private function candidate(array $question, array $answerKeys, array $groups): array
    {
        $issues = $question['issues'];
        $data = ['prompt' => $question['prompt']];
        if ($question['unassigned'] !== []) {
            $data['unassigned'] = $question['unassigned'];
            $issues[] = 'Có đoạn đánh số tự động chưa xác định được nhãn. Hãy đối chiếu tài liệu.';
        }
        $optionsByMark = [];
        foreach (QuestionWriter::OPTIONS as $option) {
            $key = 'option_'.strtolower($option);
            $data[$key] = $question['choices'][$option] ?? '';
            if ($data[$key] === '') {
                $issues[] = 'Thiếu lựa chọn '.$option.'.';
            } elseif (QuestionWriter::isDependentOption($data[$key])) {
                $issues[] = 'Lựa chọn '.$option.' tham chiếu lựa chọn khác. Hãy viết lựa chọn có nghĩa độc lập.';
            }
            $marks = $question['evidence'][$option] ?? [[]];
            foreach (array_intersect(...$marks) as $mark) {
                $optionsByMark[$mark][] = $option;
            }
        }
        if ($data['prompt'] === '') {
            $issues[] = 'Thiếu nội dung câu hỏi.';
        }

        $styleAnswers = [];
        foreach ($optionsByMark as $options) {
            if (count($options) === 1) {
                $styleAnswers[] = $options[0];
            }
        }

        $number = $question['number'];
        $keyAnswers = array_unique($answerKeys[$question['group']][$number] ?? []);
        if (count($groups) > 1 && count(array_filter($groups, fn (int $group): bool => isset($answerKeys[$group][$number]))) !== count($groups)) {
            if ($keyAnswers !== []) {
                $issues[] = 'Số câu lặp giữa các đề. Hãy kiểm tra bảng đáp án.';
            }
            $keyAnswers = [];
        }

        $answers = array_values(array_unique([...$styleAnswers, ...$keyAnswers]));
        $invalid = array_diff($answers, QuestionWriter::OPTIONS);
        if ($invalid !== []) {
            $issues[] = 'Bảng đáp án có giá trị ngoài A–D: '.implode(', ', $invalid).'.';
        }
        if (count($answers) > 1) {
            $issues[] = 'Định dạng hoặc bảng đáp án cho nhiều lựa chọn: '.implode(', ', $answers).'.';
        }

        $data['correct_option'] = count($answers) === 1 && $invalid === [] ? $answers[0] : null;
        if ($data['correct_option'] === null && $answers === []) {
            $issues[] = 'Chưa nhận diện được đáp án.';
        }

        return [
            'source_number' => (string) $number,
            'candidate' => $data,
            'issues' => array_values(array_unique($issues)),
            'heading' => $question['heading'],
        ];
    }
}
