export type Letter = 'A' | 'B' | 'C' | 'D';

export type ExamQuestion = {
    id: number;
    position: number;
    prompt: string;
    topic: string;
    options: Record<Letter, string>;
    selected: Letter | null;
};

export type Attempt = { id: number; exam_id: number; title: string };

export type ListedExam = {
    id: number;
    title: string;
    type: 'standard' | 'custom' | 'review';
    created_at: string;
    archived: boolean;
    question_count: number;
    unanswered_count: number;
    has_attempts: boolean;
    open_attempt_id: number | null;
    can_delete: boolean;
};

export const examTypeLabel = { standard: 'Đề chuẩn', custom: 'Đề ôn tập', review: 'Đề ôn lại' };

const vietnamTime = new Intl.DateTimeFormat('vi-VN', {
    hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: 'Asia/Bangkok',
});
const vietnamDate = new Intl.DateTimeFormat('vi-VN', {
    day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'Asia/Bangkok',
});

export function formatExamTime(value: string) {
    const date = new Date(value.replace(' ', 'T') + 'Z');
    return vietnamTime.format(date) + ' ' + vietnamDate.format(date);
}
