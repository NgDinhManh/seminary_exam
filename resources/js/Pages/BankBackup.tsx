import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { ErrorText } from '../components';
import { notify } from '../NotificationCenter';
import SettingsShell from '../SettingsShell';

type Conflict = { key: string; prompt: string; incoming: string | null; known: (string | null)[] };
type Preview = {
    token: string;
    topics: { index: number; name: string; target: string; matched: boolean; new: boolean; archived: boolean;
        count: number; duplicates: number; conflicts: Conflict[] }[];
};

export default function BankBackup() {
    const [file, setFile] = useState<File | null>(null);
    const [fileKey, setFileKey] = useState(0);
    const [preview, setPreview] = useState<Preview | null>(null);
    const [dirty, setDirty] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [separate, setSeparate] = useState<number[]>([]);
    const [keep, setKeep] = useState<string[]>([]);

    async function submit(apply: boolean) {
        if (!file || busy || (apply && (!preview || dirty))) return;
        setBusy(true);
        setError('');
        const body = new FormData();
        body.set('file', file);
        separate.forEach((index) => body.append('separate[]', String(index)));
        keep.forEach((key) => body.append('keep[]', key));
        if (apply && preview) body.set('token', preview.token);
        const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('XSRF-TOKEN='));
        try {
            const response = await fetch('/settings/bank/' + (apply ? 'import' : 'preview'), {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? '') },
                body,
            });
            if (response.status === 419) throw new Error('Phiên làm việc hết hạn. Hãy tải lại trang.');
            if (response.status === 413) throw new Error('Tệp vượt quá giới hạn tải lên của bản cài.');
            const result = await response.json();
            if (!response.ok) throw new Error(Object.values(result.errors ?? {}).flat().join(' ') || result.message);
            if (apply) {
                notify('success', 'Đã thêm ' + result.topics + ' chủ đề và ' + result.questions + ' câu hỏi.');
                setFile(null);
                setFileKey((key) => key + 1);
                setPreview(null);
                setSeparate([]);
                setKeep([]);
            } else {
                setPreview(result as Preview);
                setDirty(false);
            }
        } catch (cause) {
            const message = cause instanceof Error && !(cause instanceof SyntaxError) ? cause.message : 'Không xử lý được tệp. Hãy thử lại.';
            setError(message);
            notify('error', message);
            setDirty(true);
        } finally {
            setBusy(false);
        }
    }

    const added = preview?.topics.reduce((sum, topic) => sum + topic.count, 0) ?? 0;
    const created = preview?.topics.filter((topic) => topic.new).length ?? 0;
    const skipped = preview?.topics.reduce((sum, topic) => sum + topic.duplicates, 0) ?? 0;
    const conflicts = preview?.topics.reduce((sum, topic) => sum + topic.conflicts.length, 0) ?? 0;

    return <SettingsShell title="Sao lưu và chia sẻ ngân hàng câu hỏi">
        <div className="grid items-start gap-4 lg:grid-cols-[1fr_1.5fr]">
            <section className="panel space-y-4 p-5">
                <h2 className="font-display text-xl font-semibold">Xuất tệp sao lưu</h2>
                <p className="text-sm text-muted">Tệp JSON chứa chủ đề, câu hỏi và đáp án hiện hành, kể cả câu nháp, câu thiếu đáp án và câu lưu trữ.</p>
                <details open className="text-sm text-muted">
                    <summary className="cursor-pointer font-semibold text-pine">Hướng dẫn chia sẻ</summary>
                    <p className="mt-2">Tải tệp rồi gửi cho người bạn muốn chia sẻ. Người nhận mở mục này trên máy của họ để nhập. Tệp chỉ dùng để khôi phục ngân hàng câu hỏi, gồm cả lời giải và nguồn tham chiếu dạng chữ.</p>
                </details>
                <a href="/settings/bank/download" className="button button-primary">Tải tệp JSON</a>
            </section>
            <section className="panel space-y-4 p-5">
                <h2 className="font-display text-xl font-semibold">Nhập tệp sao lưu</h2>
                <details open className="text-sm text-muted">
                    <summary className="cursor-pointer font-semibold text-pine">Hướng dẫn nhập</summary>
                    <p className="mt-2">Chọn tệp JSON đã xuất từ ứng dụng, xem trước, rồi xác nhận. Hệ thống chỉ thêm dữ liệu. Bạn có thể dùng chủ đề trùng tên sẵn có hoặc tạo một chủ đề riêng. Các câu có cùng nội dung, lựa chọn và đáp án trong chủ đề đích được bỏ qua.</p>
                </details>
                <form className="space-y-3" onSubmit={(event) => { event.preventDefault(); void submit(false); }}>
                    <label className="label">Tệp JSON
                        <input key={fileKey} className="control" type="file" accept=".json,application/json" disabled={busy} onChange={(event) => {
                            setFile(event.target.files?.[0] ?? null);
                            setPreview(null);
                            setSeparate([]);
                            setKeep([]);
                            setError('');
                            setDirty(false);
                        }} />
                    </label>
                    <ErrorText message={error} />
                    <button className="button" disabled={busy || !file}>{preview ? 'Cập nhật xem trước' : 'Xem trước khi nhập'}</button>
                </form>
                {preview && <>
                    <p className="rounded-lg bg-mist p-3 text-sm text-pine">{created} chủ đề mới · {added} câu sẽ thêm · {skipped} câu trùng · {conflicts} câu khác đáp án</p>
                    <ul className="max-h-[45vh] divide-y divide-line overflow-y-auto rounded-lg border border-line">
                        {preview.topics.map((topic) => <li key={topic.index} className="space-y-2 p-3 text-sm">
                            <p className="break-words font-semibold">{topic.name}</p>
                            <p className="break-words text-muted">{topic.new ? 'Tạo chủ đề ' : 'Dùng chủ đề '}{topic.target}{topic.archived ? ' · Đã lưu trữ' : ''}
                                {' · '}{topic.count} câu sẽ thêm</p>
                            {topic.matched && <label className="flex items-center gap-2">
                                <input type="checkbox" disabled={busy} checked={separate.includes(topic.index)} onChange={(event) => {
                                    setSeparate(event.target.checked ? [...separate, topic.index] : separate.filter((index) => index !== topic.index));
                                    setKeep(keep.filter((key) => !key.startsWith(topic.index + '.')));
                                    setDirty(true);
                                }} />
                                Tạo chủ đề riêng
                            </label>}
                            {topic.conflicts.map((conflict) => <label key={conflict.key} className="flex items-start gap-2 rounded bg-amber-50 p-2 text-amber-900">
                                <input className="mt-1" type="checkbox" disabled={busy} checked={keep.includes(conflict.key)} onChange={(event) => {
                                    setKeep(event.target.checked ? [...keep, conflict.key] : keep.filter((key) => key !== conflict.key));
                                    setDirty(true);
                                }} />
                                <span className="break-words">Nhập thêm bản có đáp án {conflict.incoming ?? 'chưa xác định'} (đã có: {conflict.known.map((answer) => answer ?? 'chưa xác định').join(', ')}). {conflict.prompt}</span>
                            </label>)}
                        </li>)}
                    </ul>
                    <div className="flex flex-wrap items-center gap-2">
                        <button className="button button-primary" type="button" disabled={busy || dirty || (added === 0 && created === 0)} onClick={() => void submit(true)}>Xác nhận nhập</button>
                        {dirty && <span className="text-sm text-muted">Hãy cập nhật bản xem trước trước khi xác nhận.</span>}
                    </div>
                </>}
                <Link href="/questions" className="inline-block text-sm font-semibold text-pine hover:underline">Mở Ngân hàng câu hỏi</Link>
            </section>
        </div>
    </SettingsShell>;
}
