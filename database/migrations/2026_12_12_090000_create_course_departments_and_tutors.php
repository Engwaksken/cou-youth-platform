<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Departments group courses (e.g. Discipleship, Leadership, Mission). Tutors are
 * users assigned to a course; a user with the Tutor role manages only those courses.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('course_departments')) {
            Schema::create('course_departments', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 120)->unique();
                $table->text('description')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('courses', 'course_department_id')) {
            Schema::table('courses', function (Blueprint $table): void {
                $table->foreignId('course_department_id')->nullable()->after('organisation_unit_id')
                    ->constrained('course_departments')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('course_tutors')) {
            Schema::create('course_tutors', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('course_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['course_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('course_tutors');
        if (Schema::hasColumn('courses', 'course_department_id')) {
            Schema::table('courses', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('course_department_id');
            });
        }
        Schema::dropIfExists('course_departments');
    }
};
