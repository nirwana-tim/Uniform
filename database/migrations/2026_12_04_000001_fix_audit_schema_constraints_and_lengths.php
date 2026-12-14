<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('smtp_settings')) {
            Schema::table('smtp_settings', function (Blueprint $table) {
                $table->string('scheme', 10)->nullable()->default('tls')->change();
            });

            $this->replaceForeignKey('smtp_settings', 'created_by', 'users', 'set null');
        }

        if (Schema::hasTable('app_settings')) {
            $this->replaceForeignKey('app_settings', 'updated_by', 'users', 'set null');
        }

        if (Schema::hasTable('stock_opnames')) {
            Schema::table('stock_opnames', function (Blueprint $table) {
                $table->unsignedBigInteger('created_by')->nullable()->change();
            });
            $this->replaceForeignKey('stock_opnames', 'created_by', 'users', 'set null');
        }

        if (Schema::hasTable('import_batches')) {
            Schema::table('import_batches', function (Blueprint $table) {
                $table->unsignedBigInteger('imported_by')->nullable()->change();
            });
            $this->replaceForeignKey('import_batches', 'imported_by', 'users', 'set null');
        }

        if (Schema::hasTable('email_notifications')) {
            Schema::table('email_notifications', function (Blueprint $table) {
                $table->unsignedBigInteger('student_id')->nullable()->change();
            });
            $this->replaceForeignKey('email_notifications', 'student_id', 'students', 'set null');
        }

        if (Schema::hasTable('stock_opname_adjustments')) {
            $this->replaceForeignKey('stock_opname_adjustments', 'stock_opname_id', 'stock_opnames', 'cascade');
        }

        if (Schema::hasTable('eligibility_records')) {
            $this->replaceForeignKey('eligibility_records', 'student_id', 'students', 'restrict');

            if (Schema::hasColumn('eligibility_records', 'student_level')) {
                Schema::table('eligibility_records', function (Blueprint $table) {
                    $table->string('student_level', 50)->nullable()->change();
                });
            }
        }

        if (Schema::hasTable('entitlements') && Schema::hasColumn('entitlements', 'student_level')) {
            Schema::table('entitlements', function (Blueprint $table) {
                $table->string('student_level', 50)->nullable()->change();
            });
        }

        if (Schema::hasTable('distribution_transactions') && Schema::hasColumn('distribution_transactions', 'student_level_at_distribution')) {
            Schema::table('distribution_transactions', function (Blueprint $table) {
                $table->string('student_level_at_distribution', 50)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('stock_opname_adjustments')) {
            $this->replaceForeignKey('stock_opname_adjustments', 'stock_opname_id', 'stock_opnames', 'restrict');
        }

        if (Schema::hasTable('eligibility_records')) {
            $this->replaceForeignKey('eligibility_records', 'student_id', 'students', 'cascade');
        }
    }

    private function replaceForeignKey(string $tableName, string $column, string $referencedTable, string $onDelete): void
    {
        $fks = collect(Schema::getForeignKeys($tableName));
        $matching = $fks->filter(fn (array $fk): bool => ($fk['columns'] ?? []) === [$column]);

        Schema::table($tableName, function (Blueprint $table) use ($matching, $column, $referencedTable, $onDelete) {
            foreach ($matching as $fk) {
                if (! empty($fk['name'])) {
                    $table->dropForeign($fk['name']);
                }
            }

            $foreign = $table->foreign($column)->references('id')->on($referencedTable);
            match ($onDelete) {
                'cascade' => $foreign->cascadeOnDelete(),
                'set null' => $foreign->nullOnDelete(),
                'restrict' => $foreign->restrictOnDelete(),
                default => null,
            };
        });
    }
};
