import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ErrorText, options, Shell } from '../components';
import { formatExamTime } from '../examTypes';
import type { Letter } from '../examTypes';

type Revision = {
    id: number;
    prompt: string;
    options: Record<Letter, string | null>;
    correct_option: Letter | null;
    answer_version: string;
    can_correct: boolean;
};
type Correction = { id: number; previous_correct_option: Letter | null; correct_option: Letter; reason: string; created_at: string };

export default function QuestionCorrection({ questionId, revision, revisions, history }: {
    questionId: number;
    revision: Revision;
    revisions: { id: number; version: number; created_at: string }[];
    history: Correction[];
}) {
    const url = '/questions/' + questionId;
    const correctionUrl = url + '/correction';
    const { errors } = usePage().props;

    return <Shell title={revision.correct_option === null ? 'Bổ sung đáp án' : 'Đính chính đáp án'} actions={<>
        <Link href="/questions" className="button">Về ngân hàng</Link>
        <Link href={url + '/edit'} className="button">Sửa câu hỏi</Link>
    </>}>
        <div className="max-w-4xl space-y-4">
            <section className="panel space-y-4 p-5">
                <label className="label max-w-sm">Phiên bản câu hỏi
                    <select className="control" value={revision.id} onChange={(event) =>
                        router.get(correctionUrl, { revision: event.target.value })
                    }>
                        {revisions.map((entry, index) => <option key={entry.id} value={entry.id}>
                            Phiên bản {entry.version}{index === 0 ? ' (mới nhất)' : ''} · {formatExamTime(entry.created_at)}
                        </option>)}
                    </select>
                </label>
                <h2 className="whitespace-pre-wrap font-display text-lg font-semibold">{revision.prompt}</h2>
                <ul className="space-y-1 text-sm">
                    {options.map((letter) => <li key={letter} className={'whitespace-pre-wrap rounded-md px-3 py-2 ' +
                        (letter === revision.correct_option ? 'bg-mist text-pine' : '')}>
                        <strong>{letter}.</strong> {revision.options[letter] ?? 'Chưa có nội dung'}
                        {letter === revision.correct_option && <span className="ml-2 font-semibold">Đáp án hiện tại</span>}
                    </li>)}
                </ul>
            </section>
            <ErrorText message={errors.answer_version} />
            {revision.can_correct
                ? <CorrectionForm key={revision.answer_version} revision={revision} url={correctionUrl} />
                : <p className="panel p-5 text-sm text-muted">Phiên bản này cần có đủ bốn lựa chọn để cập nhật đáp án.</p>}
            {history.length > 0 && <section className="panel p-5">
                <h2 className="font-display text-lg font-semibold">Lịch sử đính chính</h2>
                <ul className="mt-3 divide-y divide-line">
                    {history.map((entry) => <li key={entry.id} className="space-y-1 py-3 text-sm">
                        <p className="font-semibold">{entry.previous_correct_option ?? 'Chưa có đáp án'} → {entry.correct_option} · {formatExamTime(entry.created_at)}</p>
                        <p className="whitespace-pre-wrap text-muted">{entry.reason}</p>
                    </li>)}
                </ul>
            </section>}
        </div>
    </Shell>;
}

function CorrectionForm({ revision, url }: { revision: Revision; url: string }) {
    const form = useForm({
        revision_id: revision.id,
        answer_version: revision.answer_version,
        correct_option: '',
        reason: '',
    });

    return <form className="panel space-y-4 p-5" onSubmit={(event) => {
        event.preventDefault();
        form.post(url, { preserveScroll: true });
    }}>
        <p className="text-sm text-muted">Đáp án mới áp dụng cho các đề dùng phiên bản này. Kết quả bài đã nộp sẽ được tính lại.</p>
        <label className="label">Đáp án đúng mới
            <select className="control" required value={form.data.correct_option} onChange={(event) => form.setData('correct_option', event.target.value)}>
                <option value="">Chọn đáp án đúng</option>
                {options.map((letter) => <option key={letter} value={letter} disabled={letter === revision.correct_option}>{letter}</option>)}
            </select>
            <ErrorText message={form.errors.correct_option} />
        </label>
        <label className="label">{revision.correct_option === null ? 'Nguồn hoặc lý do xác nhận đáp án' : 'Lý do đính chính'}
            <textarea className="control" rows={3} required maxLength={1000} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} />
            <ErrorText message={form.errors.reason} />
        </label>
        <button className="button button-primary" disabled={form.processing}>{revision.correct_option === null ? 'Lưu đáp án' : 'Lưu đính chính'}</button>
    </form>;
}
