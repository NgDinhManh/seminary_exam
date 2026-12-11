import { Link, router } from '@inertiajs/react';
import type { ListedExam } from './examTypes';
import { ExamDeletionButton } from './ExamDeletionPicker';

const item = 'block w-full rounded-md px-3 py-2 text-left text-sm font-medium text-ink hover:bg-mist';

export default function ExamActions({ exam, includeDetails = true }: { exam: ListedExam; includeDetails?: boolean }) {
    const url = '/exams/' + exam.id;

    return <details data-dropdown="actions" name="exam-actions" className="relative justify-self-end">
        <summary className="button cursor-pointer list-none [&::-webkit-details-marker]:hidden" aria-label={'Thao tác cho ' + exam.title}>
            Thao tác <span aria-hidden="true" className="ml-1">▾</span>
        </summary>
        <div className="panel absolute right-0 z-40 mt-2 w-48 p-1 shadow-md">
            {includeDetails && <Link className={item} href={url}>Xem chi tiết</Link>}
            {exam.unanswered_count === 0 && (exam.open_attempt_id !== null ? (
                <Link className={item} href={'/exam-attempts/' + exam.open_attempt_id}>Tiếp tục làm</Link>
            ) : !exam.archived && (
                <Link className={item} as="button" method="post" href={url + '/retry'}>{exam.has_attempts || exam.type === 'review' ? 'Làm lại cùng đề' : 'Bắt đầu'}</Link>
            ))}
            {!exam.archived && <Link className={item} href={url + '/edit'}>Sửa cấu hình</Link>}
            <button type="button" className={item} onClick={() => {
                router.patch(url + '/archive', { archived: !exam.archived }, { preserveScroll: includeDetails });
            }}>{exam.archived ? 'Khôi phục' : 'Lưu trữ'}</button>
            {exam.can_delete && <ExamDeletionButton className={item + ' text-red-800'} exam={exam.id} kind="exam">Xóa đề</ExamDeletionButton>}
        </div>
    </details>;
}
