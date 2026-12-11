<?php

namespace App;

class EnglishQuestionDetector
{
    private const VIETNAMESE_WITHOUT_ACCENTS = '/\b(?:chon|khong|nhung|nhieu|nguoi|nhat|dung|chua|cau hoi|dap an|phuong an|tieng anh|tieng viet|co nghia|xin chao|cam on|tam biet|hoc sinh|cha me|bo me|gia dinh|theo sach|giao ly|giao hoi|kinh thanh|thanh kinh|thanh than|cong giao|duc chua|nao sau day|sau day)\b/i';

    public function matches(string $prompt, array $candidate): bool
    {
        $parts = [$prompt];
        foreach (QuestionWriter::OPTIONS as $letter) {
            $option = trim($candidate['option_'.strtolower($letter)] ?? '');
            if ($option === '') {
                return false;
            }
            $parts[] = $option;
        }
        $text = implode("\n", $parts);

        return preg_match('/[a-z]{2,}/i', $prompt) === 1
            && preg_match('/(?![a-z])[\p{L}\p{M}]/iu', $text) === 0
            && preg_match(self::VIETNAMESE_WITHOUT_ACCENTS, $text) === 0;
    }
}
