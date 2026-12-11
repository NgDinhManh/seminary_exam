import { DeletionButton } from './DeletionDialog';
import { deletionTitles, ExamDeletionPreview } from './Pages/ExamDeletion';
import type { ExamDeletionData } from './Pages/ExamDeletion';
import { useState } from 'react';

export function ExamDeletionButton({ exam, kind, ids, className, children }: {
    exam: number;
    kind: ExamDeletionData['kind'];
    ids?: number[];
    className: string;
    children: React.ReactNode;
}) {
    return <DeletionButton<ExamDeletionData> path={'/exams/' + exam + '/deletion'} selection={{ kind, ids }}
        title={deletionTitles[kind]} className={className}
        render={(preview, controls) => <ExamDeletionPreview preview={preview} {...controls} />}>{children}</DeletionButton>;
}

export function useExamDeletionSelection(ids: number[]) {
    const [selected, setSelected] = useState<number[]>([]);
    const visible = selected.filter((id) => ids.includes(id));

    return {
        ids: visible,
        checkbox: (id: number) => ({
            checked: visible.includes(id),
            onChange: (event: React.ChangeEvent<HTMLInputElement>) => setSelected(
                event.target.checked ? [...visible, id] : visible.filter((value) => value !== id),
            ),
        }),
    };
}

export function ExamDeletionPicker({ exam, kind, ids }: { exam: number; kind: 'attempts' | 'exports'; ids: number[] }) {
    if (ids.length === 0) return null;

    return <div className="mt-3 flex flex-wrap items-center gap-3 text-sm">
        <span aria-live="polite">Đã chọn {ids.length} lượt</span>
        <ExamDeletionButton className="button text-red-800" exam={exam} kind={kind} ids={ids}>Xem trước xóa các lượt đã chọn</ExamDeletionButton>
    </div>;
}
