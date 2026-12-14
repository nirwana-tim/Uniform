<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasPeriod = Schema::hasColumn('eligibility_records', 'period');
        $hasStudentLevel = Schema::hasColumn('eligibility_records', 'student_level');

        if (! $hasPeriod || ! $hasStudentLevel) {
            Schema::table('eligibility_records', function (Blueprint $table) use ($hasPeriod, $hasStudentLevel) {
                if (! $hasPeriod) {
                    $table->string('period', 50)->default('default')->after('student_id');
                }
                if (! $hasStudentLevel) {
                    $table->string('student_level', 20)->nullable()->after('period');
                }
            });
        }

        // Ensure a non-unique index backs student_id FK before dropping the unique index on MySQL.
        $indexes = collect(Schema::getIndexes('eligibility_records'));

        if (! $indexes->contains(fn (array $idx): bool => $idx['name'] === 'eligibility_records_student_id_idx')) {
            Schema::table('eligibility_records', function (Blueprint $table) {
                $table->index('student_id', 'eligibility_records_student_id_idx');
            });
        }

        if ($indexes->contains(fn (array $idx): bool => $idx['name'] === 'eligibility_records_student_id_unique')) {
            Schema::table('eligibility_records', function (Blueprint $table) {
                $table->dropUnique('eligibility_records_student_id_unique');
            });
        }

        $indexes = collect(Schema::getIndexes('eligibility_records'));

        if (! $indexes->contains(fn (array $idx): bool => $idx['name'] === 'eligibility_records_student_period_unique')) {
            Schema::table('eligibility_records', function (Blueprint $table) {
                $table->unique(['student_id', 'period'], 'eligibility_records_student_period_unique');
            });
        }

        if (! $indexes->contains(fn (array $idx): bool => $idx['name'] === 'eligibility_records_period_idx')) {
            Schema::table('eligibility_records', function (Blueprint $table) {
                $table->index('period', 'eligibility_records_period_idx');
            });
        }

        // Backfill student_level from students where missing.
        DB::table('eligibility_records')
            ->whereNull('student_level')
            ->update([
                'student_level' => DB::raw('(SELECT student_level FROM students WHERE students.id = eligibility_records.student_id LIMIT 1)'),
            ]);
    }

    public function down(): void
    {
        $indexes = collect(Schema::getIndexes('eligibility_records'));

        if ($indexes->contains(fn (array $idx): bool => $idx['name'] === 'eligibility_records_student_period_unique')) {
            Schema::table('eligibility_records', function (Blueprint $table) {
                $table->dropUnique('eligibility_records_student_period_unique');
            });
        }

        if ($indexes->contains(fn (array $idx): bool => $idx['name'] === 'eligibility_records_period_idx')) {
            Schema::table('eligibility_records', function (Blueprint $table) {
                $table->dropIndex('eligibility_records_period_idx');
            });
        }

        $indexes = collect(Schema::getIndexes('eligibility_records'));
        $hasDuplicates = DB::table('eligibility_records')
            ->select('student_id')
            ->groupBy('student_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if (! $hasDuplicates && ! $indexes->contains(fn (array $idx): bool => $idx['name'] === 'eligibility_records_student_id_unique')) {
            Schema::table('eligibility_records', function (Blueprint $table) {
                $table->unique('student_id', 'eligibility_records_student_id_unique');
            });

            if ($indexes->contains(fn (array $idx): bool => $idx['name'] === 'eligibility_records_student_id_idx')) {
                Schema::table('eligibility_records', function (Blueprint $table) {
                    $table->dropIndex('eligibility_records_student_id_idx');
                });
            }
        }

        if (Schema::hasColumn('eligibility_records', 'student_level') || Schema::hasColumn('eligibility_records', 'period')) {
            Schema::table('eligibility_records', function (Blueprint $table) {
                if (Schema::hasColumn('eligibility_records', 'student_level')) {
                    $table->dropColumn('student_level');
                }
                if (Schema::hasColumn('eligibility_records', 'period')) {
                    $table->dropColumn('period');
                }
            });
        }
    }
};
