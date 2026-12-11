<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_question_usage', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->enum('type', ['standard', 'custom']);
            $table->unsignedBigInteger('uses');
            $table->primary(['user_id', 'question_id', 'type']);
            $table->index('question_id');
        });

        DB::table('exam_question_usage')->insertUsing(['user_id', 'question_id', 'type', 'uses'],
            DB::table('exam_questions as included')->join('exams', 'exams.id', '=', 'included.exam_id')
                ->where('exams.is_mistake_review', false)
                ->select('exams.user_id', 'included.question_id', 'exams.type')->selectRaw('COUNT(*)')
                ->groupBy('exams.user_id', 'included.question_id', 'exams.type'));

        Schema::create('exam_export_cleanup', function (Blueprint $table): void {
            $table->string('directory')->primary();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_export_cleanup');
        Schema::dropIfExists('exam_question_usage');
    }
};
