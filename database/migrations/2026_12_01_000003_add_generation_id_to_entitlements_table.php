<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('entitlements', 'generation_id')) {
            Schema::table('entitlements', function (Blueprint $table) {
                $table->foreignId('generation_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('student_generations')
                    ->nullOnDelete();
                $table->index('generation_id', 'entitlements_generation_id_idx');
            });
        }

        $indexes = collect(Schema::getIndexes('entitlements'));

        if ($indexes->contains(fn (array $idx): bool => $idx['name'] === 'entitlements_code_student_level_unique')) {
            Schema::table('entitlements', function (Blueprint $table) {
                $table->dropUnique('entitlements_code_student_level_unique');
            });
        }

        if (! $indexes->contains(fn (array $idx): bool => $idx['name'] === 'entitlements_generation_code_level_unique')) {
            Schema::table('entitlements', function (Blueprint $table) {
                $table->unique(['generation_id', 'code', 'student_level'], 'entitlements_generation_code_level_unique');
            });
        }
    }

    public function down(): void
    {
        $indexes = collect(Schema::getIndexes('entitlements'));

        if ($indexes->contains(fn (array $idx): bool => $idx['name'] === 'entitlements_generation_code_level_unique')) {
            Schema::table('entitlements', function (Blueprint $table) {
                $table->dropUnique('entitlements_generation_code_level_unique');
            });
        }

        if (Schema::hasColumn('entitlements', 'generation_id')) {
            Schema::table('entitlements', function (Blueprint $table) {
                $table->dropForeign(['generation_id']);
            });

            $indexes = collect(Schema::getIndexes('entitlements'));
            if ($indexes->contains(fn (array $idx): bool => $idx['name'] === 'entitlements_generation_id_idx')) {
                Schema::table('entitlements', function (Blueprint $table) {
                    $table->dropIndex('entitlements_generation_id_idx');
                });
            }

            Schema::table('entitlements', function (Blueprint $table) {
                $table->dropColumn('generation_id');
            });
        }

        $hasDuplicates = DB::table('entitlements')
            ->select('code', 'student_level')
            ->groupBy('code', 'student_level')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if (! $hasDuplicates && ! $indexes->contains(fn (array $idx): bool => $idx['name'] === 'entitlements_code_student_level_unique')) {
            Schema::table('entitlements', function (Blueprint $table) {
                $table->unique(['code', 'student_level'], 'entitlements_code_student_level_unique');
            });
        }
    }
};
