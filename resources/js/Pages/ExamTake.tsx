import { Link, router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { options, Shell } from '../components';
import { notify } from '../NotificationCenter';
import type { Attempt, ExamQuestion, Letter } from '../examTypes';

type Change = { question_id: number; selected_option: Letter | null } | { question_id: number; marked: boolean };

function formatTime(seconds: number) {
    return String(Math.floor(seconds / 60)).padStart(2, '0') + ':' + String(seconds % 60).padStart(2, '0');
}

export default function ExamTake({ attempt, questions }: {
    attempt: Attempt & { remaining_seconds: number | null; marked: number[] };
    questions: ExamQuestion[];
}) {
    const [position, setPosition] = useState(0);
    const [answers, setAnswers] = useState<Record<number, Letter | null>>(
        () => Object.fromEntries(questions.map((question) => [question.id, question.selected])),
    );
    const [marked, setMarked] = useState(attempt.marked);
    const [seconds, setSeconds] = useState(attempt.remaining_seconds);
    const [saveState, setSaveState] = useState<'saved' | 'saving' | 'error'>('saved');
    const [submitting, setSubmitting] = useState(false);
    const [submitError, setSubmitError] = useState(false);
    const deadline = useRef(attempt.remaining_seconds === null ? null : Date.now() + attempt.remaining_seconds * 1000);
    const pending = useRef(new Map<string, Change>());
    const failed = useRef(new Set<string>());
    const writes = useRef(Promise.resolve());
    const sending = useRef(false);
    const questionHeading = useRef<HTMLHeadingElement>(null);
    const started = useRef(false);
    const baseUrl = '/exam-attempts/' + attempt.id;
    const question = questions[position];
    const selected = answers[question.id];
    const flagged = marked.includes(question.position);
    const answered = Object.values(answers).filter((answer) => answer !== null).length;

    const submit = useCallback((expired: boolean) => {
        if (sending.current) return;
        sending.current = true;
        setSubmitting(true);
        setSubmitError(false);

        void writes.current.then(() => {
            if (!expired && pending.current.size > 0 && (deadline.current === null || Date.now() < deadline.current)) {
                setSaveState('error');
                notify('warning', 'Còn lựa chọn chưa lưu. Hãy thử lưu lại trước khi nộp bài.');
                sending.current = false;
                setSubmitting(false);
                return;
            }

            router.post(baseUrl + '/submit', {}, {
                onError: () => setSubmitError(true),
                onFinish: () => {
                    sending.current = false;
                    setSubmitting(false);
                },
            });
        });
    }, [baseUrl]);

    useEffect(() => {
        if (deadline.current === null) return;
        const tick = () => {
            const remaining = Math.max(0, Math.ceil(((deadline.current ?? 0) - Date.now()) / 1000));
            setSeconds(remaining);
            if (remaining === 0 && !started.current) {
                started.current = true;
                submit(true);
            }
        };
        const timer = window.setInterval(tick, 250);
        tick();

        return () => window.clearInterval(timer);
    }, [submit]);

    useEffect(() => {
        const warn = (event: BeforeUnloadEvent) => {
            if (pending.current.size > 0) event.preventDefault();
        };
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, []);

    function save(change: Change) {
        const key = change.question_id + (('marked' in change) ? ':marked' : ':option');
        pending.current.set(key, change);
        failed.current.delete(key);
        setSaveState(failed.current.size ? 'error' : 'saving');
        writes.current = writes.current.then(async () => {
            if (pending.current.get(key) !== change) return;
            try {
                const token = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.slice('XSRF-TOKEN='.length);
                const response = await fetch(baseUrl + '/answer', {
                    method: 'PATCH',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': token ? decodeURIComponent(token) : '',
                    },
                    body: JSON.stringify(change),
                    signal: AbortSignal.timeout(10000),
                });
                if (response.status === 409) {
                    pending.current.clear();
                    failed.current.clear();
                    router.reload();
                    return;
                }
                if (!response.ok) throw new Error('Save failed');
                if (pending.current.get(key) === change) pending.current.delete(key);
                setSaveState(failed.current.size ? 'error' : pending.current.size === 0 ? 'saved' : 'saving');
            } catch {
                if (pending.current.get(key) === change) {
                    failed.current.add(key);
                    setSaveState('error');
                    notify('error', 'Chưa lưu được lựa chọn. Hãy kiểm tra kết nối và thử lại.');
                }
            }
        });
    }

    function choose(option: Letter | null) {
        setAnswers((previous) => ({ ...previous, [question.id]: option }));
        save({ question_id: question.id, selected_option: option });
    }

    function navigate(index: number) {
        setPosition(index);
        questionHeading.current?.focus({ preventScroll: true });
        questionHeading.current?.scrollIntoView({ block: 'nearest' });
    }

    const locked = submitting || seconds === 0;

    return <Shell title={attempt.title} actions={<Link className="button" href="/exams">Danh sách đề</Link>}>
        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_19rem]">
            <section className="panel space-y-5 p-5 sm:p-7">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm font-semibold text-pine">Câu {question.position}/{questions.length} · {question.topic}</p>
                    <button type="button" className="button" aria-pressed={flagged} disabled={locked} onClick={() => {
                        setMarked((previous) => flagged ? previous.filter((entry) => entry !== question.position) : [...previous, question.position]);
                        save({ question_id: question.id, marked: !flagged });
                    }}>{flagged ? 'Bỏ đánh dấu' : 'Đánh dấu xem lại'}</button>
                </div>
                <h2 ref={questionHeading} tabIndex={-1} className="whitespace-pre-wrap font-display text-xl leading-relaxed font-semibold">{question.prompt}</h2>
                <fieldset className="space-y-3" disabled={locked}>
                    <legend className="sr-only">Chọn một đáp án</legend>
                    {options.map((option) => <label key={option} className={'flex cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm leading-relaxed ' +
                        (selected === option ? 'border-pine bg-mist' : 'border-line hover:border-pine/50')}>
                        <input className="mt-1" type="radio" name={'question-' + question.id} checked={selected === option} onChange={() => choose(option)} />
                        <span className="whitespace-pre-wrap"><strong>{option}.</strong> {question.options[option]}</span>
                    </label>)}
                </fieldset>
                {selected && <button type="button" disabled={locked} className="text-sm font-semibold text-pine underline disabled:opacity-50" onClick={() => choose(null)}>Xóa lựa chọn</button>}
                <div className="flex justify-between gap-3 border-t border-line pt-4">
                    <button className="button" type="button" disabled={position === 0} onClick={() => navigate(position - 1)}>Câu trước</button>
                    <button className="button" type="button" disabled={position === questions.length - 1} onClick={() => navigate(position + 1)}>Câu sau</button>
                </div>
            </section>

            <aside className="panel space-y-4 p-5 lg:sticky lg:top-4">
                <div className="flex items-center justify-between gap-3">
                    <h2 className="font-display text-lg font-semibold">Tiến độ</h2>
                    {seconds !== null && <span role="timer" aria-label="Thời gian còn lại" className={'font-mono text-lg font-semibold ' + (seconds <= 60 ? 'text-red-800' : 'text-pine')}>{formatTime(seconds)}</span>}
                </div>
                <p className="text-sm text-muted">Đã trả lời {answered}/{questions.length} câu</p>
                <div className="grid grid-cols-5 gap-2" aria-label="Chuyển câu">
                    {questions.map((entry, i) => {
                        const flag = marked.includes(entry.position);
                        const complete = answers[entry.id] !== null;
                        return <button key={entry.id} type="button" onClick={() => navigate(i)}
                            aria-current={position === i ? 'step' : undefined}
                            aria-label={'Câu ' + entry.position + (complete ? ', đã trả lời' : ', chưa trả lời') + (flag ? ', cần xem lại' : '')}
                            className={'relative min-h-9 rounded-md border text-sm font-semibold ' + (position === i ? 'border-pine ring-1 ring-pine' : 'border-line') +
                                (complete ? ' bg-mist text-pine' : ' bg-white text-muted')}>
                            {entry.position}
                            {flag && <span aria-hidden="true" className="absolute top-0.5 right-0.5 h-1.5 w-1.5 rounded-full bg-amber-600" />}
                        </button>;
                    })}
                </div>
                <div className="text-sm" aria-live="polite">
                    {saveState === 'saved' && <p className="text-muted">Đã lưu tiến độ</p>}
                    {saveState === 'saving' && <p className="text-muted">Đang lưu…</p>}
                    {saveState === 'error' && <>
                        <p className="text-red-800">Một số thay đổi chưa được lưu.</p>
                        <button type="button" disabled={locked} className="text-pine underline" onClick={() => Array.from(pending.current.values()).forEach(save)}>Thử lưu lại</button>
                    </>}
                    {submitError && <p className="text-red-800">Chưa nộp được bài. Hãy thử lại.</p>}
                </div>
                <button className="button button-primary w-full" type="button" disabled={submitting} onClick={() => {
                    if (seconds === 0 || window.confirm(questions.length > answered
                        ? 'Bạn còn ' + (questions.length - answered) + ' câu bỏ trống. Nộp bài bây giờ?'
                        : 'Nộp bài và xem kết quả?')) submit(seconds === 0);
                }}>{submitting ? 'Đang nộp…' : seconds === 0 ? 'Xem kết quả' : 'Nộp bài'}</button>
            </aside>
        </div>
    </Shell>;
}
