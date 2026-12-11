import { Link, usePage } from '@inertiajs/react';
import ExamActions from '../ExamActions';
import ExamExport from '../ExamExport';
import { ExamDeletionButton, ExamDeletionPicker, useExamDeletionSelection } from '../ExamDeletionPicker';
import type { ExportRecord } from '../ExamExport';
import { ErrorText, Pagination, Shell } from '../components';
import type { PageList } from '../components';
import { examTypeLabel, formatExamTime } from '../examTypes';
import type { ListedExam } from '../examTypes';

type Detail = ListedExam & {
    time_limit_seconds: number | null;
    order: 'grouped' | 'shuffled' | null;
    shuffle_options: boolean | null;
    scope: 'current' | 'all' | null;
};
type Attempt = {
    id: number;
    started_at: string;
    submitted_at: string | null;
    score: number | null;
    original_score: number | null;
    status: 'open' | 'expired' | 'submitted';
    incorrect: number;
    blank: number;
};

export default function ExamDetail({ exam, topics, attempts, exports }: {
    exam: Detail;
    topics: { topic_name: string; question_count: number }[];
    attempts: PageList<Attempt> & { total: number; from: number | null };
    exports: PageList<ExportRecord> & { total: number };
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const selectedAttempts = useExamDeletionSelection(attempts.data.map((attempt) => attempt.id));
    const metadata = [
        { label: 'Kiểu đề', value: examTypeLabel[exam.type] },
        { label: 'Số câu', value: exam.question_count },
        { label: 'Tạo lúc', value: formatExamTime(exam.created_at) },
        { label: 'Thời gian cho lượt mới', value: exam.time_limit_seconds === null ? 'Không giới hạn' : Math.ceil(exam.time_limit_seconds / 60) + ' phút' },
        ...(exam.order !== null ? [{ label: 'Thứ tự câu', value: exam.order === 'shuffled' ? 'Xáo trộn toàn đề' : 'Theo nhóm chủ đề' }] : []),
        ...(exam.shuffle_options !== null ? [{ label: 'Lựa chọn A–D', value: exam.shuffle_options ? 'Xáo trộn' : 'Theo thứ tự gốc' }] : []),
        ...(exam.scope !== null ? [{ label: 'Ưu tiên ít gặp', value: exam.scope === 'all' ? 'Cả hai loại đề' : 'Theo loại đề' }] : []),
        ...(exam.archived ? [{ label: 'Trạng thái', value: 'Đã lưu trữ' }] : []),
    ];

    return <Shell title={exam.title} actions={<>
        <Link className="button" href={exam.archived ? '/exams?archived=1' : '/exams'}>Danh sách đề</Link>
        <Link className="button" href={'/exams/' + exam.id + '/questions'}>Các câu hỏi của đề</Link>
        <a className="button" href="#exam-exports">Xuất Word/PDF</a>
        <ExamActions exam={exam} includeDetails={false} />
    </>}>
        <ErrorText message={errors?.exam || errors?.review || errors?.deletion} />
        {!exam.can_delete && <p className="mb-4 text-sm text-muted">
            Để xóa đề này, hãy xóa hết {attempts.total} lượt làm và {exports.total} lượt xuất trước.
        </p>}
        <div className="mb-5 grid items-start gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
            <section className="panel p-5">
                <h2 className="mb-4 font-display text-xl font-semibold">Thông tin đề</h2>
                <dl className="grid gap-x-4 gap-y-3 text-sm sm:grid-cols-2">
                    {metadata.map(({ label, value }) => <div key={label}>
                        <dt className="text-muted">{label}</dt>
                        <dd className="font-medium">{value}</dd>
                    </div>)}
                </dl>
            </section>
            <section className="panel p-5">
                <h2 className="mb-3 font-display text-xl font-semibold">Chủ đề trong đề</h2>
                <ul className="divide-y divide-line">
                    {topics.map((topic) => <li key={topic.topic_name} className="flex justify-between gap-3 py-2 text-sm">
                        <span className="font-medium">{topic.topic_name}</span>
                        <span className="shrink-0 text-muted">{topic.question_count} câu</span>
                    </li>)}
                </ul>
            </section>
        </div>
        <section className="panel p-5">
            <h2 className="font-display text-xl font-semibold">Các lượt làm đề</h2>
            {exam.unanswered_count > 0 ? <p className="mt-3 text-sm text-muted">
                Còn {exam.unanswered_count} câu chưa có đáp án. Hãy bổ sung toàn bộ đáp án để làm đề online.
            </p> : attempts.total === 0 && <p className="mt-3 text-sm text-muted">Đề chưa có lượt làm.</p>}
            <ExamDeletionPicker exam={exam.id} kind="attempts" ids={selectedAttempts.ids} />
            <Pagination page={attempts} position="top" label="Phân trang lượt làm" />
            <ul className="divide-y divide-line">
                {attempts.data.map((attempt, index) => <li key={attempt.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div className="text-sm">
                        <label className="flex items-center gap-2 font-medium">
                            <input type="checkbox" {...selectedAttempts.checkbox(attempt.id)} />
                            Lượt {attempts.total - (attempts.from ?? 1) + 1 - index}
                        </label>
                        <p className="mt-1 text-muted">
                            Làm lúc {formatExamTime(attempt.started_at)} - Điểm {attempt.score !== null ? attempt.score + '/' + exam.question_count : attempt.status === 'expired' ? 'Hết giờ' : 'Đang làm'}
                        </p>
                        {attempt.original_score !== null && attempt.original_score !== attempt.score &&
                            <p className="mt-1 text-muted">Điểm lúc nộp {attempt.original_score}/{exam.question_count}</p>}
                        {attempt.submitted_at && <p className="mt-1 text-muted">Nộp lúc {formatExamTime(attempt.submitted_at)}</p>}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {exam.type !== 'review' && attempt.status !== 'open' && <>
                            {attempt.incorrect > 0 && <Link className="button" as="button" method="post" href={'/exam-attempts/' + attempt.id + '/mistakes'}>Ôn câu sai ({attempt.incorrect})</Link>}
                            {attempt.blank > 0 && <Link className="button" as="button" method="post" href={'/exam-attempts/' + attempt.id + '/mistakes'} data={{ kind: 'blank' }}>Ôn câu bỏ trống ({attempt.blank})</Link>}
                            {attempt.incorrect > 0 && attempt.blank > 0 && <Link className="button" as="button" method="post" href={'/exam-attempts/' + attempt.id + '/mistakes'} data={{ kind: 'both' }}>Ôn cả hai nhóm</Link>}
                        </>}
                        {(exam.type !== 'review' || attempt.status !== 'open') && <Link className="button" href={'/exam-attempts/' + attempt.id}>{attempt.status === 'open' ? 'Tiếp tục làm' : 'Xem kết quả'}</Link>}
                        <ExamDeletionButton className="button text-red-800" exam={exam.id} kind="attempts" ids={[attempt.id]}>
                            {attempt.status === 'open' ? 'Bỏ lượt đang làm' : 'Xóa lượt làm'}
                        </ExamDeletionButton>
                    </div>
                </li>)}
            </ul>
            <Pagination page={attempts} label="Phân trang lượt làm" />
        </section>
        <ExamExport exam={exam.id} exports={exports} />
    </Shell>;
}
