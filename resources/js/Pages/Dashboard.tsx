import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Shell, statuses } from '../components';
import { examTypeLabel, formatExamTime } from '../examTypes';

type BankStatus = 'ready' | 'unanswered' | 'draft' | 'archived';
type Bank = Record<BankStatus, number>;
type Topic = Bank & { id: number; name: string };
type ExamType = keyof typeof examTypeLabel;
type Result = { id: number; title: string; type: ExamType; submitted_at: string; correct: number; total: number };
type OpenAttempt = { id: number; title: string; total: number; answered: number; expires_at: string | null };
type ActivityKind = 'exam' | 'import' | 'attempt' | 'export';
type ActivityBucket = Record<ActivityKind, number> & { start: string; end: string };
type Event = { key: string; kind: ActivityKind; title: string; time: string; url: string };
type Props = {
    days: number;
    type: ExamType | 'all';
    openAttempt: OpenAttempt | null;
    pending: { documents: number; questions: number };
    latestResult: Result | null;
    bank: Bank;
    topics: Topic[];
    activity: ActivityBucket[];
    recentResults: Result[];
    recentActivity: Event[];
};

const bankStatuses: BankStatus[] = ['ready', 'unanswered', 'draft', 'archived'];
const statusColors = {
    ready: 'bg-pine',
    unanswered: 'bg-amber-600',
    draft: 'bg-sky-600',
    archived: 'bg-slate-400',
};
const activitySeries = [
    { key: 'exam', label: 'Đề tạo', action: 'Tạo đề', color: 'bg-pine' },
    { key: 'import', label: 'Tài liệu nhập', action: 'Nhập tài liệu', color: 'bg-amber-600' },
    { key: 'attempt', label: 'Lượt đã nộp', action: 'Nộp bài', color: 'bg-sky-600' },
    { key: 'export', label: 'Lượt xuất', action: 'Xuất đề', color: 'bg-violet-600' },
] as const;
const resultTypes = [['all', 'Tất cả kiểu đề'], ...Object.entries(examTypeLabel)];
const number = new Intl.NumberFormat('vi-VN');
const heading = 'font-display text-xl font-semibold';
const textLink = 'font-semibold text-pine underline-offset-4 hover:underline';

export default function Dashboard(props: Props) {
    const { days, type, openAttempt, pending, latestResult, bank, topics, activity, recentResults, recentActivity } = props;

    return <Shell title="Tổng quan" actions={<>
        <Link href="/imports" className="button">Nhập tài liệu</Link>
        <Link href="/exams/create" className="button button-primary">Tạo đề</Link>
    </>}>
        <div className="space-y-7">
            <section aria-labelledby="dashboard-tasks">
                <h2 className={heading + ' mb-3'} id="dashboard-tasks">Việc cần làm ngay</h2>
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <OpenAttemptCard attempt={openAttempt} />
                    <div className="panel space-y-2 p-4">
                        <h3 className="font-semibold">Tài liệu chờ duyệt</h3>
                        <p className="text-sm text-muted">{number.format(pending.documents)} tài liệu · {number.format(pending.questions)} câu chờ duyệt</p>
                        {pending.documents > 0 && <Link href="/imports?status=pending" className={textLink + ' inline-block text-sm'}>Duyệt tài liệu</Link>}
                    </div>
                    <div className="panel space-y-2 p-4">
                        <h3 className="font-semibold">Câu chưa có đáp án</h3>
                        <p className="text-sm text-muted">{number.format(bank.unanswered)} câu cần bổ sung</p>
                        {bank.unanswered > 0 && <Link href="/questions?status=unanswered" className={textLink + ' inline-block text-sm'}>Bổ sung đáp án</Link>}
                    </div>
                    <div className="panel space-y-2 p-4">
                        <h3 className="font-semibold">Kết quả gần nhất</h3>
                        {latestResult ? <>
                            <Link className={textLink + ' block break-words text-sm'} href={attemptUrl(latestResult.id)}>{latestResult.title}</Link>
                            <p className="text-xs text-muted">{latestResult.correct}/{latestResult.total} câu đúng · {formatExamTime(latestResult.submitted_at)}</p>
                            {latestResult.type !== 'review' && latestResult.correct < latestResult.total &&
                                <Link className={textLink + ' inline-block text-sm'} href={attemptUrl(latestResult.id) + '?status[]=incorrect&status[]=blank'}>Xem câu sai và bỏ trống</Link>}
                        </> : <p className="text-sm text-muted">Chưa có lượt làm đã nộp.</p>}
                    </div>
                </div>
            </section>

            <section className="panel p-5 sm:p-6" aria-labelledby="dashboard-bank">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <h2 className={heading} id="dashboard-bank">Ngân hàng câu hỏi</h2>
                    <Link href="/questions" className={textLink + ' text-sm'}>Mở ngân hàng</Link>
                </div>
                <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    {bankStatuses.map((status) => <Link key={status} href={'/questions?status=' + status}
                        className="rounded-lg border border-line bg-paper px-3 py-2 hover:border-pine">
                        <span className="block text-xl font-semibold tabular-nums text-pine">{number.format(bank[status])}</span>
                        <span className="flex items-center gap-2 text-xs text-muted sm:text-sm"><LegendDot color={statusColors[status]} />{statuses[status]}</span>
                    </Link>)}
                </div>
                <TopicChart topics={topics} />
            </section>

            <section aria-labelledby="dashboard-study">
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 id="dashboard-study" className={heading}>Hoạt động và kết quả ôn tập</h2>
                    <nav aria-label="Khoảng thời gian thống kê" className="flex flex-wrap gap-1 rounded-lg border border-line bg-white p-1">
                        {[7, 30, 90].map((period) => <Link key={period} href="/" data={{ days: period, type }}
                            preserveScroll preserveState aria-current={days === period ? 'true' : undefined}
                            className={'rounded-md px-3 py-1.5 text-sm font-semibold ' + (days === period ? 'bg-mist text-pine' : 'text-muted hover:bg-paper')}>
                            {period} ngày
                        </Link>)}
                    </nav>
                </div>
                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <ActivityChart buckets={activity} />
                    <section className="panel min-w-0 p-5" aria-labelledby="dashboard-results">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h3 className="font-semibold" id="dashboard-results">Kết quả các lượt làm gần đây</h3>
                            <nav className="flex flex-wrap gap-1" aria-label="Kiểu đề của biểu đồ kết quả">
                                {resultTypes.map(([value, label]) => <Link key={value} href="/" data={{ days, type: value }} preserveState preserveScroll
                                    aria-current={type === value ? 'true' : undefined}
                                    className={'rounded-md px-2 py-1 text-xs font-medium ' + (type === value ? 'bg-mist text-pine' : 'text-muted hover:bg-paper')}>{label}</Link>)}
                            </nav>
                        </div>
                        <ResultChart results={recentResults} />
                    </section>
                </div>
            </section>

            <section className="panel p-5 sm:p-6" aria-labelledby="dashboard-recent">
                <h2 id="dashboard-recent" className={heading}>Hoạt động gần đây</h2>
                {recentActivity.length === 0 ? <p className="mt-3 text-sm text-muted">Chưa có hoạt động được ghi nhận.</p> :
                    <ul className="mt-3 divide-y divide-line">
                        {recentActivity.map((event) => {
                            const series = activitySeries.find(({ key }) => key === event.kind)!;
                            return <li key={event.key} className="grid gap-1 py-3 text-sm sm:grid-cols-[8rem_minmax(0,1fr)_auto] sm:items-baseline sm:gap-3">
                                <span className="flex items-center gap-2 text-xs font-medium text-muted"><LegendDot color={series.color} />{series.action}</span>
                                <Link href={event.url} className={textLink + ' break-words'}>{event.title}</Link>
                                <span className="text-xs tabular-nums text-muted">{formatExamTime(event.time)}</span>
                            </li>;
                        })}
                    </ul>}
            </section>
        </div>
    </Shell>;
}

function attemptUrl(id: number) {
    return '/exam-attempts/' + id;
}

function OpenAttemptCard({ attempt }: { attempt: OpenAttempt | null }) {
    const expiration = attempt?.expires_at;
    const [now, setNow] = useState(Date.now);
    useEffect(() => {
        if (!expiration) return;
        setNow(Date.now());
        const timer = window.setInterval(() => setNow(Date.now()), 1000);
        return () => window.clearInterval(timer);
    }, [expiration]);
    const seconds = expiration ? Math.max(0, Math.ceil((Date.parse(expiration) - now) / 1000)) : null;
    const duration = seconds === null ? null : Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');

    return <div className="panel space-y-2 p-4">
        <h3 className="font-semibold">Bài đang làm</h3>
        {attempt ? <>
            <p className="break-words text-sm font-medium">{attempt.title}</p>
            <p className="text-xs tabular-nums text-muted">{attempt.answered}/{attempt.total} câu đã trả lời
                {seconds === 0 ? ' · Đã hết giờ' : duration && ' · Còn ' + duration}
            </p>
            <Link href={attemptUrl(attempt.id)} className={textLink + ' inline-block text-sm'}>{seconds === 0 ? 'Xem bài hết giờ' : 'Tiếp tục làm bài'}</Link>
        </> : <p className="text-sm text-muted">Chưa có lượt làm đang diễn ra.</p>}
    </div>;
}

function LegendDot({ color }: { color: string }) {
    return <span aria-hidden="true" className={'size-2.5 shrink-0 rounded-full ' + color} />;
}

function TopicChart({ topics }: { topics: Topic[] }) {
    const max = Math.max(1, ...topics.map((topic) => bankStatuses.reduce((sum, status) => sum + topic[status], 0)));

    return <div className="mt-5 border-t border-line pt-4">
        <h3 className="mb-3 font-semibold">Theo chủ đề đang sử dụng</h3>
        {topics.length === 0 ? <p className="text-sm text-muted">Chưa có chủ đề đang sử dụng.</p> : <ul className="space-y-3">
            {topics.map((topic) => {
                const total = bankStatuses.reduce((sum, status) => sum + topic[status], 0);
                return <li key={topic.id} className="grid items-center gap-x-3 gap-y-1 sm:grid-cols-[minmax(10rem,1fr)_minmax(0,2.5fr)_3rem]">
                    <Link href={'/questions?topic=' + topic.id} className={textLink + ' break-words text-sm'}>{topic.name}</Link>
                    <div className="flex h-3.5 overflow-hidden rounded-full bg-paper" role="img"
                        aria-label={bankStatuses.map((status) => statuses[status] + ' ' + topic[status]).join(', ')}>
                        {bankStatuses.filter((status) => topic[status] > 0).map((status) =>
                            <span key={status} className={statusColors[status]} style={{ width: (topic[status] / max * 100) + '%' }}
                                title={statuses[status] + ' · ' + number.format(topic[status])} />)}
                    </div>
                    <span className="text-sm tabular-nums text-muted sm:text-right">{number.format(total)} <span className="sm:sr-only">câu</span></span>
                </li>;
            })}
        </ul>}
    </div>;
}

function bucketLabel(bucket: ActivityBucket) {
    return bucket.start === bucket.end ? bucket.start : bucket.start + '–' + bucket.end;
}

function ActivityChart({ buckets }: { buckets: ActivityBucket[] }) {
    const [hidden, setHidden] = useState<ActivityKind[]>([]);
    const visible = activitySeries.filter(({ key }) => !hidden.includes(key));
    const totals = Object.fromEntries(activitySeries.map(({ key }) => [key, buckets.reduce((sum, bucket) => sum + bucket[key], 0)]));
    const peak = Math.max(0, ...buckets.flatMap((bucket) => visible.map(({ key }) => bucket[key])));
    const step = Math.max(1, Math.ceil(peak / 4));
    const max = step * 4;

    return <section className="panel min-w-0 p-5" aria-labelledby="dashboard-activity">
        <h3 id="dashboard-activity" className="font-semibold">Hoạt động theo thời gian</h3>
        <fieldset className="my-3 flex flex-wrap gap-x-3 gap-y-2">
            <legend className="sr-only">Nhóm hoạt động hiển thị</legend>
            {activitySeries.map(({ key, label, color }) => <label key={key} className="flex items-center gap-1.5 text-xs text-muted">
                <input type="checkbox" checked={!hidden.includes(key)} onChange={(event) =>
                    setHidden(event.target.checked ? hidden.filter((entry) => entry !== key) : [...hidden, key])} />
                <LegendDot color={color} />{label} <span className="font-semibold tabular-nums">({number.format(totals[key])})</span>
            </label>)}
        </fieldset>
        {visible.length > 0 && peak > 0 ? <>
            <div className="overflow-x-auto pb-1">
                <div className="grid min-w-fit grid-cols-[auto_minmax(0,1fr)] gap-x-2" aria-hidden="true">
                    <div className="relative h-32 w-7 text-right text-[10px] tabular-nums text-muted">
                        {[4, 3, 2, 1, 0].map((tick) => <span key={tick} className="absolute right-0 translate-y-1/2" style={{ bottom: tick * 25 + '%' }}>{step * tick}</span>)}
                    </div>
                    <div className="relative h-32 border-b border-line">
                        {[1, 2, 3, 4].map((tick) => <span key={tick} className="absolute inset-x-0 border-t border-line" style={{ bottom: tick * 25 + '%' }} />)}
                        <div className="relative flex h-full">
                            {buckets.map((bucket) => <div key={bucket.start} className="flex flex-1 items-end justify-center gap-px px-1">
                                {visible.map(({ key, label, color }) => <div key={key} className={'w-1/5 max-w-4 rounded-t-sm ' + color}
                                    style={{ height: (bucket[key] / max * 100) + '%' }} title={bucketLabel(bucket) + ' · ' + label + ' ' + bucket[key]} />)}
                            </div>)}
                        </div>
                    </div>
                    <div />
                    <div className="flex pt-1">
                        {buckets.map((bucket) => <span key={bucket.start} className="min-w-8 flex-1 px-0.5 text-center text-[10px] tabular-nums text-muted">{bucket.start}</span>)}
                    </div>
                </div>
            </div>
            <details className="mt-3 text-xs text-muted">
                <summary className="cursor-pointer font-medium text-pine">Xem số liệu theo kỳ</summary>
                <div className="mt-2 overflow-x-auto">
                    <table className="w-full text-left">
                        <thead><tr className="border-b border-line">
                            <th scope="col" className="p-1">Kỳ</th>
                            {visible.map(({ key, label }) => <th key={key} scope="col" className="p-1 text-right">{label}</th>)}
                        </tr></thead>
                        <tbody>{buckets.map((bucket) => <tr key={bucket.start} className="border-b border-line">
                            <th scope="row" className="whitespace-nowrap p-1 font-normal">{bucketLabel(bucket)}</th>
                            {visible.map(({ key }) => <td key={key} className="p-1 text-right tabular-nums">{number.format(bucket[key])}</td>)}
                        </tr>)}</tbody>
                    </table>
                </div>
            </details>
        </> : <p className="py-4 text-sm text-muted">{visible.length ? 'Chưa có hoạt động phù hợp trong khoảng này.' : 'Chọn ít nhất một nhóm để xem biểu đồ.'}</p>}
    </section>;
}

function ResultChart({ results }: { results: Result[] }) {
    if (results.length === 0) return <p className="mt-3 py-4 text-sm text-muted">Chưa có lượt làm đã nộp phù hợp trong khoảng này.</p>;
    return <div className="mt-3 overflow-x-auto pb-1">
        <ol className="flex min-w-max items-stretch gap-2 pt-2" aria-label="Tỷ lệ đúng từng lượt từ cũ đến mới">
            {results.map((result) => {
                const date = formatExamTime(result.submitted_at);
                const percent = result.total > 0 ? Math.round(result.correct * 100 / result.total) : 0;
                const label = result.title + ' · ' + date + ' · ' + result.correct + '/' + result.total + ' câu đúng (' + percent + '%)';
                return <li key={result.id} className="min-w-9 flex-1">
                    <Link href={attemptUrl(result.id)} title={label} aria-label={label}
                        className="group flex flex-col items-center rounded-md px-1 py-1 hover:bg-paper focus-visible:bg-paper">
                        <span aria-hidden="true" className="flex h-28 w-full items-end justify-center border-b border-line">
                            <span className="min-h-0.5 w-5 rounded-t bg-pine/75 group-hover:bg-pine group-focus-visible:bg-pine" style={{ height: percent + '%' }} />
                        </span>
                        <span aria-hidden="true" className="mt-1 text-xs font-semibold tabular-nums text-pine">{percent}%</span>
                        <span aria-hidden="true" className="text-[10px] tabular-nums text-muted">{date.slice(6, 11)}</span>
                    </Link>
                </li>;
            })}
        </ol>
    </div>;
}
