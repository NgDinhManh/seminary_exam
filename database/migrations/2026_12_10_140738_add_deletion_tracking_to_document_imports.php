<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_imports', function (Blueprint $table): void {
            $table->timestamp('deleted_at')->nullable();
        });
        Schema::create('import_file_cleanup', function (Blueprint $table): void {
            $table->string('path')->primary();
        });
    }

    public function down(): void
    {
        if (DB::table('document_imports')->whereNotNull('deleted_at')->exists() || DB::table('import_file_cleanup')->exists()) {
            throw new RuntimeException('Deleted import sources and outstanding cleanup must remain tracked.');
        }

        Schema::dropIfExists('import_file_cleanup');
        Schema::table('document_imports', function (Blueprint $table): void {
            $table->dropColumn('deleted_at');
        });
    }
};
