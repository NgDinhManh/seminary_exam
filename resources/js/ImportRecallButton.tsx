import { useForm } from '@inertiajs/react';
import { DeletionBadge, DeletionButton } from './DeletionDialog';
import type { DeletionControls } from './DeletionDialog';
import { ErrorText } from './components';

type RecallPreview = {
    documentId: number;
    name: string;
    questions: { id: number; prompt: string; action: 'delete' | 'archive' | 'archived'; reasons: string[] }[];
    deleteCount: number;
    archiveCount: number;
    archivedCount: number;
    token: string;
};

const actionLabels = {
    delete: 'Xóa vĩnh viễn',
    archive: 'Lưu trữ',
    archived: 'Đã lưu trữ',
};

export default function ImportRecallButton({ documentId, className, onRecalled }: {
    documentId: number;
    className: string;
    onRecalled?: () => void;
}) {
    const path = '/imports/' + documentId + '/recall';
    return <DeletionButton<RecallPreview> path={path} selection={{}} title="Xem trước thu hồi câu hỏi"
        className={className} render={(preview, controls) =>
            <RecallForm key={preview.token} path={path} preview={preview} {...controls} onRecalled={onRecalled} />}>
        Thu hồi câu hỏi đã nhập
    </DeletionButton>;
}

function RecallForm({ path, preview, close, setBusy, refresh, onRecalled }: {
    path: string;
    preview: RecallPreview;
    onRecalled?: () => void;
} & DeletionControls) {
    const form = useForm({ token: preview.token, password: '', confirmation: '' });
    const errors = form.errors as Record<string, string>;
    const count = preview.deleteCount + preview.archiveCount;
    const phrase = 'THU HỒI ' + count + ' CÂU';

    return <form className="space-y-4" autoComplete="off" onSubmit={(event) => {
        event.preventDefault();
        if (count === 0) return;
        form.delete(path, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onSuccess: () => { onRecalled?.(); close(); },
            onFinish: () => { setBusy(false); form.reset('password', 'confirmation'); },
        });
    }}>
        <p className="break-all font-semibold">{preview.name} <span className="text-sm font-normal text-muted">· Lô #{preview.documentId}</span></p>
        <div className="flex flex-wrap gap-2">
            <DeletionBadge count={preview.deleteCount} label="câu sẽ xóa vĩnh viễn" />
            <DeletionBadge count={preview.archiveCount} label="câu sẽ lưu trữ" danger={false} />
            <DeletionBadge count={preview.archivedCount} label="câu đã lưu trữ" danger={false} />
        </div>
        {count > 0
            ? <p className="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">
                Thao tác áp dụng cho cả lô nhập. Đề cũ, kết quả làm bài, tệp nguồn và các câu đang chờ duyệt vẫn được giữ.
            </p>
            : <p className="text-sm text-muted">Lô nhập này không còn câu cần thu hồi.</p>}
        {preview.questions.length > 0 && <ul className="max-h-[32dvh] divide-y divide-line overflow-y-auto rounded-lg border border-line">
            {preview.questions.map((question) => <li className="space-y-1 break-words px-3 py-2 text-sm" key={question.id}>
                <p>#{question.id} · {question.prompt}</p>
                <p className={question.action === 'delete' ? 'font-semibold text-red-800' : 'font-semibold text-muted'}>
                    {actionLabels[question.action]}{question.reasons.length > 0 && ' · ' + question.reasons.join(' · ')}
                </p>
            </li>)}
        </ul>}
        {count > 0 && <>
            <label className="label max-w-sm">Mật khẩu hiện tại
                <input className="control" type="password" autoComplete="off" required value={form.data.password}
                    onChange={(event) => form.setData('password', event.target.value)} />
                <ErrorText message={errors.password} />
            </label>
            <label className="label max-w-sm">Nhập {phrase} để xác nhận
                <input className="control" autoComplete="off" required value={form.data.confirmation}
                    onChange={(event) => form.setData('confirmation', event.target.value)} />
                <ErrorText message={errors.confirmation} />
            </label>
        </>}
        <ErrorText message={errors.recall || errors.token} />
        <div className="flex flex-wrap justify-end gap-2">
            {(errors.recall || errors.token) && <button type="button" className="button" disabled={form.processing} onClick={refresh}>Tải lại bản xem trước</button>}
            <button type="button" className="button" disabled={form.processing} onClick={close}>{count > 0 ? 'Hủy' : 'Đóng'}</button>
            {count > 0 && <button className="button border-red-700 bg-red-700 text-white hover:bg-red-800" disabled={form.processing}>Thu hồi {count} câu</button>}
        </div>
    </form>;
}
