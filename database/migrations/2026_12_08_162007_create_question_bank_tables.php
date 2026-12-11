<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->restrictOnDelete();
            $table->enum('status', ['draft', 'ready', 'archived'])->default('draft');
            $table->timestamps();

            $table->index(['topic_id', 'status']);
        });

        Schema::create('question_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->text('prompt');
            $table->text('option_a')->nullable();
            $table->text('option_b')->nullable();
            $table->text('option_c')->nullable();
            $table->text('option_d')->nullable();
            $table->enum('correct_option', ['A', 'B', 'C', 'D'])->nullable();
            $table->text('explanation')->nullable();
            $table->text('reference')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['question_id', 'version']);
            $table->unique(['question_id', 'id']);
        });

        Schema::create('answer_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_revision_id')->constrained()->restrictOnDelete();
            $table->enum('previous_correct_option', ['A', 'B', 'C', 'D']);
            $table->enum('correct_option', ['A', 'B', 'C', 'D']);
            $table->text('reason');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['question_revision_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('answer_corrections');
        Schema::dropIfExists('question_revisions');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('topics');
    }
};
