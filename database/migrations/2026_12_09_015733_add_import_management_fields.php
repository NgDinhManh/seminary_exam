<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('topics', function (Blueprint $table): void {
            $table->json('aliases')->nullable();
        });
        Schema::table('document_imports', function (Blueprint $table): void {
            $table->foreignId('default_topic_id')->nullable()->constrained('topics')->restrictOnDelete();
            $table->timestamp('archived_at')->nullable();
        });
        Schema::table('document_import_items', function (Blueprint $table): void {
            $table->string('topic_match')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('document_import_items', function (Blueprint $table): void {
            $table->dropColumn('topic_match');
        });
        Schema::table('document_imports', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('default_topic_id');
            $table->dropColumn('archived_at');
        });
        Schema::table('topics', function (Blueprint $table): void {
            $table->dropColumn('aliases');
        });
    }
};
