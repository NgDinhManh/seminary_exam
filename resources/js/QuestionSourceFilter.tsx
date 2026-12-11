import { useId, useRef, useState } from 'react';

export type QuestionSource = { id: number; name: string };

function searchKey(value: string) {
    return value.toLocaleLowerCase('vi').normalize('NFD').replace(/\p{M}/gu, '').replace(/đ/g, 'd').trim();
}

export default function QuestionSourceFilter({ sources, selectedId, onChange }: {
    sources: QuestionSource[];
    selectedId: number | null;
    onChange: (id: number | null) => void;
}) {
    const input = useRef<HTMLInputElement>(null);
    const id = useId();
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState(false);
    const [activeIndex, setActiveIndex] = useState(-1);
    const selected = sources.find((source) => source.id === selectedId);
    const matches = selected ? sources : sources.filter((source) => searchKey(source.name).includes(searchKey(query)));
    const duplicateCounts = new Map<string, number>();
    sources.forEach((source) => duplicateCounts.set(source.name, (duplicateCounts.get(source.name) ?? 0) + 1));

    function title(source: QuestionSource) {
        return (duplicateCounts.get(source.name) ?? 0) > 1 ? source.name + ' · #' + source.id : source.name;
    }

    function select(source: QuestionSource | null) {
        input.current?.setCustomValidity('');
        onChange(source?.id ?? null);
        setQuery('');
        setOpen(false);
        setActiveIndex(-1);
    }

    return <div className="relative min-w-0">
        <label htmlFor={id} className="label">Tệp nguồn</label>
        <div className="relative">
            <input ref={input} id={id} className="control pr-9" type="text" autoComplete="off" placeholder="Tất cả tệp nguồn"
                role="combobox" aria-autocomplete="list" aria-expanded={open} aria-controls={id + '-list'}
                aria-activedescendant={open && matches[activeIndex] ? id + '-option-' + matches[activeIndex].id : undefined}
                value={selected ? title(selected) : query}
                onFocus={() => setOpen(true)} onClick={() => setOpen(true)}
                onBlur={() => { setOpen(false); setActiveIndex(-1); }}
                onChange={(event) => {
                    const text = event.target.value;
                    event.currentTarget.setCustomValidity(text.trim() ? 'Hãy chọn tệp nguồn trong danh sách gợi ý.' : '');
                    setQuery(text);
                    onChange(null);
                    setOpen(true);
                    setActiveIndex(-1);
                }}
                onKeyDown={(event) => {
                    if (event.key === 'Escape' && open) {
                        event.preventDefault();
                        setOpen(false);
                        setActiveIndex(-1);
                    } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                        event.preventDefault();
                        setOpen(true);
                        const next = event.key === 'ArrowDown' ? Math.min(activeIndex + 1, matches.length - 1)
                            : (activeIndex < 0 ? matches.length - 1 : Math.max(0, activeIndex - 1));
                        setActiveIndex(next);
                        if (matches[next]) {
                            const optionId = id + '-option-' + matches[next].id;
                            requestAnimationFrame(() => document.getElementById(optionId)?.scrollIntoView({ block: 'nearest' }));
                        }
                    } else if (event.key === 'Enter' && open && matches[activeIndex]) {
                        event.preventDefault();
                        select(matches[activeIndex]);
                    }
                }}
            />
            {(selected || query) && <button type="button" className="absolute bottom-0 right-0 flex h-10 w-9 items-center justify-center text-muted"
                aria-label="Bỏ chọn tệp nguồn" onClick={() => { select(null); input.current?.focus(); }}>×</button>}
        </div>
        {open && <div className="panel absolute z-40 mt-1 w-full min-w-48 shadow-md">
            <ul id={id + '-list'} role="listbox" aria-label="Tệp nguồn" className="max-h-60 overflow-y-auto p-1">
                {matches.map((source, index) => <li key={source.id} id={id + '-option-' + source.id} role="option"
                    aria-selected={source.id === selectedId}
                    className={'cursor-pointer break-all rounded-md px-3 py-2 text-sm hover:bg-mist ' + (activeIndex === index || source.id === selectedId ? 'bg-mist' : '')}
                    onPointerDown={(event) => event.preventDefault()} onClick={() => select(source)}>{title(source)}</li>)}
            </ul>
            {matches.length === 0 && <p className="px-4 pb-3 text-sm text-muted" role="status">Không tìm thấy tệp nguồn.</p>}
        </div>}
    </div>;
}
