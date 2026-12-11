import { Link, router } from '@inertiajs/react';
import { Pagination, Shell } from '../components';
import type { PageList } from '../components';

type Template = { id: number; name: string; minutes: number | null; topics: { name: string; count: number }[] };

export default function ExamTemplates({ templates }: { templates: PageList<Template> }) {
    return <Shell title="Mẫu đề chuẩn 100 câu" actions={<>
        <Link className="button" href="/exams">Danh sách đề</Link>
        <Link className="button button-primary" href="/exams/create?standard=1">Tạo mẫu mới</Link>
    </>}>
        {templates.data.length === 0 && <p className="panel p-5 text-sm text-muted">Bạn chưa lưu mẫu đề chuẩn nào.</p>}
        <Pagination page={templates} position="top" />
        <div className="space-y-4">
            {templates.data.map((template) => <article key={template.id} className="panel flex flex-wrap items-start justify-between gap-4 p-5">
                <div>
                    <h2 className="font-display text-xl font-semibold">{template.name}</h2>
                    <p className="mt-1 text-sm text-muted">100 câu · {template.minutes === null ? 'Không giới hạn thời gian' : template.minutes + ' phút'}</p>
                    <ul className="mt-2 flex flex-wrap gap-2">
                        {template.topics.map((topic, index) => <li key={index} className="rounded bg-mist px-2 py-1 text-sm">{topic.name} · {topic.count} câu</li>)}
                    </ul>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Link className="button button-primary" href={'/exams/create?template=' + template.id}>Áp dụng tạo đề</Link>
                    <Link className="button" href={'/exams/create?template=' + template.id + '&edit=1'}>Sửa mẫu</Link>
                    <button type="button" className="button" onClick={() => {
                        if (window.confirm('Xóa mẫu đề ' + template.name + '?')) router.delete('/exam-templates/' + template.id, { preserveScroll: true });
                    }}>Xóa mẫu</button>
                </div>
            </article>)}
        </div>
        <Pagination page={templates} />
    </Shell>;
}
