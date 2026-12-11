import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ErrorText, Shell } from '../components';
import { DeletionBadge, DeletionButton } from '../DeletionDialog';
import type { DeletionControls } from '../DeletionDialog';

type QuestionDeletionData = {
    ids: number[];
    questions: { id: number; prompt: string; reasons: string[] }[];
    eligibleCount: number;
    token: string;
};

export default function QuestionDeletion(preview: QuestionDeletionData) {
    return <Shell title="Xem trước xóa câu hỏi" actions={<Link className="button" href="/questions">Về ngân hàng</Link>}>
        <QuestionDeletionPreview preview={preview} />
    </Shell>;
}

export function QuestionDeletionButton({ ids, className, disabled }: { ids: number[]; className: string; disabled?: boolean }) {
    return <DeletionButton<QuestionDeletionData> path="/questions/delete" selection={{ ids }} title="Xem trước xóa câu hỏi"
        className={className} disabled={disabled}
        render={(preview, controls) => <QuestionDeletionPreview preview={preview} {...controls} />}>Xem trước xóa</DeletionButton>;
}

function QuestionDeletionPreview({ preview, close, setBusy, refresh }: { preview: QuestionDeletionData } & Partial<DeletionControls>) {
    const { ids, questions, eligibleCount, token } = preview;
    const bulk = ids.length > 1;
    const form = useForm({ ids, token, password: '', confirmation: '' });
    const [archiving, setArchiving] = useState(false);
    const { errors } = usePage().props;

    return <div className="max-w-4xl space-y-4">
        <section className={'panel space-y-3 p-5 ' + (close ? 'max-h-[45dvh] overflow-y-auto' : '')}>
            <div className="flex flex-wrap gap-2">
                <DeletionBadge count={eligibleCount} label="câu sẽ xóa" />
                <DeletionBadge count={ids.length - eligibleCount} label="câu cần giữ" danger={false} />
            </div>
            <ul className="divide-y divide-line">
                {questions.map((question) => <li key={question.id} className="space-y-1 py-3">
                    <p className="whitespace-pre-wrap font-medium">{question.prompt}</p>
                    <p className={'text-sm ' + (question.reasons.length ? 'text-amber-900' : 'text-pine')}>
                        {question.reasons.length ? question.reasons.join(' · ') : 'Có thể xóa vĩnh viễn'}
                    </p>
                </li>)}
            </ul>
            <button type="button" className="button" disabled={archiving || form.processing} onClick={() => {
                if (!window.confirm('Lưu trữ ' + ids.length + ' câu đã chọn?')) return;
                setArchiving(true);
                setBusy?.(true);
                router.patch('/questions/status', { ids, status: 'archive', return_to_list: !close }, {
                    preserveScroll: Boolean(close), onSuccess: () => close?.(),
                    onFinish: () => { setBusy?.(false); setArchiving(false); },
                });
            }}>Lưu trữ các câu đã chọn</button>
            <ErrorText message={errors.questions || errors.ids || errors.token} />
            {refresh && (form.errors as Record<string, string>).questions && <button type="button" className="button" onClick={refresh}>Tải lại bản xem trước</button>}
        </section>
        {eligibleCount > 0 && <form autoComplete="off" className="panel space-y-4 p-5" onSubmit={(event) => {
            event.preventDefault();
            form.transform((data) => ({ ...data, ids, token }));
            form.delete('/questions/delete', {
                preserveScroll: Boolean(close),
                onStart: () => setBusy?.(true),
                onSuccess: () => close?.(),
                onFinish: () => { setBusy?.(false); form.reset('password', 'confirmation'); },
            });
        }}>
            <p className="text-sm text-muted">Xóa vĩnh viễn {eligibleCount} câu đủ điều kiện cùng các phiên bản nội dung của chúng.</p>
            {bulk && <>
                <label className="label max-w-sm">Mật khẩu hiện tại
                    <input className="control" type="password" autoComplete="off" value={form.data.password} required
                        onChange={(event) => form.setData('password', event.target.value)} />
                    <ErrorText message={form.errors.password} />
                </label>
                <label className="label max-w-sm">Nhập XÓA {eligibleCount} để xác nhận
                    <input className="control" autoComplete="off" required maxLength={20} value={form.data.confirmation}
                        onChange={(event) => form.setData('confirmation', event.target.value)} />
                    <ErrorText message={form.errors.confirmation} />
                </label>
            </>}
            <div className="flex flex-wrap justify-end gap-2">
                {close && <button type="button" className="button" disabled={form.processing || archiving} onClick={close}>Hủy</button>}
                <button className="button border-red-700 bg-red-700 text-white hover:bg-red-800" disabled={form.processing || archiving}>Xóa vĩnh viễn {eligibleCount} câu</button>
            </div>
        </form>}
    </div>;
}
