<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily Bible verses that admins manage per translation, and final exams:
 * a course quiz of kind "exam" that opens once every lesson is done.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('daily_verses')) {
            Schema::create('daily_verses', function (Blueprint $table): void {
                $table->id();
                $table->string('reference', 120);
                $table->string('translation', 20);
                $table->text('text');
                $table->date('show_on')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['translation', 'is_active']);
                $table->index('show_on');
            });
        }

        Schema::table('course_quizzes', function (Blueprint $table): void {
            if (! Schema::hasColumn('course_quizzes', 'kind')) $table->string('kind', 10)->default('quiz');
            if (! Schema::hasColumn('course_quizzes', 'time_limit_minutes')) $table->unsignedSmallInteger('time_limit_minutes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('course_quizzes', function (Blueprint $table): void {
            $table->dropColumn(['kind', 'time_limit_minutes']);
        });
        Schema::dropIfExists('daily_verses');
    }
};
