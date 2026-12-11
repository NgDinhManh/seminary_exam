import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Pagination, Shell, statuses } from '../components';
import type { PageList, Topic } from '../components';
import ImportRecallButton from '../ImportRecallButton';
import QuestionSourceFilter from '../QuestionSourceFilter';
import { QuestionDeletionButton } from './QuestionDeletion';
import type { QuestionSource } from '../QuestionSourceFilter';

type Filters = { topic?: string; status?: string; search?: string; document_id?: string | number };
type Row = { id: number; status: keyof typeof statusColors; topic_name: string; prompt: string; correct_option: string | null };
type StatusAction = 'draft' | 'ready' | 'archive' | 'restore';

const statusColors = {
    draft: 'bg-amber-50 text-amber-900',
    ready: 'bg-mist text-pine',
    unanswered: 'bg-sky-50 text-sky-800',
    archived: 'bg-slate-100 text-slate-700',
};
const statusActions = {
    draft: 'Chuyển sang Bản nháp',
    ready: 'Chuyển sang Sẵn sàng',
    archive: 'Lưu trữ',
    restore: 'Khôi phục',
};
const menuItem = 'block w-full rounded-md px-3 py-2 text-left text-sm font-medium hover:bg-mist';

export default function Questions({ topics, questions, filters, sources }: {
    topics: Topic[]; questions: PageList<Row>; filters: Filters; sources: QuestionSource[];
}) {
    const [topic, setTopic] = useState(filters.topic ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [search, setSearch] = useState(filters.search ?? '');
    const appliedDocumentId = Number(filters.document_id) || null;
    const [documentId, setDocumentId] = useState(appliedDocumentId);
    const [selected, setSelected] = useState<number[]>([]);
    const [batchStatus, setBatchStatus] = useState<StatusAction | ''>('');
    const [busy, setBusy] = useState(false);
    const pageIds = questions.data.map((question) => question.id);
    const selectedIds = selected.filter((id) => pageIds.includes(id));
    const allSelected = pageIds.length > 0 && selectedIds.length === pageIds.length;

    function changeStatus(ids: number[], action: StatusAction) {
        if (action === 'archive' && !window.confirm('Lưu trữ ' + ids.length + ' câu đã chọn?')) return;
        setBusy(true);
        router.patch('/questions/status', { ids, status: action }, {
            preserveScroll: true,
            onSuccess: () => { setSelected([]); setBatchStatus(''); },
            onFinish: () => setBusy(false),
        });
    }

    return <Shell title="Ngân hàng câu hỏi" actions={<>
        <Link href="/imports" className="button">Nhập tài liệu</Link>
        <Link href="/questions/create" className="button button-primary">Thêm câu hỏi</Link>
    </>}>
        <form className="panel mb-5 grid items-end gap-4 p-4 sm:grid-cols-2 lg:grid-cols-[repeat(2,minmax(0,1fr))_auto]" onSubmit={(event) => {
            event.preventDefault();
            setSelected([]);
            router.get('/questions', { topic, status, search, ...(documentId && { document_id: documentId }) }, { preserveState: true, preserveScroll: true });
        }}>
            <label className="label">Chủ đề
                <select className="control" value={topic} onChange={(event) => setTopic(event.target.value)}>
                    <option value="">Tất cả chủ đề</option>
                    {topics.map((entry) => <option key={entry.id} value={entry.id}>{entry.name}</option>)}
                </select>
            </label>
            <label className="label">Trạng thái
                <select className="control" value={status} onChange={(event) => setStatus(event.target.value)}>
                    <option value="">Tất cả trạng thái</option>
                    {Object.entries(statuses).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </select>
            </label>
            <label className="label">Tìm câu hỏi
                <input className="control" value={search} maxLength={150} onChange={(event) => setSearch(event.target.value)} />
            </label>
            <QuestionSourceFilter sources={sources} selectedId={documentId} onChange={setDocumentId} />
            <button className="button button-primary sm:justify-self-start lg:col-start-3 lg:row-start-1 lg:justify-self-stretch">Lọc câu hỏi</button>
        </form>
        {appliedDocumentId && <div className="mb-4 flex justify-end">
            <ImportRecallButton documentId={appliedDocumentId} className="button text-red-800" onRecalled={() => setSelected([])} />
        </div>}
        {pageIds.length > 0 && <section className="panel mb-4 flex flex-wrap items-center gap-3 p-4" aria-label="Quản lý danh sách">
            <label className="flex items-center gap-2 text-sm font-semibold">
                <input type="checkbox" checked={allSelected}
                    ref={(input) => { if (input) input.indeterminate = selectedIds.length > 0 && !allSelected; }}
                    onChange={(event) => setSelected(event.target.checked ? pageIds : [])} />
                Chọn cả trang
            </label>
            <span className="text-sm text-muted" aria-live="polite">Đã chọn {selectedIds.length}/{pageIds.length} câu</span>
            <label className="label">
                <span className="sr-only">Đổi trạng thái các câu đã chọn</span>
                <select className="control mt-0" value={batchStatus} onChange={(event) => setBatchStatus(event.target.value as StatusAction | '')}>
                    <option value="">Chuyển trạng thái…</option>
                    {Object.entries(statusActions).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </select>
            </label>
            <button type="button" className="button" disabled={busy || !batchStatus || !selectedIds.length}
                onClick={() => { if (batchStatus) changeStatus(selectedIds, batchStatus); }}>Áp dụng</button>
            <QuestionDeletionButton className="button text-red-800" disabled={busy || !selectedIds.length} ids={selectedIds} />
        </section>}
        <Pagination page={questions} position="top" />
        <section aria-label="Danh sách câu hỏi" className="panel divide-y divide-line">
            {questions.data.length === 0 && <div className="px-6 py-10 text-center text-sm text-muted">
                <p>Chưa có câu hỏi phù hợp.</p>
                {topics.length === 0 && <Link href="/topics" className="mt-3 inline-block font-semibold text-pine underline">Tạo chủ đề đầu tiên</Link>}
            </div>}
            {questions.data.map((question) => <article key={question.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <input type="checkbox" checked={selectedIds.includes(question.id)} aria-label={'Chọn câu: ' + question.prompt}
                    onChange={(event) => setSelected(event.target.checked ? [...selectedIds, question.id] : selectedIds.filter((id) => id !== question.id))} />
                <div className="min-w-0 flex-1">
                    <p className="mb-1 flex flex-wrap items-center gap-2 text-xs font-semibold text-pine">
                        {question.topic_name}
                        <span className={'rounded-full px-2 py-1 ' + statusColors[question.status]}>{statuses[question.status]}</span>
                    </p>
                    <Link href={'/questions/' + question.id + '/edit'} className="block break-words font-medium hover:underline">{question.prompt}</Link>
                </div>
                <details data-dropdown="actions" name="question-actions" className="relative">
                    <summary className="button cursor-pointer list-none [&::-webkit-details-marker]:hidden" aria-label={'Thao tác cho: ' + question.prompt}>
                        Thao tác <span aria-hidden="true">▾</span>
                    </summary>
                    <div className="panel absolute right-0 z-40 mt-2 w-56 p-1 shadow-md">
                        <Link href={'/questions/' + question.id + '/edit'} className={menuItem}>Sửa câu hỏi</Link>
                        <Link href={'/questions/' + question.id + '/correction'} className={menuItem}>{question.correct_option ? 'Đính chính đáp án' : 'Bổ sung đáp án'}</Link>
                        {question.status !== 'draft' && <button className={menuItem} disabled={busy} onClick={() => changeStatus([question.id], 'draft')}>{statusActions.draft}</button>}
                        {question.status !== 'ready' && <button className={menuItem} disabled={busy} onClick={() => changeStatus([question.id], 'ready')}>{statusActions.ready}</button>}
                        {question.status === 'archived'
                            ? <button className={menuItem} disabled={busy} onClick={() => changeStatus([question.id], 'restore')}>{statusActions.restore}</button>
                            : <button className={menuItem} disabled={busy} onClick={() => changeStatus([question.id], 'archive')}>{statusActions.archive}</button>}
                        <QuestionDeletionButton className={menuItem + ' text-red-800'} disabled={busy} ids={[question.id]} />
                    </div>
                </details>
            </article>)}
        </section>
        <Pagination page={questions} />
    </Shell>;
}
