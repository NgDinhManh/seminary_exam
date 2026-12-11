import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ErrorText, Shell } from '../components';

type TopicRow = { id: number; name: string; position: number; archived_at: string | null; ready_count: number; aliases: string[]; detect_english: boolean };

function TopicForm({ topic, alternatives }: { topic?: TopicRow; alternatives: TopicRow[] }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const form = useForm({
        name: topic?.name ?? '',
        position: String(topic?.position ?? 0),
        archived: Boolean(topic?.archived_at),
        detect_english: topic?.detect_english ?? false,
        aliases: topic?.aliases.join('\n') ?? '',
    });
    const mover = useForm({ topic_id: '' });
    const [isDeleting, setDeleting] = useState(false);

    function deleteTopic() {
        if (!topic || !window.confirm('Xóa chủ đề “' + topic.name + '”?')) return;
        setDeleting(true);
        router.delete('/topics/' + topic.id, { preserveScroll: true, onFinish: () => setDeleting(false) });
    }

    return <article className="panel p-4 sm:p-5">
        <form onSubmit={(event) => {
            event.preventDefault();
            if (topic) form.patch('/topics/' + topic.id, { preserveScroll: true, onSuccess: () => form.setDefaults() });
            else form.post('/topics', { onSuccess: () => form.reset() });
        }}>
            {!topic && <h2 className="mb-4 font-display text-xl font-semibold">Thêm chủ đề</h2>}
            <div className="grid items-start gap-4 sm:grid-cols-[minmax(0,1fr)_8rem_auto]">
                <label className="label">Tên chủ đề
                    <input className="control" required maxLength={150} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                    <ErrorText message={form.errors.name} />
                </label>
                <label className="label">Thứ tự
                    <input className="control" type="number" min={0} required value={form.data.position} onChange={(event) => form.setData('position', event.target.value)} />
                    <ErrorText message={form.errors.position} />
                </label>
                <button className={'button sm:mt-7 ' + (!topic ? 'button-primary' : '')} disabled={form.processing || (Boolean(topic) && !form.isDirty)}>
                    {topic ? 'Lưu thay đổi' : 'Thêm chủ đề'}
                </button>
            </div>
            <label className="label mt-4">Từ viết tắt hoặc cụm nhận diện
                <textarea className="control" rows={5} maxLength={2000} placeholder="Ví dụ: GLHTCG, SGLHTCG" value={form.data.aliases} onChange={(event) => form.setData('aliases', event.target.value)} />
                <span className="mt-1 block text-xs font-normal text-muted">Nhập mỗi cụm trên một dòng hoặc ngăn cách bằng dấu phẩy.</span>
                <ErrorText message={form.errors.aliases} />
            </label>
            <label className="mt-4 flex items-center gap-2 text-sm font-medium text-ink">
                <input type="checkbox" checked={form.data.detect_english} onChange={(event) => form.setData('detect_english', event.target.checked)} />
                Tự nhận diện câu tiếng Anh khi nhập Word
            </label>
            <ErrorText message={form.errors.detect_english} />
            {topic && <div className="mt-3 flex flex-wrap items-center justify-between gap-3 text-sm text-muted">
                <span>{topic.ready_count} câu sẵn sàng</span>
                <label className="flex items-center gap-2">
                    <input type="checkbox" checked={form.data.archived} onChange={(event) => form.setData('archived', event.target.checked)} />
                    Lưu trữ chủ đề
                </label>
            </div>}
        </form>
        {topic && <div className="mt-4 flex flex-wrap items-end gap-3 border-t border-line pt-4">
            {alternatives.length > 0 && <form className="flex flex-1 flex-wrap items-end gap-2" onSubmit={(event) => {
                event.preventDefault();
                if (window.confirm('Chuyển toàn bộ câu hỏi sang chủ đề đã chọn và lưu trữ chủ đề cũ?')) {
                    mover.post('/topics/' + topic.id + '/move', { preserveScroll: true, onSuccess: () => mover.reset() });
                }
            }}>
                <label className="label min-w-36 flex-1">Chuyển câu sang chủ đề
                    <select className="control" value={mover.data.topic_id} required onChange={(event) => mover.setData('topic_id', event.target.value)}>
                        <option value="">Chọn chủ đề</option>
                        {alternatives.map((option) => <option key={option.id} value={option.id}>{option.name}</option>)}
                    </select>
                    <ErrorText message={mover.errors.topic_id} />
                </label>
                <button className="button" disabled={mover.processing || !mover.data.topic_id}>Chuyển và lưu trữ</button>
            </form>}
            <button type="button" className="button" disabled={isDeleting || topic.ready_count > 0} onClick={deleteTopic}>Xóa chủ đề</button>
        </div>}
        {isDeleting && <ErrorText message={errors?.delete} />}
    </article>;
}

export default function Topics({ topics }: { topics: TopicRow[] }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const active = topics.filter((topic) => !topic.archived_at);

    return <Shell title="Chủ đề">
        <div className="max-w-4xl space-y-4">
            <ErrorText message={errors?.delete} />
            <TopicForm alternatives={[]} />
            {topics.map((topic) => <TopicForm key={topic.id + ':' + Boolean(topic.archived_at)} topic={topic} alternatives={active.filter((option) => option.id !== topic.id)} />)}
        </div>
    </Shell>;
}
