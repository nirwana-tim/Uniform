<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('distribution_schedules', function (Blueprint $table) {
            $table->string('session')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('distribution_schedules')->whereNull('session')->update(['session' => '']);

        Schema::table('distribution_schedules', function (Blueprint $table) {
            $table->string('session')->nullable(false)->change();
        });
    }
};
