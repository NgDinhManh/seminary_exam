<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table): void {
            $table->enum('status', ['draft', 'ready', 'unanswered', 'archived'])->default('draft')->change();
        });
        Schema::table('exam_questions', function (Blueprint $table): void {
            $table->enum('correct_option_at_creation', ['A', 'B', 'C', 'D'])->nullable()->change();
        });
        Schema::table('answer_corrections', function (Blueprint $table): void {
            $table->enum('previous_correct_option', ['A', 'B', 'C', 'D'])->nullable()->change();
            $table->enum('correct_option', ['A', 'B', 'C', 'D'])->change();
        });
    }

    public function down(): void
    {
        if (DB::table('questions')->where('status', 'unanswered')->exists()
            || DB::table('exam_questions')->whereNull('correct_option_at_creation')->exists()
            || DB::table('answer_corrections')->whereNull('previous_correct_option')->exists()) {
            throw new RuntimeException('Cannot roll back while records require support for unanswered questions.');
        }

        Schema::table('answer_corrections', function (Blueprint $table): void {
            $table->enum('previous_correct_option', ['A', 'B', 'C', 'D'])->change();
            $table->enum('correct_option', ['A', 'B', 'C', 'D'])->change();
        });
        Schema::table('exam_questions', function (Blueprint $table): void {
            $table->enum('correct_option_at_creation', ['A', 'B', 'C', 'D'])->change();
        });
        Schema::table('questions', function (Blueprint $table): void {
            $table->enum('status', ['draft', 'ready', 'archived'])->default('draft')->change();
        });
    }
};
