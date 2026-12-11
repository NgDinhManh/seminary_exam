<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('original_name');
            $table->string('storage_path');
            $table->enum('format', ['docx', 'pdf']);
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('document_import_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_import_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('question_revision_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->string('source_number')->nullable();
            $table->json('candidate');
            $table->json('issues')->nullable();
            $table->enum('status', ['pending', 'accepted', 'skipped'])->default('pending');
            $table->timestamps();

            $table->unique(['document_import_id', 'position']);
        });

        Schema::create('exam_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->restrictOnDelete();
            $table->enum('format', ['docx', 'pdf']);
            $table->enum('layout', ['questions_only', 'answer_key_at_end', 'separate_answer_key']);
            $table->json('files');
            $table->json('answer_key')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['exam_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_exports');
        Schema::dropIfExists('document_import_items');
        Schema::dropIfExists('document_imports');
    }
};
