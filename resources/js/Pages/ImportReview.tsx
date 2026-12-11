import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ErrorText, options, Pagination, QuestionFields, questionInput, Shell } from '../components';
import type { PageList, QuestionInput, Topic } from '../components';

type Item = {
    id: number;
    source_number: string;
    topic_id: number | null;
    topic_match: string | null;
    candidate: Omit<Partial<QuestionInput>, 'status' | 'topic_id'> & { unassigned?: string[] };
    issues: string[];
    status: 'pending' | 'accepted' | 'skipped';
};
type Errors = Record<string, string>;
type Action = 'ready' | 'unanswered' | 'draft' | 'skip';
type Props = {
    document: { id: number; name: string; archived_at: string | null };
    topics: Topic[];
    items: PageList<Item>;
    reviewErrors: Record<string, Errors>;
    hasPending: boolean;
};

function ReviewPage({ document, topics, items, reviewErrors, hasPending }: Props) {
    const { errors } = usePage<{ errors: Errors }>().props;
    const [edits, setEdits] = useState<Record<number, QuestionInput>>({});
    const [excluded, setExcluded] = useState<number[]>([]);
    const [commonTopic, setCommonTopic] = useState('');
    const [commonAnswer, setCommonAnswer] = useState('');
    const [busy, setBusy] = useState(false);
    const [individual, setIndividual] = useState<number | null>(null);
    const pending = items.data.filter((item) => item.status === 'pending');
    const selected = pending.filter((item) => !excluded.includes(item.id));
    const active = !document.archived_at;

    function values(item: Item) {
        const { unassigned: _unassigned, ...candidate } = item.candidate;
        return edits[item.id] ?? questionInput({ ...candidate, topic_id: item.topic_id });
    }

    function applyCommon() {
        setEdits((previous) => ({
            ...previous,
            ...Object.fromEntries(selected.map((item) => [item.id, {
                ...values(item),
                ...(commonTopic && { topic_id: commonTopic }),
                ...(commonAnswer && { correct_option: commonAnswer }),
            }])),
        }));
        setCommonTopic('');
        setCommonAnswer('');
    }

    function submit(action: Action, item?: Item) {
        const target = item ? [item] : selected;
        if (action === 'skip' && !window.confirm('Bỏ qua ' + target.length + ' câu đã chọn?')) return;

        setBusy(true);
        setIndividual(item?.id ?? null);
        const config = { preserveScroll: true, onFinish: () => setBusy(false) };
        const url = '/imports/' + document.id;

        if (item) {
            router.patch(url + '/items/' + item.id, { ...values(item), action }, config);
            return;
        }
        router.post(url + '/bulk', {
            action,
            page: items.current_page,
            items: target.map((entry) => ({ id: entry.id, data: values(entry) })),
        }, config);
    }

    return <Shell title="Duyệt câu hỏi từ tài liệu" actions={<>
        {active && hasPending && <Link className="button" href={'/imports/' + document.id + '/reread'}
            onBefore={() => Object.keys(edits).length === 0 || window.confirm('Mở bản đọc lại sẽ rời trang. Bạn có muốn bỏ các chỉnh sửa chưa lưu?')}>
            Đọc lại tài liệu
        </Link>}
        <Link className="button" href="/imports">Về danh sách tài liệu</Link>
    </>}>
        <p className="mb-5 break-all text-sm text-muted">{document.name}</p>
        <ErrorText message={errors?.document || errors?.items || errors?.page} />
        {!active && <p className="mb-4 text-sm text-muted">Tài liệu đã lưu trữ. Khôi phục tài liệu để tiếp tục duyệt.</p>}
        {!topics.length && active && <Link href="/topics" className="mb-5 block text-sm font-semibold text-pine underline">Thêm chủ đề để lưu câu</Link>}
        <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_17rem]">
            {active && pending.length > 0 && <aside className="panel order-first space-y-3 p-4 lg:order-last lg:sticky lg:top-4">
                <h2 className="font-display text-lg font-semibold">Thao tác chung</h2>
                <p className="text-sm text-muted" aria-live="polite">Đã chọn {selected.length}/{pending.length} câu chờ trên trang</p>
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={selected.length === pending.length} onChange={(event) => setExcluded(event.target.checked ? [] : pending.map((item) => item.id))} />
                    Chọn tất cả câu chờ
                </label>
                <label className="label">Chủ đề chung
                    <select className="control" value={commonTopic} onChange={(event) => setCommonTopic(event.target.value)}>
                        <option value="">Giữ nguyên từng câu</option>
                        {topics.map((topic) => <option key={topic.id} value={topic.id}>{topic.name}</option>)}
                    </select>
                </label>
                <label className="label">Đáp án đúng chung
                    <select className="control" value={commonAnswer} onChange={(event) => setCommonAnswer(event.target.value)}>
                        <option value="">Giữ nguyên từng câu</option>
                        {options.map((option) => <option key={option}>{option}</option>)}
                    </select>
                </label>
                <button type="button" className="button w-full" disabled={busy || !selected.length || (!commonTopic && !commonAnswer)} onClick={applyCommon}>Áp dụng vào các câu đã chọn</button>
                <div className="grid gap-2 border-t border-line pt-3">
                    <button className="button button-primary" disabled={busy || !selected.length || !topics.length} onClick={() => submit('ready')}>Lưu câu sẵn sàng</button>
                    <button className="button" disabled={busy || !selected.length || !topics.length} onClick={() => submit('unanswered')}>Lưu chưa có đáp án</button>
                    <button className="button" disabled={busy || !selected.length || !topics.length} onClick={() => submit('draft')}>Lưu nháp</button>
                    <button className="button" disabled={busy || !selected.length} onClick={() => submit('skip')}>Bỏ qua</button>
                </div>
            </aside>}
            <div className="min-w-0 space-y-4">
                <Pagination page={items} position="top" />
                {items.data.map((item) => {
                    const editable = item.status === 'pending' && active;
                    const data = values(item);
                    const rowErrors = { ...(reviewErrors[item.id] ?? {}), ...(individual === item.id ? errors : {}) };
                    return <article key={item.id} className="panel p-5 sm:p-6">
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-display text-lg font-semibold">Câu {item.source_number} trong tài liệu</h2>
                            {editable && <label className="flex items-center gap-2 text-sm">
                                <input aria-label={'Chọn câu ' + item.source_number} type="checkbox" checked={!excluded.includes(item.id)}
                                    onChange={(event) => setExcluded((previous) => event.target.checked ? previous.filter((id) => id !== item.id) : [...previous, item.id])} />
                                Chọn
                            </label>}
                        </div>
                        {editable ? <>
                            {item.topic_match && String(item.topic_id) === data.topic_id && <p className="mb-3 text-sm text-pine">Chủ đề nhận diện từ {item.topic_match}</p>}
                            {item.issues.length > 0 && <ul className="mb-4 list-disc rounded-lg bg-amber-50 py-3 pr-4 pl-8 text-sm text-amber-950">
                                {item.issues.map((issue) => <li key={issue}>{issue}</li>)}
                            </ul>}
                            {item.candidate.unassigned?.length ? <div className="mb-4 text-sm">
                                <p className="font-semibold">Các đoạn chưa xác định được nhãn</p>
                                <ul className="mt-1 list-disc pl-5">{item.candidate.unassigned.map((text, index) => <li key={index}>{text}</li>)}</ul>
                            </div> : null}
                            <form onSubmit={(event) => { event.preventDefault(); submit('ready', item); }}>
                                <QuestionFields topics={topics} form={{
                                    data, errors: rowErrors,
                                    setData: (key, value) => setEdits((previous) => ({ ...previous, [item.id]: { ...data, [key]: value } })),
                                }} />
                                <ErrorText message={rowErrors.action || rowErrors.document} />
                                <div className="mt-5 flex flex-wrap gap-2">
                                    <button className="button button-primary" disabled={busy || !topics.length}>Lưu câu sẵn sàng</button>
                                    <button type="button" className="button" disabled={busy || !topics.length} onClick={() => submit('unanswered', item)}>Lưu chưa có đáp án</button>
                                    <button type="button" className="button" disabled={busy || !topics.length} onClick={() => submit('draft', item)}>Lưu nháp</button>
                                    <button type="button" className="button" disabled={busy} onClick={() => submit('skip', item)}>Bỏ qua</button>
                                </div>
                            </form>
                        </> : <p className="text-sm text-pine">
                            {item.status === 'accepted' ? 'Đã lưu vào ngân hàng' : item.status === 'skipped' ? 'Đã bỏ qua' : 'Chờ duyệt'} · {item.candidate.prompt}
                        </p>}
                    </article>;
                })}
                <Pagination page={items} />
            </div>
        </div>
    </Shell>;
}

export default function ImportReview(props: Props) {
    return <ReviewPage key={props.document.id + ':' + props.items.current_page} {...props} />;
}
