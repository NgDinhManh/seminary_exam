import { useForm } from '@inertiajs/react';
import { ExamDeletionButton, ExamDeletionPicker, useExamDeletionSelection } from './ExamDeletionPicker';
import { ErrorText, Pagination } from './components';
import type { PageList } from './components';
import { formatExamTime } from './examTypes';

export type ExportFormat = 'pdf' | 'docx';
export type ExportLayout = 'questions_only' | 'answer_key_at_end' | 'separate_answer_key';

export type ExportRecord = {
    id: number;
    format: ExportFormat;
    layout: ExportLayout;
    created_at: string;
    files: { part: 'exam' | 'answer_key'; name: string }[];
};

const formats = { pdf: 'PDF', docx: 'Word (.docx)' } as const;
const layouts = {
    questions_only: 'Chỉ có đề',
    answer_key_at_end: 'Đề kèm đáp án ở cuối',
    separate_answer_key: 'Đề và đáp án thành hai file',
} as const;

export function ExportOptions({ format, layout, onFormat, onLayout, errors }: {
    format: ExportFormat;
    layout: ExportLayout;
    onFormat: (format: ExportFormat) => void;
    onLayout: (layout: ExportLayout) => void;
    errors?: { format?: string; layout?: string };
}) {
    return <>
        <label className="label">Định dạng file
            <select className="control" value={format} onChange={(event) => onFormat(event.target.value as ExportFormat)}>
                {Object.entries(formats).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
            </select>
            <ErrorText message={errors?.format} />
        </label>
        <label className="label">Bố cục bản in
            <select className="control" value={layout} onChange={(event) => onLayout(event.target.value as ExportLayout)}>
                {Object.entries(layouts).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
            </select>
            <ErrorText message={errors?.layout} />
        </label>
    </>;
}

export default function ExamExport({ exam, exports }: { exam: number; exports: PageList<ExportRecord> }) {
    const form = useForm<{ format: ExportFormat; layout: ExportLayout }>({ format: 'pdf', layout: 'questions_only' });
    const errors = form.errors as Record<string, string>;
    const selectedExports = useExamDeletionSelection(exports.data.map((record) => record.id));

    return <section id="exam-exports" className="panel mt-5 scroll-mt-5 p-5 sm:p-7">
        <h2 className="font-display text-xl font-semibold">Các lượt xuất</h2>
        <form className="mt-4 grid items-start gap-3 sm:grid-cols-[1fr_1.4fr_auto]" onSubmit={(event) => {
            event.preventDefault();
            form.post('/exams/' + exam + '/exports');
        }}>
            <ExportOptions format={form.data.format} layout={form.data.layout} errors={errors}
                onFormat={(value) => form.setData('format', value)} onLayout={(value) => form.setData('layout', value)} />
            <button className="button button-primary sm:mt-7" disabled={form.processing}>{form.processing ? 'Đang xuất…' : 'Xuất đề'}</button>
        </form>
        <ErrorText message={errors.export} />
        {exports.data.length === 0 && <p className="mt-5 text-sm text-muted">Đề chưa có bản xuất.</p>}
        <ExamDeletionPicker exam={exam} kind="exports" ids={selectedExports.ids} />
        <Pagination page={exports} position="top" label="Phân trang lượt xuất" />
        <ul className="mt-3 divide-y divide-line">
            {exports.data.map((record) => <li key={record.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                <div>
                    <label className="flex items-center gap-2 text-sm font-semibold">
                        <input type="checkbox" {...selectedExports.checkbox(record.id)} aria-label={'Chọn lượt xuất lúc ' + formatExamTime(record.created_at)} />
                        {formats[record.format]} · {layouts[record.layout]}
                    </label>
                    <p className="mt-1 text-sm text-muted">{formatExamTime(record.created_at)}</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {record.files.map((file) => <a className="button" key={file.part} title={file.name}
                        href={'/exams/' + exam + '/exports/' + record.id + '/' + file.part}>
                        {file.part === 'answer_key' ? 'Tải đáp án' : 'Tải đề'}
                    </a>)}
                    <ExamDeletionButton className="button text-red-800" exam={exam} kind="exports" ids={[record.id]}>Xóa lượt xuất</ExamDeletionButton>
                </div>
            </li>)}
        </ul>
        <Pagination page={exports} label="Phân trang lượt xuất" />
    </section>;
}
