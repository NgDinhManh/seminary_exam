import { Link, useForm } from '@inertiajs/react';
import { ErrorText, Shell } from '../components';
import { DeletionBadge } from '../DeletionDialog';
import type { DeletionControls } from '../DeletionDialog';
import { formatExamTime } from '../examTypes';

export type ExamDeletionData = {
    exam: { id: number; title: string; archived: boolean };
    kind: 'exam' | 'attempts' | 'exports';
    ids: number[];
    exams: { id: number; title: string }[];
    attempts: { id: number; exam_id: number; started_at: string; status: 'open' | 'expired' | 'submitted'; score: number | null }[];
    exports: { id: number; exam_id: number; format: string; created_at: string; files: string[] }[];
    token: string;
    passwordRequired: boolean;
};

export const deletionTitles = { exam: 'Xem trước xóa đề', attempts: 'Xem trước xóa lượt làm', exports: 'Xem trước xóa lượt xuất' };

export default function ExamDeletion(preview: ExamDeletionData) {
    return <Shell title={deletionTitles[preview.kind]} actions={<Link className="button" href={'/exams/' + preview.exam.id}>Về chi tiết đề</Link>}>
        <ExamDeletionPreview preview={preview} />
    </Shell>;
}

export function ExamDeletionPreview({ preview, close, setBusy, refresh }: { preview: ExamDeletionData } & Partial<DeletionControls>) {
    const { exam, kind, ids, exams, attempts, exports, token, passwordRequired } = preview;
    const form = useForm({ kind, ids, token, password: '', confirmation: '' });
    const errors = form.errors as Record<string, string>;
    const names = new Map(exams.map((entry) => [entry.id, entry.title]));
    names.set(exam.id, exam.title);
    const statuses = { open: 'Đang làm · câu trả lời đã lưu sẽ mất', expired: 'Hết giờ', submitted: 'Đã nộp' };

    return <div className="max-w-4xl space-y-4">
        <section className={'panel space-y-4 p-5 ' + (close ? 'max-h-[45dvh] overflow-y-auto' : '')}>
            <h2 className="font-display text-lg font-semibold">{exam.title}</h2>
            <div className="flex flex-wrap gap-2" aria-label="Số mục sẽ xóa">
                <DeletionBadge count={exams.length} label="đề" />
                <DeletionBadge count={attempts.length} label="lượt làm" />
                <DeletionBadge count={exports.length} label="lượt xuất" />
                <DeletionBadge count={exports.reduce((count, entry) => count + entry.files.length, 0)} label="tệp trên máy chủ" />
            </div>
            {exams.length > 0 && <div>
                <h3 className="font-semibold">Đề sẽ xóa</h3>
                <ul className="mt-2 list-disc space-y-1 pl-5 text-sm">{exams.map((entry) => <li key={entry.id}>{entry.title}</li>)}</ul>
            </div>}
            {attempts.length > 0 && <div>
                <h3 className="font-semibold">Lượt làm sẽ xóa</h3>
                <ul className="mt-2 divide-y divide-line text-sm">{attempts.map((entry) => <li key={entry.id} className="space-y-1 py-2">
                    <p className="font-medium">{names.get(entry.exam_id)}</p>
                    <p className={entry.status === 'open' ? 'text-amber-900' : 'text-muted'}>
                        {formatExamTime(entry.started_at)} · {statuses[entry.status]}{entry.score !== null && ' · ' + entry.score + ' câu đúng lúc nộp'}
                    </p>
                </li>)}</ul>
            </div>}
            {exports.length > 0 && <div>
                <h3 className="font-semibold">Lượt xuất và tệp sẽ xóa</h3>
                <ul className="mt-2 divide-y divide-line text-sm">{exports.map((entry) => <li key={entry.id} className="space-y-1 py-2">
                    <p className="font-medium">{names.get(entry.exam_id)}</p>
                    <p className="text-muted">{formatExamTime(entry.created_at)} · {entry.format.toUpperCase()}</p>
                    <ul className="list-disc break-all pl-5">{entry.files.map((file) => <li key={file}>{file}</li>)}</ul>
                </li>)}</ul>
            </div>}
        </section>
        <form className="panel space-y-4 p-5" autoComplete="off" onSubmit={(event) => {
            event.preventDefault();
            form.transform((data) => ({ ...data, kind, ids, token }));
            form.delete('/exams/' + exam.id + '/deletion', {
                preserveScroll: Boolean(close),
                onStart: () => setBusy?.(true),
                onSuccess: () => close?.(),
                onFinish: () => { setBusy?.(false); form.reset('password', 'confirmation'); },
            });
        }}>
            {passwordRequired && <>
                <label className="label max-w-sm">Mật khẩu hiện tại
                    <input type="password" className="control" autoComplete="off" required value={form.data.password}
                        onChange={(event) => form.setData('password', event.target.value)} />
                    <ErrorText message={form.errors.password} />
                </label>
                <label className="label max-w-sm">Nhập XÓA để xác nhận
                    <input className="control" required maxLength={20} autoComplete="off" value={form.data.confirmation}
                        onChange={(event) => form.setData('confirmation', event.target.value)} />
                    <ErrorText message={form.errors.confirmation} />
                </label>
            </>}
            <ErrorText message={errors.deletion || errors.token} />
            <div className="flex flex-wrap justify-end gap-2">
                {refresh && (errors.deletion || errors.token) && <button type="button" className="button" disabled={form.processing} onClick={refresh}>Tải lại bản xem trước</button>}
                {close && <button type="button" className="button" disabled={form.processing} onClick={close}>Hủy</button>}
                <button className="button border-red-700 bg-red-700 text-white hover:bg-red-800" disabled={form.processing}>Xóa vĩnh viễn</button>
            </div>
        </form>
    </div>;
}
