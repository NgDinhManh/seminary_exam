<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExamSchemaTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_same_question_cannot_appear_twice_in_one_exam(): void
    {
        $examId = $this->createExam(User::factory()->create()->id);
        $question = $this->examQuestionAttributes($examId);
        DB::table('exam_questions')->insert($question);

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('exam_questions')->insert([...$question, 'position' => 2]);
    }

    public function test_an_attempt_cannot_answer_a_question_from_a_different_exam(): void
    {
        $user = User::factory()->create();
        $examId = $this->createExam($user->id);
        $otherExamId = $this->createExam($user->id);
        $attemptId = DB::table('exam_attempts')->insertGetId([
            'exam_id' => $examId,
            'started_at' => '2026-01-01 09:00:00',
        ]);
        $otherQuestionId = DB::table('exam_questions')->insertGetId($this->examQuestionAttributes($otherExamId));

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('FOREIGN KEY constraint failed');

        DB::table('exam_answers')->insert([
            'exam_id' => $examId,
            'exam_attempt_id' => $attemptId,
            'exam_question_id' => $otherQuestionId,
            'selected_option' => 'A',
        ]);
    }

    private function createExam(int $userId): int
    {
        return DB::table('exams')->insertGetId([
            'user_id' => $userId,
            'title' => 'Practice exam',
            'type' => 'custom',
            'settings' => '{}',
        ]);
    }

    /**
     * @return array{exam_id: int, question_id: int, question_revision_id: int, topic_name: string, position: int, option_order: string, correct_option_at_creation: string}
     */
    private function examQuestionAttributes(int $examId): array
    {
        $topicId = DB::table('topics')->insertGetId(['name' => 'Scripture']);
        $questionId = DB::table('questions')->insertGetId(['topic_id' => $topicId]);
        $revisionId = DB::table('question_revisions')->insertGetId([
            'question_id' => $questionId,
            'version' => 1,
            'prompt' => 'Which option is correct?',
            'option_a' => 'First choice',
            'option_b' => 'Second choice',
            'option_c' => 'Third choice',
            'option_d' => 'Fourth choice',
            'correct_option' => 'A',
        ]);

        return [
            'exam_id' => $examId,
            'question_id' => $questionId,
            'question_revision_id' => $revisionId,
            'topic_name' => 'Scripture',
            'position' => 1,
            'option_order' => '["C","A","B","D"]',
            'correct_option_at_creation' => 'A',
        ];
    }
}
