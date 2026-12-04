<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('item_prices', 'academic_year')) {
            Schema::table('item_prices', function (Blueprint $table) {
                $table->string('academic_year', 30)->nullable()->after('item_id');
                $table->index('academic_year', 'item_prices_academic_year_idx');
                $table->index(['item_id', 'academic_year', 'effective_date'], 'item_prices_lookup_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('item_prices', 'academic_year')) {
            Schema::table('item_prices', function (Blueprint $table) {
                $table->dropIndex('item_prices_lookup_idx');
                $table->dropIndex('item_prices_academic_year_idx');
                $table->dropColumn('academic_year');
            });
        }
    }
};
