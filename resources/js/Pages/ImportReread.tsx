import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { ErrorText, options, Pagination, Shell } from '../components';
import type { PageList, Topic } from '../components';

type Candidate = { prompt: string; option_a?: string; option_b?: string; option_c?: string; option_d?: string; correct_option?: string; unassigned?: string[] };
type Snapshot = { source_number: string; candidate: Candidate; issues: string[]; topic_id: number | null };
type Change = { id: number; before: Snapshot; after: Snapshot };

function SnapshotView({ title, item, topics }: { title: string; item: Snapshot; topics: Topic[] }) {
    return <div className="rounded-lg bg-paper p-4 text-sm">
        <h3 className="mb-2 font-bold text-pine">{title}</h3>
        <p className="font-medium">{item.candidate.prompt || 'Chưa có câu hỏi'}</p>
        <ul className="mt-2 space-y-1">{options.map((option) => {
            const key = ('option_' + option.toLowerCase()) as 'option_a' | 'option_b' | 'option_c' | 'option_d';
            return <li key={option}>{option}. {item.candidate[key] || '—'}</li>;
        })}</ul>
        <p className="mt-2">Đáp án đúng: {item.candidate.correct_option || 'Chưa xác định'}</p>
        <p>Chủ đề: {topics.find((topic) => topic.id === item.topic_id)?.name ?? 'Chưa chọn'}</p>
        {item.issues.length > 0 && <ul className="mt-2 list-disc space-y-1 pl-4 text-amber-900">{item.issues.map((issue) => <li key={issue}>{issue}</li>)}</ul>}
        {item.candidate.unassigned?.length ? <ul className="mt-2 list-disc pl-4">{item.candidate.unassigned.map((text, index) => <li key={index}>{text}</li>)}</ul> : null}
    </div>;
}

export default function ImportReread({ document, topics, changes, token, ignoredLines, settingsChanged }: {
    document: { id: number; name: string; format: 'docx' | 'pdf' };
    topics: Topic[];
    changes: PageList<Change> & { total: number };
    token: string;
    ignoredLines: string;
    settingsChanged: boolean;
}) {
    const form = useForm({ token, pdf_ignore_lines: ignoredLines });
    const [marginLines, setMarginLines] = useState(ignoredLines);
    const url = '/imports/' + document.id + '/reread';
    return <Shell title="Xem trước kết quả đọc lại" actions={<Link className="button" href={'/imports/' + document.id}>Về trang duyệt</Link>}>
        <div className="panel mb-4 p-5">
            <p className="break-all font-semibold">{document.name}</p>
            <p className="mt-2 text-sm text-muted">{changes.total ? changes.total + ' câu đang chờ sẽ được cập nhật. Các câu đã lưu hoặc đã bỏ qua được giữ nguyên.' : 'Không có thay đổi ở các câu đang chờ.'}</p>
            <ErrorText message={(form.errors as Record<string, string | undefined>).document || form.errors.token} />
            {document.format === 'pdf' && <form className="mt-4 space-y-2" onSubmit={(event) => {
                event.preventDefault();
                router.get(url, { pdf_ignore_lines: marginLines });
            }}>
                <label className="label">Bỏ qua dòng đầu/chân trang (mỗi dòng một mẫu)
                    <textarea className="control" rows={3} maxLength={2000} value={marginLines} onChange={(event) => setMarginLines(event.target.value)} />
                </label>
                <button className="button" disabled={form.processing}>Xem trước bộ lọc</button>
            </form>}
            {(changes.total > 0 || settingsChanged) && <button className="button button-primary mt-4" disabled={form.processing || marginLines !== ignoredLines} onClick={() => {
                if (window.confirm(changes.total ? 'Áp dụng kết quả đọc lại cho ' + changes.total + ' câu đang chờ?' : 'Lưu bộ lọc đầu/chân trang cho tài liệu này?')) {
                    form.transform(() => ({ token, pdf_ignore_lines: ignoredLines }));
                    form.patch(url);
                }
            }}>Áp dụng kết quả đọc lại</button>}
        </div>
        <Pagination page={changes} position="top" />
        <div className="space-y-4">
            {changes.data.map(({ id, before, after }) => <article key={id} className="panel p-4 sm:p-5">
                <h2 className="mb-3 font-display text-lg font-semibold">Câu {before.source_number} trong tài liệu</h2>
                <div className="grid gap-3 sm:grid-cols-2">
                    <SnapshotView title="Đang có trong lô" item={before} topics={topics} />
                    <SnapshotView title="Kết quả đọc lại" item={after} topics={topics} />
                </div>
            </article>)}
        </div>
        <Pagination page={changes} />
    </Shell>;
}
