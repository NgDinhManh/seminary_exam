import { Head, Link, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';

export type Topic = { id: number; name: string };
export type PageList<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
export type QuestionInput = {
    topic_id: string;
    status: string;
    prompt: string;
    option_a: string;
    option_b: string;
    option_c: string;
    option_d: string;
    correct_option: string;
    explanation: string;
    reference: string;
};

const navigation = [
    { href: '/', name: 'Tổng quan' },
    { href: '/exams', name: 'Danh sách đề' },
    { href: '/questions', name: 'Ngân hàng câu hỏi' },
    { href: '/topics', name: 'Chủ đề' },
    { href: '/imports', name: 'Nhập tài liệu' },
];

export const statuses: Record<string, string> = {
    draft: 'Bản nháp',
    ready: 'Sẵn sàng',
    unanswered: 'Chưa có đáp án',
    archived: 'Đã lưu trữ',
};
export const options = ['A', 'B', 'C', 'D'] as const;

export function Shell({ title, actions, children }: { title: string; actions?: ReactNode; children: ReactNode }) {
    const { url, props: { accountName } } = usePage<{ accountName: string | null }>();
    const path = url.split('?')[0];
    const settingsActive = path === '/settings' || path.startsWith('/settings/');
    const heading = useRef<HTMLHeadingElement>(null);
    const [showBackToTop, setShowBackToTop] = useState(false);

    useEffect(() => {
        const updateVisibility = () => setShowBackToTop(window.scrollY > 400);

        updateVisibility();
        window.addEventListener('scroll', updateVisibility, { passive: true });

        return () => window.removeEventListener('scroll', updateVisibility);
    }, []);

    useEffect(() => {
        const selector = 'details[data-dropdown][open]';

        function dismissOutside(event: Event) {
            if (!(event.target instanceof Node)) return;
            const target = event.target;
            document.querySelectorAll<HTMLDetailsElement>(selector).forEach((dropdown) => {
                if (!dropdown.contains(target)) dropdown.open = false;
            });
        }

        function dismissOnEscape(event: KeyboardEvent) {
            if (event.key !== 'Escape' || event.defaultPrevented || !(event.target instanceof Element)) return;
            const dropdown = event.target.closest<HTMLDetailsElement>(selector);
            if (!dropdown) return;
            event.preventDefault();
            dropdown.open = false;
            dropdown.querySelector('summary')?.focus({ preventScroll: true });
        }

        function dismissAfterAction(event: MouseEvent) {
            if (!(event.target instanceof Element)) return;
            const action = event.target.closest('a[href], button:enabled');
            const dropdown = action?.closest<HTMLDetailsElement>('details[data-dropdown="actions"][open]');
            if (!dropdown) return;
            dropdown.open = false;
            dropdown.querySelector('summary')?.focus({ preventScroll: true });
        }

        document.addEventListener('pointerdown', dismissOutside, true);
        document.addEventListener('focusin', dismissOutside, true);
        document.addEventListener('keydown', dismissOnEscape);
        document.addEventListener('click', dismissAfterAction);
        return () => {
            document.removeEventListener('pointerdown', dismissOutside, true);
            document.removeEventListener('focusin', dismissOutside, true);
            document.removeEventListener('keydown', dismissOnEscape);
            document.removeEventListener('click', dismissAfterAction);
        };
    }, []);

    function backToTop() {
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        heading.current?.focus({ preventScroll: true });
        window.scrollTo({ top: 0, behavior: reducedMotion ? 'instant' : 'smooth' });
    }
    return <>
        <Head title={title} />
        <header className="border-b border-line bg-white">
            <div className="mx-auto flex max-w-6xl flex-wrap items-center gap-x-8 gap-y-3 px-5 py-4 sm:px-8">
                <Link href="/" className="font-display text-lg font-bold text-pine">Ôn thi CV</Link>
                <nav aria-label="Điều hướng chính" className="order-last flex w-full flex-wrap gap-1 sm:order-0 sm:w-auto">
                    {navigation.map(({ href, name }) => {
                        const active = path === href || (href !== '/' && path.startsWith(href + '/'));
                        return <Link key={href} href={href} aria-current={active ? 'page' : undefined}
                            className={'rounded-md px-3 py-2 text-sm font-semibold ' + (active ? 'bg-mist text-pine' : 'text-muted hover:bg-paper')}>
                            {name}
                        </Link>;
                    })}
                </nav>
                <details className="relative ml-auto min-w-0 max-w-[55%] sm:max-w-56" data-dropdown="actions">
                    <summary className={'flex cursor-pointer list-none items-center gap-2 rounded-md px-3 py-2 text-sm font-semibold [&::-webkit-details-marker]:hidden '}>
                        <span className="truncate">{accountName || 'Tài khoản'}</span>
                        <span aria-hidden="true" className="shrink-0 text-xs">▾</span>
                    </summary>
                    <div className="panel absolute right-0 z-40 mt-2 w-40 p-1 shadow-md">
                        <Link href="/settings" aria-current={settingsActive ? 'page' : undefined}
                            className="block rounded-md px-3 py-2 text-sm font-medium text-pine hover:bg-mist">Cài đặt</Link>
                        <Link href="/logout" method="post" as="button"
                            className="block w-full rounded-md px-3 py-2 text-left text-sm font-medium text-pine hover:bg-mist">Đăng xuất</Link>
                    </div>
                </details>
            </div>
        </header>
        <main className="mx-auto max-w-6xl px-5 py-8 sm:px-8 sm:py-11">
            <div className="mb-6 flex flex-wrap items-center justify-between gap-4">
                <h1 ref={heading} tabIndex={-1} className="font-display text-3xl font-semibold tracking-tight sm:text-4xl">{title}</h1>
                {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
            </div>
            {children}
        </main>
        {showBackToTop && <button
            type="button"
            aria-label=""
            title=""
            className="button button-primary fixed right-[max(1rem,env(safe-area-inset-right))] bottom-[max(1rem,env(safe-area-inset-bottom))] z-30 min-h-11 min-w-11 gap-2 rounded-full px-3 shadow-md sm:px-4"
            onClick={backToTop}
        >
            <span aria-hidden="true" className="text-lg leading-none">↑</span>
        </button>}
    </>;
}

export function ErrorText({ message }: { message?: string }) {
    return message ? <span role="alert" className="mt-1 block text-sm text-red-800">{message}</span> : null;
}

export function Pagination({ page, position = 'bottom', label = 'Phân trang' }: {
    page: PageList<unknown>;
    position?: 'top' | 'bottom';
    label?: string;
}) {
    if (page.last_page < 2) return null;

    return <nav aria-label={label + (position === 'top' ? ' phía trên' : ' phía dưới')}
        className={'flex items-center justify-between gap-2 text-sm ' + (position === 'top' ? 'my-3' : 'mt-4')}>
        {page.prev_page_url
            ? <Link className="button whitespace-nowrap" href={page.prev_page_url} rel="prev">Trang trước</Link>
            : <button className="button whitespace-nowrap" type="button" disabled>Trang trước</button>}
        <span className="whitespace-nowrap">Trang {page.current_page}/{page.last_page}</span>
        {page.next_page_url
            ? <Link className="button whitespace-nowrap" href={page.next_page_url} rel="next">Trang sau</Link>
            : <button className="button whitespace-nowrap" type="button" disabled>Trang sau</button>}
    </nav>;
}

export function questionInput(values: Record<string, string | number | null> = {}): QuestionInput {
    return {
        topic_id: String(values.topic_id ?? ''),
        status: String(values.status ?? 'draft'),
        prompt: String(values.prompt ?? ''),
        option_a: String(values.option_a ?? ''),
        option_b: String(values.option_b ?? ''),
        option_c: String(values.option_c ?? ''),
        option_d: String(values.option_d ?? ''),
        correct_option: String(values.correct_option ?? ''),
        explanation: String(values.explanation ?? ''),
        reference: String(values.reference ?? ''),
    };
}

export function QuestionFields({ form, topics, showStatus = false, answerReadOnly, allowUnanswered = true }: {
    form: {
        data: QuestionInput;
        errors: Partial<Record<keyof QuestionInput, string>>;
        setData: <Key extends keyof QuestionInput>(key: Key, value: QuestionInput[Key]) => void;
    };
    topics: Topic[];
    showStatus?: boolean;
    answerReadOnly?: string;
    allowUnanswered?: boolean;
}) {
    return <div className="space-y-4">
        <div className="grid gap-4 sm:grid-cols-2">
            <label className="label">Chủ đề
                <select className="control" required value={form.data.topic_id} onChange={(event) => form.setData('topic_id', event.target.value)}>
                    <option value="">Chọn chủ đề</option>
                    {topics.map((topic) => <option key={topic.id} value={topic.id}>{topic.name}</option>)}
                </select>
                <ErrorText message={form.errors.topic_id} />
            </label>
            {showStatus && <label className="label">Trạng thái
                <select className="control" value={form.data.status} onChange={(event) => form.setData('status', event.target.value)}>
                    {Object.entries(statuses).filter(([value]) => value !== 'archived' && (allowUnanswered || value !== 'unanswered'))
                        .map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </select>
                <ErrorText message={form.errors.status} />
            </label>}
        </div>
        <label className="label">Câu hỏi
            <textarea className="control" rows={3} required value={form.data.prompt} onChange={(event) => form.setData('prompt', event.target.value)} />
            <ErrorText message={form.errors.prompt} />
        </label>
        <div className="grid gap-4 sm:grid-cols-2">
            {options.map((option) => {
                const key = ('option_' + option.toLowerCase()) as 'option_a' | 'option_b' | 'option_c' | 'option_d';
                return <label key={option} className="label">Lựa chọn {option}
                    <textarea className="control" rows={2} value={form.data[key]} onChange={(event) => form.setData(key, event.target.value)} />
                    <ErrorText message={form.errors[key]} />
                </label>;
            })}
        </div>
        <label className="label sm:max-w-xs">Đáp án đúng
            <select className="control" disabled={answerReadOnly !== undefined} value={answerReadOnly ?? form.data.correct_option}
                onChange={(event) => form.setData('correct_option', event.target.value)}>
                <option value="">Chưa xác định</option>
                {options.map((option) => <option key={option} value={option}>{option}</option>)}
            </select>
            <ErrorText message={form.errors.correct_option} />
        </label>
        <div className="grid gap-4 sm:grid-cols-2">
            <label className="label">Lời giải
                <textarea className="control" rows={2} value={form.data.explanation} onChange={(event) => form.setData('explanation', event.target.value)} />
                <ErrorText message={form.errors.explanation} />
            </label>
            <label className="label">Nguồn tham chiếu
                <textarea className="control" rows={2} value={form.data.reference} onChange={(event) => form.setData('reference', event.target.value)} />
                <ErrorText message={form.errors.reference} />
            </label>
        </div>
    </div>;
}
