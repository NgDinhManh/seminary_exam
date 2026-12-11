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
            $table->timestamp('archived_at')->nullable();
        });
        DB::table('questions')->where('status', 'archived')->update([
            'status' => 'draft',
            'archived_at' => DB::raw('COALESCE(updated_at, created_at, CURRENT_TIMESTAMP)'),
        ]);
    }

    public function down(): void
    {
        DB::table('questions')->whereNotNull('archived_at')->update(['status' => 'archived']);
        Schema::table('questions', function (Blueprint $table): void {
            $table->dropColumn('archived_at');
        });
    }
};
