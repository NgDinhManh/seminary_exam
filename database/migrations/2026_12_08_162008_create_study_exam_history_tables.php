<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->enum('type', ['standard', 'custom']);
            $table->json('settings');
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });

        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('exam_template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->enum('type', ['standard', 'custom']);
            $table->boolean('is_mistake_review')->default(false);
            $table->json('settings');
            $table->unsignedInteger('time_limit_seconds')->nullable();
            $table->timestamp('counted_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('exam_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('question_id');
            $table->unsignedBigInteger('question_revision_id');
            $table->string('topic_name');
            $table->unsignedInteger('position');
            $table->json('option_order');
            $table->enum('correct_option_at_creation', ['A', 'B', 'C', 'D']);

            $table->foreign(['question_id', 'question_revision_id'], 'exam_questions_revision_fk')
                ->references(['question_id', 'id'])->on('question_revisions')->restrictOnDelete();

            $table->unique(['exam_id', 'question_id']);
            $table->unique(['exam_id', 'position']);
            $table->unique(['exam_id', 'id']);
            $table->index(['question_id', 'question_revision_id']);
        });

        Schema::create('exam_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->restrictOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedInteger('original_correct_count')->nullable();
            $table->json('review_positions')->nullable();

            $table->unique(['exam_id', 'id']);
        });

        Schema::create('exam_answers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('exam_id');
            $table->unsignedBigInteger('exam_attempt_id');
            $table->unsignedBigInteger('exam_question_id');
            $table->enum('selected_option', ['A', 'B', 'C', 'D']);
            $table->boolean('was_correct_at_submission')->nullable();
            $table->timestamps();

            $table->foreign(['exam_id', 'exam_attempt_id'], 'exam_answers_attempt_fk')
                ->references(['exam_id', 'id'])->on('exam_attempts')->cascadeOnDelete();
            $table->foreign(['exam_id', 'exam_question_id'], 'exam_answers_question_fk')
                ->references(['exam_id', 'id'])->on('exam_questions')->restrictOnDelete();

            $table->unique(['exam_id', 'exam_attempt_id', 'exam_question_id']);
            $table->index(['exam_id', 'exam_question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_answers');
        Schema::dropIfExists('exam_attempts');
        Schema::dropIfExists('exam_questions');
        Schema::dropIfExists('exams');
        Schema::dropIfExists('exam_templates');
    }
};
