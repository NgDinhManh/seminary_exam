import { Link, useForm } from '@inertiajs/react';
import { ErrorText, QuestionFields, questionInput, Shell } from '../components';
import type { Topic } from '../components';

export default function QuestionEditor({ question, topics }: { question: (Record<string, string | number | null> & { id: number; answer_version: string }) | null; topics: Topic[] }) {
    const savedContent = questionInput(question ?? {});
    const form = useForm({
        ...questionInput(question ?? { topic_id: topics.length === 1 ? topics[0].id : '' }),
        ...(question && { answer_version: question.answer_version }),
    });

    const contentFields = ['prompt', 'option_a', 'option_b', 'option_c', 'option_d'] as const;
    const answerLocked = question !== null && contentFields.every((field) => form.data[field].trim() === savedContent[field].trim());
    const answerAction = savedContent.correct_option ? 'Đính chính đáp án' : 'Bổ sung đáp án';

    return <Shell title={question ? 'Sửa câu hỏi' : 'Thêm câu hỏi'} actions={<>
        <Link href="/questions" className="button">Về ngân hàng</Link>
        {question && <Link href={'/questions/' + question.id + '/correction'} className="button">{answerAction}</Link>}
    </>}>
        <form className="panel max-w-4xl p-5 sm:p-7" onSubmit={(event) => {
            event.preventDefault();
            if (question) {
                form.transform((data) => answerLocked ? { ...data, correct_option: savedContent.correct_option } : data);
                form.put('/questions/' + question.id, {
                    onSuccess: (page) => {
                        const saved = page.props.question as typeof question;
                        form.setData({ ...questionInput(saved), answer_version: saved.answer_version });
                    },
                });
            } else {
                form.post('/questions');
            }
        }}>
            <QuestionFields form={form} topics={topics} showStatus allowUnanswered={!question?.answer_known_before}
                answerReadOnly={answerLocked ? savedContent.correct_option : undefined} />
            {answerLocked && <p className="mt-3 text-sm text-muted">Dùng nút <strong>{answerAction}</strong> để cập nhật đáp án của phiên bản này.</p>}
            <ErrorText message={form.errors.answer_version} />
            {!topics.length && <Link href="/topics" className="mt-4 block text-sm font-semibold text-pine underline">Thêm chủ đề để lưu câu</Link>}
            <button className="button button-primary mt-6" disabled={form.processing || topics.length === 0}>Lưu câu hỏi</button>
        </form>
    </Shell>;
}
