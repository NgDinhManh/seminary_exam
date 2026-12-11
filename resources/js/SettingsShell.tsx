import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Shell } from './components';

const pages = [
    { path: '/settings', label: 'Tài khoản' },
    { path: '/settings/bank', label: 'Sao lưu ngân hàng' },
    { path: '/settings/reset', label: 'Đặt lại hệ thống' },
];

export default function SettingsShell({ title, children }: { title: string; children: ReactNode }) {
    const path = usePage().url.split('?')[0];
    return <Shell title={title}>
        <nav aria-label="Cài đặt" className="mb-5 flex flex-wrap gap-2">
            {pages.map((page) => <Link key={page.path} href={page.path} aria-current={path === page.path ? 'page' : undefined}
                className={'button ' + (path === page.path ? 'button-primary' : '')}>{page.label}</Link>)}
        </nav>
        {children}
    </Shell>;
}
