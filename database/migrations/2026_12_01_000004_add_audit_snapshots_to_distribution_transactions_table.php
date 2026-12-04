<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('distribution_transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('distribution_transactions', 'period')) {
                $table->string('period', 50)->nullable()->after('schedule_id');
                $table->index('period', 'dist_tx_period_idx');
            }
            if (! Schema::hasColumn('distribution_transactions', 'entitlement_period')) {
                $table->string('entitlement_period', 50)->nullable()->after('period');
                $table->index('entitlement_period', 'dist_tx_entitlement_period_idx');
            }
            if (! Schema::hasColumn('distribution_transactions', 'student_level_at_distribution')) {
                $table->string('student_level_at_distribution', 20)->nullable()->after('entitlement_period');
                $table->index('student_level_at_distribution', 'dist_tx_student_level_idx');
            }
            if (! Schema::hasColumn('distribution_transactions', 'student_nim_snapshot')) {
                $table->string('student_nim_snapshot', 50)->nullable()->after('student_level_at_distribution');
            }
            if (! Schema::hasColumn('distribution_transactions', 'student_name_snapshot')) {
                $table->string('student_name_snapshot', 255)->nullable()->after('student_nim_snapshot');
            }
            if (! Schema::hasColumn('distribution_transactions', 'study_program_name_snapshot')) {
                $table->string('study_program_name_snapshot', 255)->nullable()->after('student_name_snapshot');
            }
            if (! Schema::hasColumn('distribution_transactions', 'is_backlog_claim')) {
                $table->boolean('is_backlog_claim')->default(false)->after('status');
            }
        });

        // Backfill historical snapshots from schedules & students (including soft-deleted students).
        DB::table('distribution_transactions')
            ->whereNull('period')
            ->whereNotNull('schedule_id')
            ->update([
                'period' => DB::raw('(SELECT period FROM distribution_schedules WHERE distribution_schedules.id = distribution_transactions.schedule_id LIMIT 1)'),
                'entitlement_period' => DB::raw('(SELECT period FROM distribution_schedules WHERE distribution_schedules.id = distribution_transactions.schedule_id LIMIT 1)'),
            ]);

        DB::table('distribution_transactions')
            ->whereNull('student_nim_snapshot')
            ->whereNotNull('student_id')
            ->update([
                'student_nim_snapshot' => DB::raw('(SELECT nim FROM students WHERE students.id = distribution_transactions.student_id LIMIT 1)'),
                'student_name_snapshot' => DB::raw('(SELECT name FROM students WHERE students.id = distribution_transactions.student_id LIMIT 1)'),
                'student_level_at_distribution' => DB::raw('(SELECT student_level FROM students WHERE students.id = distribution_transactions.student_id LIMIT 1)'),
                'study_program_name_snapshot' => DB::raw('(SELECT sp.name FROM students s LEFT JOIN study_programs sp ON sp.id = s.study_program_id WHERE s.id = distribution_transactions.student_id LIMIT 1)'),
            ]);
    }

    public function down(): void
    {
        $indexes = collect(Schema::getIndexes('distribution_transactions'));

        Schema::table('distribution_transactions', function (Blueprint $table) use ($indexes) {
            foreach (['dist_tx_period_idx', 'dist_tx_entitlement_period_idx', 'dist_tx_student_level_idx'] as $idxName) {
                if ($indexes->contains(fn (array $idx): bool => $idx['name'] === $idxName)) {
                    $table->dropIndex($idxName);
                }
            }

            $columns = [
                'period',
                'entitlement_period',
                'student_level_at_distribution',
                'student_nim_snapshot',
                'student_name_snapshot',
                'study_program_name_snapshot',
                'is_backlog_claim',
            ];

            $existing = array_values(array_filter($columns, fn (string $col): bool => Schema::hasColumn('distribution_transactions', $col)));

            if ($existing !== []) {
                $table->dropColumn($existing);
            }
        });
    }
};
