import { Head, Link, useForm } from '@inertiajs/react';
import { ErrorText } from '../components';

export default function Login() {
    const form = useForm({ email: '', password: '' });

    return <main className="grid min-h-dvh place-items-center px-5 py-10">
        <Head title="Đăng nhập" />
        <div className="w-full max-w-md">
            <p className="mb-3 font-display text-lg font-semibold text-pine">Ôn thi CV</p>
            <form className="panel space-y-5 p-6 sm:p-8" onSubmit={(event) => {
                event.preventDefault();
                form.post('/login', { onFinish: () => form.reset('password') });
            }}>
                <h1 className="font-display text-3xl font-semibold">Đăng nhập</h1>
                <label className="label">Email
                    <input className="control" type="email" autoComplete="username" required value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} />
                    <ErrorText message={form.errors.email} />
                </label>
                <label className="label">Mật khẩu
                    <input className="control" type="password" autoComplete="current-password" required value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} />
                    <ErrorText message={form.errors.password} />
                </label>
                <button className="button button-primary w-full" disabled={form.processing}>Đăng nhập</button>
                <div className="flex flex-wrap justify-between gap-2 text-sm font-semibold text-pine">
                    <Link href="/forgot-password" className="hover:underline">Quên mật khẩu?</Link>
                </div>
            </form>
        </div>
    </main>;
}
