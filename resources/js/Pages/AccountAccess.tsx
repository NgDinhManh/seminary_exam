import { Head, Link, useForm } from '@inertiajs/react';
import { ErrorText } from '../components';

const titles = { setup: 'Thiết lập lần đầu', forgot: 'Quên mật khẩu', reset: 'Đặt lại mật khẩu' };
const routes = { setup: '/setup', forgot: '/forgot-password', reset: '/reset-password' };

export default function AccountAccess({ mode, email = '', token = '', setupKeyRequired = false }: { mode: keyof typeof titles; email?: string; token?: string; setupKeyRequired?: boolean }) {
    const setupKey = setupKeyRequired ? new URLSearchParams(window.location.hash.slice(1)).get('setup_key') ?? '' : '';
    const form = useForm({ name: '', email, token, setup_key: setupKey, password: '', password_confirmation: '' });
    const errors = form.errors as Record<string, string | undefined>;

    if (setupKeyRequired && !form.data.setup_key) {
        return <main className="grid min-h-dvh place-items-center px-5 py-10">
            <Head title={titles.setup} />
            <div className="panel w-full max-w-md space-y-4 p-6 sm:p-8">
                <h1 className="font-display text-3xl font-semibold">{titles.setup}</h1>
                <p className="text-sm text-muted">Bản cài này chưa có tài khoản. Bấm đúp tệp <strong>Chay-Seminary.cmd</strong> trong thư mục đã giải nén để mở trang tạo tài khoản có khóa thiết lập.</p>
            </div>
        </main>;
    }

    return <main className="grid min-h-dvh place-items-center px-5 py-10">
        <Head title={titles[mode]} />
        <form className="panel w-full max-w-md space-y-4 p-6 sm:p-8" onSubmit={(event) => {
            event.preventDefault();
            form.post(routes[mode], { onFinish: () => form.reset('password', 'password_confirmation') });
        }}>
            <h1 className="font-display text-3xl font-semibold">{titles[mode]}</h1>
            {mode === 'setup' && <>
                <p className="text-sm text-muted">Tạo tài khoản duy nhất cho bản cài này. Dùng địa chỉ email bạn có thể truy cập để khôi phục mật khẩu.</p>
                <label className="label">Tên hiển thị
                    <input className="control" autoComplete="name" required value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                    <ErrorText message={errors.name} />
                </label>
            </>}
            <label className="label">Email
                <input className="control" type="email" autoComplete="username" required value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} />
                <ErrorText message={errors.email} />
            </label>
            {mode !== 'forgot' && <>
                <label className="label">Mật khẩu mới
                    <input className="control" type="password" autoComplete="new-password" minLength={12} required value={form.data.password}
                        onChange={(event) => form.setData('password', event.target.value)} />
                    <span className="mt-1 block text-xs font-normal text-muted">Ít nhất 12 ký tự.</span>
                    <ErrorText message={errors.password} />
                </label>
                <label className="label">Nhập lại mật khẩu
                    <input className="control" type="password" autoComplete="new-password" minLength={12} required value={form.data.password_confirmation}
                        onChange={(event) => form.setData('password_confirmation', event.target.value)} />
                </label>
            </>}
            {mode === 'forgot' && <p className="text-sm text-muted">Mở liên kết nhận qua email trên máy đang chạy ứng dụng. Khi chưa cấu hình gửi thư, dùng <code>php artisan seminary:recover</code> trong thư mục dự án.</p>}
            <ErrorText message={errors.mail || errors.token} />
            <div className="flex flex-wrap justify-between gap-2">
                {mode !== 'setup' && <Link className="button" href="/login">Về đăng nhập</Link>}
                <button className="button button-primary" disabled={form.processing}>
                    {mode === 'setup' ? 'Tạo tài khoản' : mode === 'forgot' ? 'Gửi liên kết' : 'Lưu mật khẩu mới'}
                </button>
            </div>
        </form>
    </main>;
}
