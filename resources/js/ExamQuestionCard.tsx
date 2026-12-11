import { options } from './components';
import type { ExamQuestion, Letter } from './examTypes';

export type ExamQuestionContent = Omit<ExamQuestion, 'selected'>;

type Question = ExamQuestionContent & {
    selected?: Letter | null;
    correct?: Letter | null;
    explanation?: string | null;
    reference?: string | null;
    was_correct_at_submission?: boolean;
};

export default function ExamQuestionCard({ question }: { question: Question }) {
    return <article className="panel p-5">
        <p className="mb-2 text-sm font-semibold text-pine">Câu {question.position} · {question.topic}</p>
        <h2 className="whitespace-pre-wrap font-display text-lg font-semibold">{question.prompt}</h2>
        <ul className="mt-3 space-y-2 text-sm">
            {options.map((option) => <li key={option} className={'whitespace-pre-wrap rounded-md px-3 py-2 ' +
                (option === question.correct ? 'bg-mist text-pine' : option === question.selected ? 'bg-red-50 text-red-900' : '')}>
                <strong>{option}.</strong> {question.options[option]}
                {option === question.correct && <span className="ml-2 font-semibold">Đáp án đúng</span>}
                {option === question.selected && <span className="ml-2 font-semibold">Bạn chọn</span>}
            </li>)}
        </ul>
        {question.selected === null && <p className="mt-3 text-sm text-muted">Bạn bỏ trống câu này.</p>}
        {question.was_correct_at_submission !== undefined && <p className="mt-3 text-sm text-muted">
            Lúc nộp, câu này được chấm {question.was_correct_at_submission ? 'đúng' : 'sai'}. Kết quả đã được cập nhật theo đính chính.
        </p>}
        {question.explanation && <p className="mt-3 whitespace-pre-wrap text-sm"><strong>Lời giải</strong> · {question.explanation}</p>}
        {question.reference && <p className="mt-2 whitespace-pre-wrap text-sm text-muted"><strong>Nguồn</strong> · {question.reference}</p>}
    </article>;
}
