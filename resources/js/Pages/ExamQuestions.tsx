import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import ExamQuestionCard from '../ExamQuestionCard';
import type { ExamQuestionContent } from '../ExamQuestionCard';
import type { Letter } from '../examTypes';
import { Pagination, Shell } from '../components';
import type { PageList } from '../components';

export default function ExamQuestions({ exam, questions, topics, filters, showAnswers }: {
    exam: { id: number; title: string };
    questions: PageList<ExamQuestionContent & { correct?: Letter | null; answer_url?: string }>;
    topics: string[];
    filters: { topic: string; search: string };
    showAnswers: boolean;
}) {
    const [topic, setTopic] = useState(filters.topic);
    const [search, setSearch] = useState(filters.search);

    return <Shell title="Các câu hỏi của đề" actions={
        <Link className="button" href={'/exams/' + exam.id}>Chi tiết đề</Link>
    }>
        <p className="mb-4 text-lg font-semibold text-pine">{exam.title}</p>
        <form className="panel mb-4 grid items-end gap-4 p-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)_auto]" onSubmit={(event) => {
            event.preventDefault();
            router.get('/exams/' + exam.id + '/questions', {
                ...(topic && { topic }),
                ...(search.trim() && { search: search.trim() }),
                ...(!showAnswers && { show_answers: 0 }),
            }, { preserveScroll: true });
        }}>
            <label className="label">Chủ đề
                <select className="control" value={topic} onChange={(event) => setTopic(event.target.value)}>
                    <option value="">Tất cả chủ đề</option>
                    {topics.map((name) => <option key={name}>{name}</option>)}
                </select>
            </label>
            <label className="label">Tìm câu hỏi
                <input className="control" type="search" maxLength={150} value={search} onChange={(event) => setSearch(event.target.value)} />
            </label>
            <button className="button button-primary">Lọc câu hỏi</button>
        </form>
        <label className="mb-4 inline-flex items-center gap-2 text-sm font-semibold">
            <input type="checkbox" checked={showAnswers} onChange={(event) => {
                router.get('/exams/' + exam.id + '/questions', {
                    ...(filters.topic && { topic: filters.topic }),
                    ...(filters.search && { search: filters.search }),
                    ...(questions.current_page > 1 && { page: questions.current_page }),
                    ...(!event.target.checked && { show_answers: 0 }),
                }, { preserveScroll: true, preserveState: true, replace: true });
            }} />
            Hiển thị đáp án
        </label>
        <Pagination page={questions} position="top" />
        {questions.data.length === 0 && <p className="panel p-5 text-sm text-muted">Không có câu hỏi phù hợp.</p>}
        <div className="space-y-4">
            {questions.data.map((question) => <div key={question.id} className="space-y-2">
                <ExamQuestionCard question={question} />
                {question.answer_url && <p className="px-2 text-sm text-muted">
                    Chưa có đáp án · <Link className="font-semibold text-pine underline" href={question.answer_url}>Bổ sung đáp án cho câu {question.position}</Link>
                </p>}
            </div>)}
        </div>
        <Pagination page={questions} />
    </Shell>;
}
