<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('topics', function (Blueprint $table): void {
            $table->boolean('detect_english')->default(false);
        });

        foreach (DB::table('topics')->whereNull('archived_at')->get(['id', 'name']) as $topic) {
            if (mb_strtolower(trim($topic->name)) === 'tiếng anh') {
                DB::table('topics')->where('id', $topic->id)->update(['detect_english' => true]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('topics', function (Blueprint $table): void {
            $table->dropColumn('detect_english');
        });
    }
};
