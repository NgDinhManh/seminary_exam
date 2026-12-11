import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

type NotificationType = 'success' | 'warning' | 'error';
type Notice = { type: NotificationType; message: string };
type Toast = Notice & { id: number };

const tones = {
    success: { title: 'Thành công', style: 'border-emerald-200 bg-emerald-50 text-emerald-950' },
    warning: { title: 'Cảnh báo', style: 'border-amber-200 bg-amber-50 text-amber-950' },
    error: { title: 'Lỗi', style: 'border-red-200 bg-red-50 text-red-950' },
};

export function notify(type: NotificationType, message: string) {
    window.dispatchEvent(new CustomEvent<Notice>('seminary:notify', { detail: { type, message } }));
}

function validationMessages(value: unknown): string[] {
    if (typeof value === 'string') return [value];
    return value && typeof value === 'object' ? Object.values(value).flatMap(validationMessages) : [];
}

function NotificationCard({ toast, dismiss }: { toast: Toast; dismiss: (id: number) => void }) {
    const [hovered, setHovered] = useState(false);
    const [focused, setFocused] = useState(false);
    const tone = tones[toast.type];

    useEffect(() => {
        if (hovered || focused) return;
        const timer = window.setTimeout(() => dismiss(toast.id), 5000);
        return () => window.clearTimeout(timer);
    }, [dismiss, focused, hovered, toast.id]);

    return <div className={'pointer-events-auto flex items-start gap-4 rounded-xl border p-4 shadow-lg ' + tone.style}
        onMouseEnter={() => setHovered(true)} onMouseLeave={() => setHovered(false)}
        onFocus={() => setFocused(true)} onBlur={() => setFocused(false)}>
        <div role={toast.type === 'error' ? 'alert' : 'status'} className="min-w-0 flex-1">
            <p className="text-sm font-bold">{tone.title}</p>
            <p className="mt-1 max-h-32 overflow-y-auto whitespace-pre-line break-words text-sm">{toast.message}</p>
        </div>
        <button type="button" className="-mr-1 -mt-1 h-8 w-8 shrink-0 rounded-md text-xl leading-none hover:bg-black/5"
            aria-label="Đóng thông báo" onClick={() => dismiss(toast.id)}>×</button>
    </div>;
}

export default function NotificationCenter({ initialProps }: { initialProps: { notification?: unknown; errors?: unknown } }) {
    const [items, setItems] = useState<Toast[]>([]);
    const nextId = useRef(0);
    const dismiss = useCallback((id: number) => setItems((previous) => previous.filter((item) => item.id !== id)), []);

    useEffect(() => {
        function show(notice: Notice) {
            const toast = { ...notice, id: ++nextId.current };
            setItems((previous) => [...previous.filter((entry) => entry.type !== toast.type || entry.message !== toast.message).slice(-2), toast]);
        }

        function showFlash(value: unknown) {
            const notice = value as Notice | null | undefined;
            if (notice?.message && Object.hasOwn(tones, notice.type)) show(notice);
        }

        function showErrors(errors: unknown) {
            const messages = [...new Set(validationMessages(errors).filter(Boolean))];
            if (messages.length) show({ type: 'error', message: messages.join('\n') });
        }

        const subscriptions = [
            router.on('success', (event) => showFlash(event.detail.page.props.notification)),
            router.on('error', (event) => showErrors(event.detail.errors)),
            router.on('invalid', (event) => {
                const status = event.detail.response.status;
                if (status < 400) return;
                const message = status === 419 ? 'Phiên làm việc đã hết hạn. Hãy tải lại trang trước khi thử lại.'
                    : status === 429 ? 'Bạn đã thao tác quá nhiều lần. Hãy chờ một lúc rồi thử lại.'
                        : 'Không thể hoàn tất yêu cầu. Hãy thử lại.';
                show({ type: status === 429 ? 'warning' : 'error', message });
                event.preventDefault();
            }),
            router.on('exception', () => show({ type: 'error', message: 'Không thể hoàn tất yêu cầu. Hãy kiểm tra kết nối và thử lại.' })),
        ];
        const onNotice = (event: Event) => show((event as CustomEvent<Notice>).detail);
        window.addEventListener('seminary:notify', onNotice);
        showFlash(initialProps.notification);
        showErrors(initialProps.errors);

        return () => {
            subscriptions.forEach((unsubscribe) => unsubscribe());
            window.removeEventListener('seminary:notify', onNotice);
        };
    }, [initialProps]);

    return <aside aria-label="Thông báo" className="pointer-events-none fixed bottom-[max(4.5rem,calc(env(safe-area-inset-bottom)+4.5rem))] right-[max(1rem,env(safe-area-inset-right))] z-50 flex w-96 max-w-[calc(100vw-2rem)] flex-col gap-2">
        {items.map((toast) => <NotificationCard key={toast.id} toast={toast} dismiss={dismiss} />)}
    </aside>;
}
