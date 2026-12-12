<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Backfill missing student_level from semester histories first, then students.
        $nullLevelRows = DB::table('eligibility_records')
            ->whereNull('student_level')
            ->get(['id', 'student_id', 'period']);

        foreach ($nullLevelRows as $row) {
            $level = DB::table('student_semester_histories')
                ->where('student_id', $row->student_id)
                ->where('period', $row->period)
                ->orderByDesc('id')
                ->value('student_level');

            if (! $level) {
                $level = DB::table('students')
                    ->where('id', $row->student_id)
                    ->value('student_level');
            }

            DB::table('eligibility_records')
                ->where('id', $row->id)
                ->update(['student_level' => $level ?: 'Y1S1']);
        }

        // Remove exact duplicates before creating the compound unique index.
        $duplicates = DB::table('eligibility_records')
            ->select('student_id', 'period', 'student_level')
            ->whereNotNull('student_level')
            ->groupBy('student_id', 'period', 'student_level')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $dup) {
            $ids = DB::table('eligibility_records')
                ->where('student_id', $dup->student_id)
                ->where('period', $dup->period)
                ->where('student_level', $dup->student_level)
                ->orderByDesc('is_eligible')
                ->orderByDesc('id')
                ->pluck('id');

            $ids->shift();
            if ($ids->isNotEmpty()) {
                DB::table('eligibility_records')->whereIn('id', $ids->all())->delete();
            }
        }

        $indexes = collect(Schema::getIndexes('eligibility_records'));

        if (! $indexes->contains(fn (array $idx): bool => $idx['name'] === 'eligibility_records_student_id_idx')) {
            Schema::table('eligibility_records', function (Blueprint $table) {
                $table->index('student_id', 'eligibility_records_student_id_idx');
            });
        }

        if ($indexes->contains(fn (array $idx): bool => $idx['name'] === 'eligibility_records_student_period_unique')) {
            Schema::table('eligibility_records', function (Blueprint $table) {
                $table->dropUnique('eligibility_records_student_period_unique');
            });
        }

        $indexes = collect(Schema::getIndexes('eligibility_records'));

        if (! $indexes->contains(fn (array $idx): bool => $idx['name'] === 'eligibility_records_student_period_level_unique')) {
            Schema::table('eligibility_records', function (Blueprint $table) {
                $table->unique(['student_id', 'period', 'student_level'], 'eligibility_records_student_period_level_unique');
            });
        }
    }

    public function down(): void
    {
        $indexes = collect(Schema::getIndexes('eligibility_records'));

        if ($indexes->contains(fn (array $idx): bool => $idx['name'] === 'eligibility_records_student_period_level_unique')) {
            Schema::table('eligibility_records', function (Blueprint $table) {
                $table->dropUnique('eligibility_records_student_period_level_unique');
            });
        }

        $hasConflicts = DB::table('eligibility_records')
            ->select('student_id', 'period')
            ->groupBy('student_id', 'period')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if (! $hasConflicts) {
            Schema::table('eligibility_records', function (Blueprint $table) {
                $table->unique(['student_id', 'period'], 'eligibility_records_student_period_unique');
            });
        }
    }
};
