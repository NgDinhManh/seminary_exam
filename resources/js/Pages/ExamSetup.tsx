import { Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ExportOptions } from '../ExamExport';
import type { ExportFormat, ExportLayout } from '../ExamExport';
import { ErrorText, Shell } from '../components';
import type { Topic } from '../components';

type ExamTopic = Topic & { available: number; unanswered: number };
type Settings = {
    type: 'custom' | 'standard';
    mode: 'total' | 'quota';
    topics: { topic_id: number; count: number | '' | null }[];
    total: number | '';
    minutes: number | '' | null;
    scope: 'current' | 'all';
    order: 'grouped' | 'shuffled';
    shuffle_options: boolean;
};
type Template = { id: number; name: string; settings: Settings };

export default function ExamSetup({ topics, templates, selectedTemplate }: { topics: ExamTopic[]; templates: Template[]; selectedTemplate: number | null }) {
    const params = new URLSearchParams(usePage().url.split('?')[1]);
    const template = templates.find((item) => item.id === selectedTemplate);
    const creatingTemplate = params.has('standard');
    const form = useForm<Settings & { title: string; name: string; template_id: number | null; delivery: 'online' | 'print'; format: ExportFormat; layout: ExportLayout; allow_unanswered: boolean }>({
        type: creatingTemplate ? 'standard' : 'custom', mode: creatingTemplate ? 'quota' : 'total',
        topics: [], total: 10, minutes: '', scope: 'current', order: 'grouped', shuffle_options: true,
        ...template?.settings, title: '', name: template?.name ?? '', template_id: template?.id ?? null,
        delivery: 'online', format: 'pdf', layout: 'questions_only', allow_unanswered: false,
    });
    const [savingTemplate, setSavingTemplate] = useState(creatingTemplate || params.has('edit'));
    const errors = form.errors as Record<string, string>;
    const standard = form.data.type === 'standard';
    const quota = form.data.mode === 'quota';
    const total = quota ? form.data.topics.reduce((sum, topic) => sum + Number(topic.count ?? 0), 0) : Number(form.data.total);
    const print = form.data.delivery === 'print';
    const includeUnanswered = print && form.data.allow_unanswered;
    const available = topics.filter((topic) => form.data.topics.some((selected) => selected.topic_id === topic.id))
        .reduce((sum, topic) => sum + topic.available + (includeUnanswered ? topic.unanswered : 0), 0);

    function loadTemplate(id: string) {
        const template = templates.find((entry) => String(entry.id) === id);
        form.clearErrors();
        if (template) {
            form.setData({ ...form.data, ...template.settings, name: template.name, template_id: template.id });
            setSavingTemplate(false);
        } else {
            form.setData('template_id', null);
        }
    }

    function toggleTopic(id: number) {
        const selected = form.data.topics.some((topic) => topic.topic_id === id);
        form.setData('topics', selected
            ? form.data.topics.filter((topic) => topic.topic_id !== id)
            : [...form.data.topics, { topic_id: id, count: '' }]);
    }

    return <Shell title="Tạo đề ôn tập" actions={<>
        <Link className="button" href="/exam-templates">Mẫu đề chuẩn</Link>
        <Link className="button" href="/exams">Danh sách đề</Link>
    </>}>
        <form className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]" onSubmit={(event) => {
            event.preventDefault();
            form.post('/exams');
        }}>
            <div className="space-y-4">
                <section className="panel grid gap-4 p-5 sm:grid-cols-2">
                    <label className="label">Loại đề
                        <select className="control" value={form.data.type} onChange={(event) => {
                            const type = event.target.value as Settings['type'];
                            form.setData({ ...form.data, type, mode: type === 'standard' ? 'quota' : 'total', template_id: null });
                            form.clearErrors();
                        }}>
                            <option value="custom">Đề ôn tập tùy chọn</option>
                            <option value="standard">Đề chuẩn 100 câu</option>
                        </select>
                    </label>
                    <label className="label">Mẫu đề chuẩn
                        <select className="control" value={form.data.template_id ?? ''} onChange={(event) => loadTemplate(event.target.value)}>
                            <option value="">Chọn cấu hình đã lưu</option>
                            {templates.map((template) => <option key={template.id} value={template.id}>{template.name}</option>)}
                        </select>
                        <ErrorText message={errors.template_id} />
                    </label>
                </section>

                <section className="panel p-5">
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <h2 className="font-display text-xl font-semibold">Chủ đề</h2>
                        {!standard && <label className="flex items-center gap-2 text-sm font-medium">
                            <input type="checkbox" checked={quota} onChange={(event) => form.setData('mode', event.target.checked ? 'quota' : 'total')} />
                            Đặt số câu theo từng chủ đề
                        </label>}
                    </div>
                    <div className="divide-y divide-line">
                        {topics.map((topic) => {
                            const index = form.data.topics.findIndex((entry) => entry.topic_id === topic.id);
                            const selected = index !== -1;
                            return <div key={topic.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                <label className="flex items-center gap-3 text-sm font-medium">
                                    <input type="checkbox" checked={selected} onChange={() => toggleTopic(topic.id)} />
                                    <span>{topic.name} <span className="ml-1 font-normal text-muted">{topic.available} câu sẵn sàng{print && topic.unanswered > 0 && ' · ' + topic.unanswered + ' chưa có đáp án'}</span></span>
                                </label>
                                {quota && selected && <label className="label w-28">
                                    <span className="sr-only">Số câu {topic.name}</span>
                                    <input className="control mt-0" type="number" min={1} value={form.data.topics[index].count ?? ''}
                                        onChange={(event) => {
                                            const count = event.target.value ? Number(event.target.value) : '';
                                            form.setData('topics', form.data.topics.map((entry, i) => i === index ? { ...entry, count } : entry));
                                        }} />
                                    <ErrorText message={errors['topics.' + index + '.count']} />
                                </label>}
                            </div>;
                        })}
                    </div>
                    {topics.length === 0 && <Link href="/topics" className="text-sm font-semibold text-pine underline">Thêm chủ đề để tạo đề</Link>}
                    {form.data.topics.some((topic) => !topics.some((active) => active.id === topic.topic_id)) && <div className="mt-3 text-sm text-amber-900">
                        Mẫu có chủ đề đã lưu trữ hoặc không còn tồn tại.
                        <button type="button" className="ml-2 font-semibold underline"
                            onClick={() => form.setData('topics', form.data.topics.filter((topic) => topics.some((active) => active.id === topic.topic_id)))}>
                            Bỏ các chủ đề đó khỏi cấu hình
                        </button>
                    </div>}
                    <ErrorText message={errors.topics || Object.entries(errors).find(([field]) => field.endsWith('.topic_id'))?.[1]} />
                </section>
            </div>

            <section className="panel space-y-4 p-5">
                <h2 className="font-display text-xl font-semibold">Cấu hình bài làm</h2>
                <label className="label">Tên đề (tùy chọn)
                    <input className="control" maxLength={150} placeholder="Ví dụ: Ôn Giáo lý tuần 1" value={form.data.title}
                        onChange={(event) => form.setData('title', event.target.value)} />
                    <ErrorText message={errors.title} />
                </label>
                <div className="grid grid-cols-2 gap-3">
                    <label className="label">Số câu
                        <input className="control" type="number" min={1} readOnly={quota}
                            value={quota ? total : form.data.total}
                            onChange={(event) => form.setData('total', event.target.value ? Number(event.target.value) : '')} />
                    </label>
                    <label className="label">Thời gian (phút)
                        <input className="control" type="number" min={1} placeholder="Tùy chọn" value={form.data.minutes ?? ''}
                            onChange={(event) => form.setData('minutes', event.target.value ? Number(event.target.value) : '')} />
                    </label>
                </div>
                <ErrorText message={errors.total || errors.minutes || errors.availability} />
                <label className="label">Ưu tiên câu ít gặp
                    <select className="control" value={form.data.scope} onChange={(event) => form.setData('scope', event.target.value as Settings['scope'])}>
                        <option value="current">Trong loại đề đang chọn</option>
                        <option value="all">Trong cả hai loại đề</option>
                    </select>
                </label>
                <label className="label">Thứ tự câu
                    <select className="control" value={form.data.order} onChange={(event) => form.setData('order', event.target.value as Settings['order'])}>
                        <option value="grouped">Theo nhóm chủ đề</option>
                        <option value="shuffled">Xáo trộn toàn đề</option>
                    </select>
                </label>
                <label className="flex items-center gap-2 text-sm font-medium">
                    <input type="checkbox" checked={form.data.shuffle_options} onChange={(event) => form.setData('shuffle_options', event.target.checked)} />
                    Xáo trộn lựa chọn A–D
                </label>
                <p className="text-sm text-muted">{available} câu đủ điều kiện trong các chủ đề đã chọn</p>
                <label className="label">Cách sử dụng
                    <select className="control" value={form.data.delivery} onChange={(event) => form.setData('delivery', event.target.value as 'online' | 'print')}>
                        <option value="online">Làm online</option>
                        <option value="print">Xuất đề để in</option>
                    </select>
                </label>
                {print && <label className="flex items-start gap-2 text-sm font-medium">
                    <input type="checkbox" checked={includeUnanswered} onChange={(event) => form.setData('allow_unanswered', event.target.checked)} />
                    Cho phép lấy câu chưa có đáp án
                </label>}
                {print && <ExportOptions format={form.data.format} layout={form.data.layout} errors={errors}
                    onFormat={(value) => form.setData('format', value)} onLayout={(value) => form.setData('layout', value)} />}
                <ErrorText message={errors.export} />
                <button className="button button-primary w-full" disabled={form.processing}>
                    {form.data.delivery === 'print' ? (form.processing ? 'Đang tạo file…' : 'Tạo đề và xuất file') : 'Tạo đề và bắt đầu'}
                </button>
                {standard && (savingTemplate ? <div className="space-y-2 border-t border-line pt-3">
                    <label className="label">Tên mẫu đề
                        <input className="control" maxLength={150} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                        <ErrorText message={errors.name} />
                    </label>
                    {form.data.template_id !== null && <button type="button" className="button w-full" disabled={form.processing}
                        onClick={() => form.patch('/exam-templates/' + form.data.template_id, { preserveScroll: true, onSuccess: () => setSavingTemplate(false) })}>
                        Cập nhật mẫu đang dùng
                    </button>}
                    <button type="button" className="button w-full" disabled={form.processing}
                        onClick={() => form.post('/exam-templates', { preserveScroll: true, onSuccess: () => setSavingTemplate(false) })}>
                        {form.data.template_id !== null ? 'Lưu thành mẫu mới' : 'Lưu mẫu'}
                    </button>
                </div> : <button type="button" className="button w-full" onClick={() => setSavingTemplate(true)}>Lưu làm mẫu đề chuẩn</button>)}
            </section>
        </form>
    </Shell>;
}
