import { Link, useForm } from '@inertiajs/react';
import { DeletionBadge } from '../DeletionDialog';
import { ErrorText } from '../components';
import SettingsShell from '../SettingsShell';

const labels = {
    topics: 'chủ đề', questions: 'câu hỏi', question_revisions: 'phiên bản câu hỏi', answer_corrections: 'lần bổ sung hoặc đính chính',
    exam_templates: 'mẫu đề', exams: 'đề', exam_attempts: 'lượt làm', exam_answers: 'câu đã trả lời',
    exam_questions: 'vị trí câu trong đề', exam_exports: 'lượt xuất', exam_question_usage: 'bộ đếm theo loại đề',
    document_imports: 'lô nhập', document_import_items: 'dòng trong lô nhập',
    jobs: 'tác vụ đang chờ', job_batches: 'lô tác vụ', failed_jobs: 'tác vụ đã lỗi',
};
const phrase = 'ĐẶT LẠI TOÀN BỘ';

export default function SystemReset({ preview, mailAvailable, awaitingCode, pending }: {
    preview: { token: string; counts: Record<keyof typeof labels, number>; files: number };
    mailAvailable: boolean;
    awaitingCode: boolean;
    pending: string | null;
}) {
    const start = useForm({ current_password: '', confirmation: '', token: preview.token });
    const verify = useForm({ code: '' });
    const errors = start.errors as Record<string, string>;
    const confirmErrors = verify.errors as Record<string, string>;
    const canVerify = awaitingCode && pending === preview.token;
    const hasData = Object.values(preview.counts).some((count) => count > 0) || preview.files > 0;

    return <SettingsShell title="Đặt lại hệ thống">
        <div className="max-w-3xl space-y-4">
            <section className="panel space-y-4 p-5 sm:p-6">
                <h2 className="font-display text-xl font-semibold">Xem trước dữ liệu sẽ xóa</h2>
                <p className="rounded-lg bg-red-50 p-3 text-sm text-red-900">
                    Thao tác xóa toàn bộ dữ liệu học tập trên máy này. Tài khoản và cấu hình gửi thư được giữ. Sau khi hoàn tất, bạn cần đăng nhập lại.
                </p>
                <div className="flex flex-wrap gap-2">
                    {(Object.entries(labels) as [keyof typeof labels, string][]).map(([key, label]) => <DeletionBadge key={key} count={preview.counts[key]} label={label} />)}
                    <DeletionBadge count={preview.files} label="tệp nguồn hoặc tệp đề" />
                </div>
                {!hasData && <p className="text-sm text-muted">Hiện không có dữ liệu học tập để xóa.</p>}
                <details className="text-sm text-muted" open>
                    <summary className="cursor-pointer font-semibold text-pine">Hướng dẫn đặt lại</summary>
                    <ol className="mt-2 list-decimal space-y-1 pl-5">
                        <li>Tải bản sao nếu muốn giữ chủ đề và câu hỏi. Bản sao khôi phục được ngân hàng câu hỏi, còn lịch sử đề và lượt làm sẽ mất.</li>
                        <li>Đối chiếu các số liệu trên, nhập mật khẩu hiện tại và cụm xác nhận để nhận mã qua email.</li>
                        <li>Nhập mã trong vòng 10 phút. Đăng nhập lại sau khi hệ thống hoàn tất việc đặt lại.</li>
                    </ol>
                </details>
                <a href="/settings/bank/download" className="button">Tải bản sao ngân hàng câu hỏi</a>
            </section>
            {!mailAvailable && <p className="rounded-lg bg-amber-50 p-4 text-sm text-amber-900">
                Cần cấu hình gửi email trước khi đặt lại. Hãy gửi email thử trong <Link className="underline" href="/settings">Cài đặt tài khoản</Link>.
            </p>}
            {mailAvailable && (hasData || canVerify) && <section className="panel space-y-4 p-5 sm:p-6">
                {canVerify && <form className="space-y-3" autoComplete="off" onSubmit={(event) => {
                    event.preventDefault();
                    verify.delete('/settings/reset', { preserveScroll: true, onFinish: () => verify.reset() });
                }}>
                    <label className="label max-w-sm">Mã xác nhận trong email
                        <input className="control" inputMode="numeric" pattern="[0-9]{6}" maxLength={6} autoComplete="one-time-code" required
                            value={verify.data.code} onChange={(event) => verify.setData('code', event.target.value)} />
                        <ErrorText message={confirmErrors.code || confirmErrors.reset} />
                    </label>
                    <button className="button border-red-700 bg-red-700 text-white hover:bg-red-800" disabled={verify.processing || start.processing}>Xác nhận xóa toàn bộ dữ liệu</button>
                </form>}
                {awaitingCode && !canVerify && <p className="text-sm text-amber-900">Dữ liệu đã thay đổi. Hãy xem lại phạm vi xóa và yêu cầu mã mới.</p>}
                <form className="space-y-3" autoComplete="off" onSubmit={(event) => {
                    event.preventDefault();
                    start.transform((fields) => ({ ...fields, token: preview.token }));
                    start.post('/settings/reset/code', {
                        preserveScroll: true, onFinish: () => start.reset('current_password', 'confirmation'),
                    });
                }}>
                    <label className="label max-w-sm">Mật khẩu hiện tại
                        <input className="control" type="password" autoComplete="off" required value={start.data.current_password}
                            onChange={(event) => start.setData('current_password', event.target.value)} />
                        <ErrorText message={errors.current_password} />
                    </label>
                    <label className="label max-w-sm">Nhập {phrase}
                        <input className="control" autoComplete="off" required value={start.data.confirmation}
                            onChange={(event) => start.setData('confirmation', event.target.value)} />
                        <ErrorText message={errors.confirmation} />
                    </label>
                    <ErrorText message={errors.reset || errors.token || errors.mail} />
                    <button className="button" disabled={start.processing || verify.processing}>{canVerify ? 'Gửi mã mới' : 'Gửi mã xác nhận'}</button>
                </form>
            </section>}
        </div>
    </SettingsShell>;
}
