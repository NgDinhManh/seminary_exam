<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_imports', function (Blueprint $table): void {
            $table->text('pdf_ignore_lines')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('document_imports', function (Blueprint $table): void {
            $table->dropColumn('pdf_ignore_lines');
        });
    }
};
