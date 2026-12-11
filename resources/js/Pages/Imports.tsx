import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ErrorText, Pagination, Shell } from '../components';
import type { PageList, Topic } from '../components';
import ImportDeletionButton from '../ImportDeletionButton';
import ImportRecallButton from '../ImportRecallButton';

type Document = {
    id: number;
    name: string;
    format: 'docx' | 'pdf';
    created_at: string | null;
    archived_at: string | null;
    total: number | null;
    accepted: number | null;
    pending: number | null;
    first_pending_position: number | null;
    skipped: number | null;
};
type Filters = { search: string; status: string };

const menuItem = 'block w-full rounded-md px-3 py-2 text-left text-sm font-medium hover:bg-mist';

function DocumentRow({ document, checked, onCheck }: { document: Document; checked: boolean; onCheck: (checked: boolean) => void }) {
    const url = '/imports/' + document.id;
    const pendingPage = document.first_pending_position ? Math.ceil(document.first_pending_position / 10) : 1;
    const reviewUrl = pendingPage > 1 && !document.archived_at ? url + '?page=' + pendingPage : url;
    const [busy, setBusy] = useState(false);

    function toggleArchive() {
        setBusy(true);
        router.patch(url + '/archive', { archived: !document.archived_at }, { preserveScroll: true, onFinish: () => setBusy(false) });
    }

    return <article className="flex items-center gap-3 py-4">
        <input type="checkbox" checked={checked} aria-label={'Chọn tài liệu ' + document.name} onChange={(event) => onCheck(event.target.checked)} />
        <div className="min-w-0 flex-1">
            <Link href={url} className="break-all font-semibold text-pine hover:underline">{document.name}</Link>
            <p className="mt-1 text-xs text-muted">
                {document.format === 'pdf' ? 'PDF' : 'Word'}{document.created_at && ' · Ngày nhập ' + document.created_at.slice(0, 10).split('-').reverse().join('/')}
            </p>
            <p className="mt-2 text-sm text-muted">{document.total ?? 0} câu · {document.accepted ?? 0} đã lưu · {document.pending ?? 0} chờ duyệt · {document.skipped ?? 0} bỏ qua</p>
        </div>
        <details data-dropdown="actions" name="import-actions" className="relative shrink-0">
            <summary className="button cursor-pointer list-none [&::-webkit-details-marker]:hidden" aria-label={'Thao tác cho ' + document.name}>
                Thao tác <span aria-hidden="true">▾</span>
            </summary>
            <div className="panel absolute right-0 z-40 mt-2 w-56 p-1 shadow-md">
                <Link href={reviewUrl} className={menuItem}>{!document.archived_at && document.pending ? 'Tiếp tục duyệt' : 'Xem lô nhập'}</Link>
                <a href={url + '/download'} className={menuItem}>Tải tệp nguồn</a>
                {!document.archived_at && Boolean(document.pending) && <Link href={url + '/reread'} className={menuItem}>Đọc lại</Link>}
                <button type="button" className={menuItem} disabled={busy} onClick={toggleArchive}>{document.archived_at ? 'Khôi phục' : 'Lưu trữ'}</button>
                {Boolean(document.accepted) && <ImportRecallButton documentId={document.id} className={menuItem + ' text-red-800'} />}
                <ImportDeletionButton ids={[document.id]} className={menuItem + ' text-red-800'} />
            </div>
        </details>
    </article>;
}

export default function Imports({ topics, documents, filters }: { topics: Topic[]; documents: PageList<Document>; filters: Filters }) {
    const form = useForm<{ document: File | null; topic_id: string; pdf_ignore_lines: string }>({ document: null, topic_id: '', pdf_ignore_lines: '' });
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [selected, setSelected] = useState<number[]>([]);
    const pageIds = documents.data.map((document) => document.id);
    const visibleSelection = selected.filter((id) => pageIds.includes(id));
    const allSelected = pageIds.length > 0 && visibleSelection.length === pageIds.length;

    return <Shell title="Nhập câu hỏi từ tài liệu">
        <div className="grid items-start gap-5 lg:grid-cols-[minmax(16rem,1fr)_minmax(0,1.7fr)]">
            <form className="panel space-y-5 p-5 sm:p-7" onSubmit={(event) => {
                event.preventDefault();
                form.post('/imports', { forceFormData: true });
            }}>
                <label className="label">Tệp Word hoặc PDF
                    <input className="control file:mr-3 file:rounded-md file:border-0 file:bg-mist file:px-3 file:py-1 file:text-pine" type="file" accept=".docx,.pdf" required onChange={(event) => form.setData('document', event.target.files?.[0] ?? null)} />
                    <ErrorText message={form.errors.document} />
                </label>
                <p className="text-sm text-muted">Chọn tệp .docx hoặc PDF có thể bôi chọn và sao chép văn bản. Đối chiếu các câu và đáp án với tệp nguồn khi duyệt.</p>
                {form.data.document?.name.toLowerCase().endsWith('.pdf') && <label className="label">Bỏ qua dòng đầu/chân trang (tùy chọn)
                    <textarea className="control" rows={2} maxLength={2000} placeholder="Mỗi dòng một mẫu" value={form.data.pdf_ignore_lines}
                        onChange={(event) => form.setData('pdf_ignore_lines', event.target.value)} />
                    <ErrorText message={form.errors.pdf_ignore_lines} />
                </label>}
                <label className="label">Chủ đề mặc định
                    <select className="control" value={form.data.topic_id} onChange={(event) => form.setData('topic_id', event.target.value)}>
                        <option value="">Chọn khi duyệt câu</option>
                        {topics.map((topic) => <option key={topic.id} value={topic.id}>{topic.name}</option>)}
                    </select>
                    <ErrorText message={form.errors.topic_id} />
                </label>
                <button className="button button-primary" disabled={form.processing || !form.data.document}>
                    {form.processing ? 'Đang đọc tài liệu…' : 'Đọc và xem trước'}
                </button>
            </form>
            <section className="panel p-5 sm:p-7">
                <h2 className="mb-4 font-display text-xl font-semibold">Tài liệu đã nhập</h2>
                <form className="mb-3 grid items-end gap-3 sm:grid-cols-[1fr_auto_auto]" onSubmit={(event) => {
                    event.preventDefault();
                    setSelected([]);
                    router.get('/imports', { search, status }, { preserveScroll: true, preserveState: true });
                }}>
                    <label className="label">Tên file
                        <input className="control" maxLength={150} value={search} onChange={(event) => setSearch(event.target.value)} />
                    </label>
                    <label className="label">Trạng thái
                        <select className="control" value={status} onChange={(event) => setStatus(event.target.value)}>
                            <option value="active">Đang sử dụng</option>
                            <option value="pending">Còn chờ duyệt</option>
                            <option value="archived">Đã lưu trữ</option>
                        </select>
                    </label>
                    <button className="button button-primary">Lọc</button>
                </form>
                <ErrorText message={errors?.document} />
                {documents.data.length === 0 && <p className="py-3 text-sm text-muted">Chưa có tài liệu phù hợp.</p>}
                {pageIds.length > 0 && <div className="mb-3 flex flex-wrap items-center gap-3 border-b border-line pb-3 text-sm">
                    <label className="flex items-center gap-2 font-semibold">
                        <input type="checkbox" checked={allSelected}
                            ref={(input) => { if (input) input.indeterminate = visibleSelection.length > 0 && !allSelected; }}
                            onChange={(event) => setSelected(event.target.checked ? pageIds : [])} />
                        Chọn cả trang
                    </label>
                    <span className="text-muted" aria-live="polite">Đã chọn {visibleSelection.length}/{pageIds.length} tài liệu</span>
                    {visibleSelection.length > 0 && <ImportDeletionButton ids={visibleSelection} className="button text-red-800" onDeleted={() => setSelected([])} />}
                </div>}
                <Pagination page={documents} position="top" />
                <div className="divide-y divide-line">
                    {documents.data.map((document) => <DocumentRow key={document.id} document={document}
                        checked={visibleSelection.includes(document.id)}
                        onCheck={(checked) => setSelected((previous) => checked ? [...previous, document.id] : previous.filter((id) => id !== document.id))} />)}
                </div>
                <Pagination page={documents} />
            </section>
        </div>
    </Shell>;
}
