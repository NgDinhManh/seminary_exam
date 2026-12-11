import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ExamQuestionCard from '../ExamQuestionCard';
import { ErrorText, Pagination, Shell } from '../components';
import type { PageList } from '../components';
import type { Attempt, ExamQuestion, Letter } from '../examTypes';

type GradedQuestion = ExamQuestion & { correct: Letter; explanation: string | null; reference: string | null };
type Status = 'correct' | 'incorrect' | 'blank';
type Summary = Record<Status | 'total', number> & { topics: { topic: string; correct: number; total: number }[] };
const labels = { correct: 'Câu trả lời đúng', incorrect: 'Câu trả lời sai', blank: 'Câu chưa trả lời' } as const;
const statuses = ['correct', 'incorrect', 'blank'] as const;

export default function ExamResult({ attempt, questions, summary, filters }: {
    attempt: Attempt & { original_score: number; can_review: boolean };
    questions: PageList<GradedQuestion>;
    summary: Summary;
    filters: Status[];
}) {
    const [selected, setSelected] = useState(filters);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { correct, incorrect, blank, total } = summary;
    const attemptUrl = '/exam-attempts/' + attempt.id;

    function apply(status: Status[]) {
        setSelected(status);
        router.get(attemptUrl, status.length ? { status } : {}, { preserveScroll: true });
    }

    return <Shell title="Kết quả làm bài" actions={<>
        <Link className="button" href="/exams">Danh sách đề</Link>
        <Link className="button" href={'/exams/' + attempt.exam_id}>Chi tiết đề</Link>
        {attempt.can_review && <Link className="button" as="button" method="post" href={'/exams/' + attempt.exam_id + '/retry'}>Làm lại cùng đề</Link>}
    </>}>
        <ErrorText message={errors?.review} />
        <section className="panel mb-5 p-5 sm:p-7">
            <h2 className="font-display text-xl font-semibold">{attempt.title}</h2>
            <p className="mt-2 text-3xl font-semibold text-pine">{correct}/{total} <span className="text-base text-muted">({total ? Math.round(100 * correct / total) : 0}%)</span></p>
            <p className="mt-3 text-sm text-muted">{correct} đúng · {incorrect} sai · {blank} bỏ trống</p>
            {attempt.original_score !== correct && <p className="mt-2 text-sm text-muted">Điểm lúc nộp: {attempt.original_score}/{total}. Điểm hiện tại đã tính theo đáp án đính chính.</p>}
            <ul className="mt-4 flex flex-wrap gap-2">
                {summary.topics.map((entry) => <li key={entry.topic} className="rounded-md bg-mist px-3 py-2 text-sm">{entry.topic}: {entry.correct}/{entry.total}</li>)}
            </ul>
            {attempt.can_review && <div className="mt-4 flex flex-wrap gap-2">
                {incorrect > 0 && <Link className="button button-primary" as="button" method="post" href={attemptUrl + '/mistakes'}>Ôn lại câu sai</Link>}
                {blank > 0 && <Link className="button" as="button" method="post" href={attemptUrl + '/mistakes'} data={{ kind: 'blank' }}>Ôn câu bỏ trống</Link>}
                {incorrect > 0 && blank > 0 && <Link className="button" as="button" method="post" href={attemptUrl + '/mistakes'} data={{ kind: 'both' }}>Ôn cả hai nhóm</Link>}
            </div>}
        </section>
        <form className="panel mb-4 flex flex-wrap items-center gap-4 p-4" onSubmit={(event) => { event.preventDefault(); apply(selected); }}>
            {statuses.map((status) => <label key={status} className="flex items-center gap-2 text-sm font-medium">
                <input type="checkbox" checked={selected.includes(status)} onChange={(event) =>
                    setSelected(event.target.checked ? [...selected, status] : selected.filter((entry) => entry !== status))
                } />
                {labels[status]} ({summary[status]})
            </label>)}
            <button className="button">Lọc</button>
            {filters.length > 0 && <button type="button" className="button" onClick={() => apply([])}>Xóa bộ lọc</button>}
        </form>
        <Pagination page={questions} position="top" />
        {questions.data.length === 0 && <p className="panel p-5 text-sm text-muted">Không có câu nào phù hợp với bộ lọc.</p>}
        <div className="space-y-4">
            {questions.data.map((question) => <ExamQuestionCard key={question.id} question={question} />)}
        </div>
        <Pagination page={questions} />
    </Shell>;
}
