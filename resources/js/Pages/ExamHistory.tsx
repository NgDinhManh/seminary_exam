import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ExamActions from '../ExamActions';
import { ErrorText, Pagination, Shell } from '../components';
import type { PageList } from '../components';
import { examTypeLabel, formatExamTime } from '../examTypes';
import type { ListedExam } from '../examTypes';

type Filters = { search: string; type: string; topics: string[]; sort: string; from_date: string; to_date: string };

const row = 'grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-2 px-4 py-3 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_4rem_9rem_6rem]';

export default function ExamHistory({ exams, archived, topics, filters }: {
    exams: PageList<ListedExam>;
    archived: boolean;
    topics: string[];
    filters: Filters;
}) {
    const [search, setSearch] = useState(filters.search);
    const [type, setType] = useState(filters.type);
    const [selected, setSelected] = useState(filters.topics);
    const [sort, setSort] = useState(filters.sort);
    const [from, setFrom] = useState(filters.from_date);
    const [to, setTo] = useState(filters.to_date);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    return <Shell title="Danh sách đề" actions={<>
        <Link className="button" href="/exam-templates">Mẫu đề chuẩn</Link>
        <Link className="button button-primary" href="/exams/create">Tạo đề mới</Link>
    </>}>
        <nav className="mb-4 flex gap-2" aria-label="Trạng thái đề">
            <Link className={'button ' + (!archived ? 'button-primary' : '')} href="/exams" aria-current={!archived ? 'page' : undefined}>Đề của tôi</Link>
            <Link className={'button ' + (archived ? 'button-primary' : '')} href="/exams?archived=1" aria-current={archived ? 'page' : undefined}>Đã lưu trữ</Link>
        </nav>
        <form className="panel mb-4 grid items-end gap-3 p-4 sm:grid-cols-3 lg:grid-cols-[repeat(3,minmax(0,1fr))_auto]"
            onSubmit={(event) => {
                event.preventDefault();
                router.get('/exams', {
                    ...(archived && { archived: 1 }),
                    ...(search.trim() && { search: search.trim() }),
                    ...(type && { type }),
                    ...(selected.length > 0 && { topics: selected }),
                    ...(sort === 'oldest' && { sort }),
                    ...(from && { from_date: from }),
                    ...(to && { to_date: to }),
                }, { preserveScroll: true });
            }}>
            <label className="label">Tìm tên đề
                <input className="control" type="search" maxLength={150} value={search} onChange={(event) => setSearch(event.target.value)} />
            </label>
            <label className="label">Kiểu đề
                <select className="control" value={type} onChange={(event) => setType(event.target.value)}>
                    <option value="">Tất cả kiểu đề</option>
                    <option value="standard">Đề chuẩn</option>
                    <option value="custom">Đề ôn tập</option>
                    <option value="review">Đề ôn lại</option>
                </select>
            </label>
            <details data-dropdown="filter" className="relative">
                <summary className="label cursor-pointer list-none [&::-webkit-details-marker]:hidden">
                    Chủ đề
                    <span className="control flex justify-between gap-2 font-normal">
                        {selected.length ? selected.length + ' chủ đề đã chọn' : 'Tất cả chủ đề'}
                        <span aria-hidden="true">▾</span>
                    </span>
                </summary>
                <div className="panel absolute z-40 mt-2 max-h-60 w-full min-w-48 space-y-2 overflow-y-auto p-3 shadow-md">
                    <p className="text-xs text-muted">Khớp ít nhất một chủ đề đã chọn</p>
                    {topics.length === 0 && <p className="text-sm text-muted">Chưa có chủ đề trong danh sách đề.</p>}
                    {topics.map((topic) => <label key={topic} className="flex items-start gap-2 text-sm">
                        <input className="mt-0.5" type="checkbox" checked={selected.includes(topic)}
                            onChange={(event) => setSelected(event.target.checked ? [...selected, topic] : selected.filter((entry) => entry !== topic))} />
                        <span>{topic}</span>
                    </label>)}
                </div>
            </details>
            <label className="label">Sắp xếp
                <select className="control" value={sort} onChange={(event) => setSort(event.target.value)}>
                    <option value="newest">Mới nhất</option>
                    <option value="oldest">Cũ nhất</option>
                </select>
            </label>
            <label className="label min-w-0">Từ ngày
                <input className="control" type="date" value={from} onChange={(event) => setFrom(event.target.value)} />
                <ErrorText message={errors?.from_date} />
            </label>
            <label className="label min-w-0">Đến ngày
                <input className="control" type="date" value={to} onChange={(event) => setTo(event.target.value)} />
                <ErrorText message={errors?.to_date} />
            </label>
            <button className="button button-primary sm:justify-self-start lg:col-start-4 lg:row-start-1 lg:justify-self-stretch">Lọc đề</button>
        </form>
        <ErrorText message={errors?.exam || errors?.search || errors?.type || errors?.topics || errors?.sort} />
        <Pagination page={exams} position="top" />
        {exams.data.length === 0 ? <p className="panel p-6 text-sm text-muted">Chưa có đề phù hợp.</p> : (
            <section className="panel" aria-label="Các đề đã tạo">
                <div className={row + ' hidden rounded-t-xl bg-mist text-sm font-semibold sm:grid'} aria-hidden="true">
                    <span>Tên đề</span><span>Kiểu đề</span><span>Số câu</span><span>Tạo lúc</span><span />
                </div>
                <ul className="divide-y divide-line">
                    {exams.data.map((exam) => <li key={exam.id} className={row}>
                        <Link href={'/exams/' + exam.id} className="min-w-0 break-words font-semibold text-pine hover:underline">{exam.title}</Link>
                        <span className="text-sm text-muted">{examTypeLabel[exam.type]}</span>
                        <span className="text-sm text-muted">{exam.question_count}<span className="sm:hidden"> câu</span></span>
                        <time className="text-sm text-muted" dateTime={exam.created_at.replace(' ', 'T') + 'Z'}>{formatExamTime(exam.created_at)}</time>
                        <div className="col-start-2 row-start-1 justify-self-end sm:col-auto sm:row-auto">
                            <ExamActions exam={exam} />
                        </div>
                    </li>)}
                </ul>
            </section>
        )}
        <Pagination page={exams} />
    </Shell>;
}
