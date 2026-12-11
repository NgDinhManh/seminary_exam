import { Link, useForm } from '@inertiajs/react';
import { ErrorText, Shell } from '../components';

type Exam = { id: number; title: string; minutes: number | null; order: 'grouped' | 'shuffled'; shuffle_options: boolean };

export default function ExamEdit({ exam }: { exam: Exam }) {
    const form = useForm({ title: exam.title, minutes: exam.minutes ?? '', order: exam.order, shuffle_options: exam.shuffle_options });
    const changedOrder = form.data.order !== exam.order || form.data.shuffle_options !== exam.shuffle_options;

    return <Shell title="Sửa cấu hình đề" actions={<Link className="button" href="/exams">Danh sách đề</Link>}>
        <form className="panel max-w-2xl space-y-4 p-5 sm:p-7" onSubmit={(event) => {
            event.preventDefault();
            form.patch('/exams/' + exam.id);
        }}>
            <label className="label">Tên đề
                <input className="control" required maxLength={150} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} />
                <ErrorText message={form.errors.title} />
            </label>
            <label className="label">Thời gian cho lượt làm mới (phút)
                <input className="control" type="number" min={1} max={1440} placeholder="Không giới hạn" value={form.data.minutes}
                    onChange={(event) => form.setData('minutes', event.target.value ? Number(event.target.value) : '')} />
                <ErrorText message={form.errors.minutes} />
            </label>
            <label className="label">Thứ tự câu
                <select className="control" value={form.data.order} onChange={(event) => form.setData('order', event.target.value as Exam['order'])}>
                    <option value="grouped">Theo nhóm chủ đề</option>
                    <option value="shuffled">Xáo trộn toàn đề</option>
                </select>
                <ErrorText message={form.errors.order} />
            </label>
            <label className="flex items-center gap-2 text-sm font-medium">
                <input type="checkbox" checked={form.data.shuffle_options} onChange={(event) => form.setData('shuffle_options', event.target.checked)} />
                Xáo trộn lựa chọn A–D
            </label>
            <p className="text-sm text-muted">{changedOrder
                ? 'Khi đề đã có lượt làm hoặc bản xuất, thứ tự mới sẽ được lưu thành một bản đề riêng với cùng bộ câu hỏi.'
                : 'Các lượt đã bắt đầu giữ thời hạn của từng lượt.'}</p>
            <button className="button button-primary" disabled={form.processing}>Lưu cấu hình</button>
        </form>
    </Shell>;
}
