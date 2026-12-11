import { useForm } from '@inertiajs/react';
import { ErrorText } from '../components';
import SettingsShell from '../SettingsShell';

export default function AccountSettings({ name, email, mailAvailable, emailStep }: {
    name: string; email: string; mailAvailable: boolean; emailStep: 'old' | 'new' | null;
}) {
    const displayName = useForm({ name });
    const test = useForm({});
    const password = useForm({ current_password: '', password: '', password_confirmation: '' });
    const changeEmail = useForm({ email: '', current_password: '' });
    const verify = useForm({ code: '' });
    const mailError = (changeEmail.errors as Record<string, string>).mail || (verify.errors as Record<string, string>).mail;

    return <SettingsShell title="Cài đặt tài khoản">
        <div className="grid items-start gap-4 lg:grid-cols-2">
            <section className="panel space-y-3 p-5">
                <h2 className="font-display text-xl font-semibold">Thông tin tài khoản</h2>
                <form className="space-y-3" onSubmit={(event) => {
                    event.preventDefault();
                    displayName.patch('/settings/name', {
                        preserveScroll: true,
                        onSuccess: (page) => displayName.setData('name', String(page.props.name)),
                    });
                }}>
                    <label className="label">Tên hiển thị
                        <input className="control" autoComplete="name" required maxLength={255} value={displayName.data.name}
                            onChange={(event) => displayName.setData('name', event.target.value)} />
                        <ErrorText message={displayName.errors.name} />
                    </label>
                    <button className="button button-primary" disabled={displayName.processing || displayName.data.name.trim() === name}>Lưu tên hiển thị</button>
                </form>
                <p className="break-all border-t border-line pt-3 text-sm text-muted">{email}</p>
                <p className="text-sm text-muted">Gửi thư thử để kiểm tra hộp thư sẽ nhận mã xác nhận và liên kết khôi phục.</p>
                {!mailAvailable && <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Cần cấu hình SMTP trong tệp .env rồi khởi động lại ứng dụng. Xem phần Cài đặt và bảo toàn dữ liệu trong SEMINARY_EXAM_PROJECT_SPEC.md.</p>}
                <button className="button" type="button" disabled={!mailAvailable || test.processing}
                    onClick={() => test.post('/settings/mail-test', { preserveScroll: true })}>Gửi email thử</button>
            </section>
            <form className="panel space-y-4 p-5" autoComplete="off" onSubmit={(event) => {
                event.preventDefault();
                password.patch('/settings/password', { preserveScroll: true, onFinish: () => password.reset() });
            }}>
                <h2 className="font-display text-xl font-semibold">Đổi mật khẩu</h2>
                <label className="label">Mật khẩu hiện tại
                    <input className="control" type="password" autoComplete="off" required value={password.data.current_password}
                        onChange={(event) => password.setData('current_password', event.target.value)} />
                    <ErrorText message={password.errors.current_password} />
                </label>
                <label className="label">Mật khẩu mới
                    <input className="control" type="password" autoComplete="new-password" minLength={12} required value={password.data.password}
                        onChange={(event) => password.setData('password', event.target.value)} />
                    <ErrorText message={password.errors.password} />
                </label>
                <label className="label">Nhập lại mật khẩu mới
                    <input className="control" type="password" autoComplete="new-password" minLength={12} required value={password.data.password_confirmation}
                        onChange={(event) => password.setData('password_confirmation', event.target.value)} />
                </label>
                <button className="button button-primary" disabled={password.processing}>Lưu mật khẩu mới</button>
            </form>
            <section className="panel space-y-4 p-5 lg:col-start-1 lg:row-start-2">
                <h2 className="font-display text-xl font-semibold">Đổi email</h2>
                <p className="text-sm text-muted">Xác nhận email hiện tại trước, sau đó xác minh email mới. Bạn sẽ đăng nhập lại bằng email mới khi hoàn tất.</p>
                {emailStep && <form className="space-y-3" onSubmit={(event) => {
                    event.preventDefault();
                    verify.patch('/settings/email', { preserveScroll: true, onFinish: () => verify.reset() });
                }}>
                    <label className="label">{emailStep === 'old' ? 'Mã từ email hiện tại' : 'Mã từ email mới'}
                        <input className="control" inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}" maxLength={6} required value={verify.data.code}
                            onChange={(event) => verify.setData('code', event.target.value)} />
                        <ErrorText message={verify.errors.code} />
                    </label>
                    <button className="button button-primary" disabled={verify.processing}>Xác nhận mã</button>
                </form>}
                <form className="space-y-3" autoComplete="off" onSubmit={(event) => {
                    event.preventDefault();
                    changeEmail.post('/settings/email', { preserveScroll: true, onFinish: () => changeEmail.reset('current_password') });
                }}>
                    <label className="label">Email mới
                        <input className="control" type="email" required value={changeEmail.data.email}
                            onChange={(event) => changeEmail.setData('email', event.target.value)} />
                        <ErrorText message={changeEmail.errors.email} />
                    </label>
                    <label className="label">Mật khẩu hiện tại
                        <input className="control" type="password" autoComplete="off" required value={changeEmail.data.current_password}
                            onChange={(event) => changeEmail.setData('current_password', event.target.value)} />
                        <ErrorText message={changeEmail.errors.current_password} />
                    </label>
                    <ErrorText message={mailError} />
                    <button className="button" disabled={!mailAvailable || changeEmail.processing || verify.processing}>{emailStep ? 'Bắt đầu lại' : 'Gửi mã đến email hiện tại'}</button>
                </form>
            </section>
        </div>
    </SettingsShell>;
}
