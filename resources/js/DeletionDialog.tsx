import { useEffect, useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { createPortal } from 'react-dom';

type Controls = { close: () => void; setBusy: (busy: boolean) => void; refresh: () => void };
export type DeletionControls = Controls;

export function DeletionBadge({ count, label, danger = true }: { count: number; label: string; danger?: boolean }) {
    if (count === 0) return null;
    return <span className={'rounded-full border px-3 py-1 text-sm font-semibold ' +
        (danger ? 'border-red-200 bg-red-50 text-red-800' : 'border-line bg-paper text-muted')}>{count} {label}</span>;
}

export function DeletionButton<T>({ path, selection, title, className, disabled, children, render }: {
    path: string;
    selection: { kind?: string; ids?: number[] };
    title: string;
    className: string;
    disabled?: boolean;
    children: ReactNode;
    render: (preview: T, controls: Controls) => ReactNode;
}) {
    const [url, setUrl] = useState('');
    const focusTarget = useRef<HTMLElement>(null);

    return <>
        <button type="button" className={className} disabled={disabled} onClick={(event) => {
            const trigger = event.currentTarget;
            focusTarget.current = trigger.closest('details')?.querySelector('summary') ?? trigger;
            const params = new URLSearchParams();
            if (selection.kind) params.set('kind', selection.kind);
            selection.ids?.forEach((id) => params.append('ids[]', String(id)));
            setUrl(path + '?' + params);
        }}>{children}</button>
        {url && createPortal(<DeletionDialog<T> url={url} title={title} render={render}
            restoreFocus={() => { if (focusTarget.current?.isConnected) focusTarget.current.focus({ preventScroll: true }); }}
            onClose={() => setUrl('')} />, document.body)}
    </>;
}

function DeletionDialog<T>({ url, title, render, restoreFocus, onClose }: {
    url: string;
    title: string;
    render: (preview: T, controls: Controls) => ReactNode;
    restoreFocus: () => void;
    onClose: () => void;
}) {
    const dialog = useRef<HTMLDialogElement>(null);
    const heading = useRef<HTMLHeadingElement>(null);
    const focusAfterClose = useRef(restoreFocus);
    const titleId = useId();
    const [busy, setBusy] = useState(false);
    const [request, setRequest] = useState(0);
    const [response, setResponse] = useState<{ preview: T } | { error: string } | null>(null);

    useEffect(() => {
        const element = dialog.current!;
        element.showModal();
        heading.current?.focus({ preventScroll: true });

        return () => {
            element.close();
            focusAfterClose.current();
        };
    }, []);

    useEffect(() => {
        const controller = new AbortController();
        void fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: controller.signal })
            .then(async (result) => {
                const body = await result.json();
                if (!result.ok) throw new Error(Object.values(body.errors ?? {}).flat()[0] as string || body.message);
                if (!controller.signal.aborted) setResponse({ preview: body });
            })
            .catch((error: unknown) => {
                if (!controller.signal.aborted) setResponse({
                    error: error instanceof Error && error.message && !(error instanceof SyntaxError)
                        ? error.message : 'Không tải được bản xem trước. Hãy thử lại.',
                });
            });

        return () => controller.abort();
    }, [url, request]);

    function refresh() {
        setResponse(null);
        setRequest((previous) => previous + 1);
    }

    return <dialog ref={dialog} aria-labelledby={titleId}
        className="fixed inset-0 m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-3xl overflow-y-auto rounded-2xl border border-line bg-white shadow-xl backdrop:bg-black/45"
        onClick={(event) => { if (event.target === event.currentTarget && !busy) onClose(); }}
        onCancel={(event) => { event.preventDefault(); if (!busy) onClose(); }}>
        <div>
            <div className="sticky top-0 z-10 flex items-center justify-between gap-4 border-b border-line bg-white px-5 py-4">
                <h2 ref={heading} id={titleId} tabIndex={-1} className="font-display text-xl font-semibold">{title}</h2>
                <button type="button" className="button min-w-10 px-2" aria-label="Đóng hộp thoại" disabled={busy} onClick={onClose}>×</button>
            </div>
            <div className="p-5">
                {response === null ? <p role="status" className="text-sm text-muted">Đang tải bản xem trước…</p>
                    : 'error' in response ? <div className="space-y-3">
                        <p role="alert" className="text-sm text-red-800">{response.error}</p>
                        <button type="button" className="button" onClick={refresh}>Thử lại</button>
                    </div> : render(response.preview, { close: onClose, setBusy, refresh })}
            </div>
        </div>
    </dialog>;
}
