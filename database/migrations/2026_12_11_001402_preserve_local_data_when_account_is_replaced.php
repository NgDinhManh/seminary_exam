<?php

use App\LocalStudyData;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['exam_templates', 'exams', 'document_imports', 'exam_question_usage'];

    public function up(): void
    {
        $this->changeOwnership(true);
    }

    public function down(): void
    {
        $this->changeOwnership(false);
    }

    private function changeOwnership(bool $nullable): void
    {
        // SQLite must disable foreign keys before rebuilding tables referenced by other tables.
        Schema::withoutForeignKeyConstraints(function () use ($nullable): void {
            DB::transaction(function () use ($nullable): void {
                foreach (self::TABLES as $name) {
                    if (! $nullable && DB::table($name)->whereNull('user_id')->exists()) {
                        throw new RuntimeException('Restore a local account before reverting: '.$name);
                    }
                    $sequence = DB::table('sqlite_sequence')->where('name', $name)->value('seq');
                    Schema::table($name, function (Blueprint $table) use ($nullable, $name): void {
                        $table->dropForeign(['user_id']);
                        $table->foreignId('user_id')->nullable($nullable)->change();
                        $table->foreign('user_id')->references('id')->on('users')
                            ->onDelete($nullable ? 'set null' : ($name === 'exam_question_usage' ? 'cascade' : 'restrict'));
                    });
                    if ($sequence !== null) {
                        DB::table('sqlite_sequence')->updateOrInsert(['name' => $name], ['seq' => $sequence]);
                    }
                    if ($nullable) {
                        DB::table($name)->whereNotIn('user_id', DB::table('users')->select('id'))->update(['user_id' => null]);
                    }
                }

                if ($nullable && DB::table('users')->count() === 1) {
                    LocalStudyData::claimOrphans((int) DB::table('users')->value('id'));
                }
                if (DB::select('PRAGMA foreign_key_check') !== []) {
                    throw new RuntimeException('SQLite foreign key check failed.');
                }
            });
        });
    }
};
