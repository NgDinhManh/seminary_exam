import { useForm } from '@inertiajs/react';
import { DeletionBadge, DeletionButton } from './DeletionDialog';
import type { DeletionControls } from './DeletionDialog';
import { ErrorText } from './components';

type ImportDeletionData = {
    ids: number[];
    documents: { id: number; name: string; format: 'docx' | 'pdf'; accepted: number; pending: number }[];
    token: string;
};

export default function ImportDeletionButton({ ids, className, onDeleted }: {
    ids: number[];
    className: string;
    onDeleted?: () => void;
}) {
    return <DeletionButton<ImportDeletionData> path="/imports/deletion" selection={{ ids }}
        title="Xem trước xóa tài liệu" className={className} disabled={ids.length === 0}
        render={(preview, controls) => <ImportDeletionPreview key={preview.token} preview={preview}
            {...controls} onDeleted={onDeleted} />}>
        {ids.length > 1 ? 'Xem trước xóa tài liệu đã chọn' : 'Xóa tài liệu'}
    </DeletionButton>;
}

function ImportDeletionPreview({ preview, close, setBusy, refresh, onDeleted }: {
    preview: ImportDeletionData;
    onDeleted?: () => void;
} & DeletionControls) {
    const { ids, documents, token } = preview;
    const form = useForm({ ids, token, password: '', confirmation: '' });
    const errors = form.errors as Record<string, string>;
    const pending = documents.reduce((sum, document) => sum + document.pending, 0);
    const saved = documents.reduce((sum, document) => sum + document.accepted, 0);
    const confirmation = 'XÓA ' + ids.length + ' TÀI LIỆU';

    return <form className="space-y-4" autoComplete="off" onSubmit={(event) => {
        event.preventDefault();
        form.delete('/imports/deletion', {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onSuccess: () => { onDeleted?.(); close(); },
            onFinish: () => { setBusy(false); form.reset('password', 'confirmation'); },
        });
    }}>
        <div className="flex flex-wrap gap-2">
            <DeletionBadge count={ids.length} label="tệp nguồn sẽ xóa" />
            <DeletionBadge count={pending} label="câu chờ duyệt sẽ mất" />
            <DeletionBadge count={saved} label="câu đã lưu được giữ" danger={false} />
        </div>
        {pending > 0 && <p className="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">
            Các câu còn chờ duyệt sẽ bị xóa. Nếu muốn lưu các câu đó, hãy hủy và tiếp tục duyệt tài liệu.
        </p>}
        <ul className="max-h-[32dvh] divide-y divide-line overflow-y-auto rounded-lg border border-line">
            {documents.map((document) => <li key={document.id} className="space-y-1 px-3 py-2 text-sm">
                <p className="break-all font-medium">{document.name}</p>
                <p className="text-muted">{document.format === 'pdf' ? 'PDF' : 'Word'} · {document.accepted} đã lưu · {document.pending} chờ duyệt</p>
            </li>)}
        </ul>
        {ids.length > 1 && <>
            <label className="label max-w-sm">Mật khẩu hiện tại
                <input className="control" type="password" autoComplete="off" required value={form.data.password}
                    onChange={(event) => form.setData('password', event.target.value)} />
                <ErrorText message={form.errors.password} />
            </label>
            <label className="label max-w-sm">Nhập {confirmation} để xác nhận
                <input className="control" autoComplete="off" required value={form.data.confirmation}
                    onChange={(event) => form.setData('confirmation', event.target.value)} />
                <ErrorText message={form.errors.confirmation} />
            </label>
        </>}
        <ErrorText message={errors.deletion || errors.ids || errors.token} />
        <div className="flex flex-wrap justify-end gap-2">
            {(errors.deletion || errors.token) && <button type="button" className="button" disabled={form.processing} onClick={refresh}>Tải lại bản xem trước</button>}
            <button type="button" className="button" disabled={form.processing} onClick={close}>Hủy</button>
            <button className="button border-red-700 bg-red-700 text-white hover:bg-red-800" disabled={form.processing}>Xóa {ids.length} tài liệu</button>
        </div>
    </form>;
}
