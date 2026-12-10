<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('student_semester_histories')) {
            return;
        }

        Schema::create('student_semester_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('student_level', 30);
            $table->string('period', 50)->default('');
            $table->foreignId('study_program_id')->nullable()->constrained('study_programs')->nullOnDelete();
            $table->foreignId('generation_id')->nullable()->constrained('student_generations')->nullOnDelete();
            $table->string('entitlement_code', 50)->nullable();
            $table->string('promoted_from_level', 30)->nullable();
            $table->timestamp('promoted_at')->nullable();
            $table->foreignId('promoted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'student_level', 'period'], 'ssh_student_level_period_unique');
            $table->index(['student_id', 'promoted_at'], 'ssh_student_promoted_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_semester_histories');
    }
};
