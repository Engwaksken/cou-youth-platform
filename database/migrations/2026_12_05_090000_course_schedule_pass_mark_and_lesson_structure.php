<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Open and close dates move from lessons to courses; lessons get a duration
 * and the recommended lesson structure; courses get a certificate pass mark;
 * a quiz can belong to one lesson.
 */
return new class extends Migration
{
    private const LESSON_TEXT = ['introduction', 'objectives', 'bible_references', 'practical_activity', 'reflection_questions', 'memory_verse', 'closing_prayer'];

    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table): void {
            if (! Schema::hasColumn('courses', 'available_from')) $table->dateTime('available_from')->nullable();
            if (! Schema::hasColumn('courses', 'available_until')) $table->dateTime('available_until')->nullable();
            if (! Schema::hasColumn('courses', 'pass_mark')) $table->unsignedTinyInteger('pass_mark')->default(70);
        });

        Schema::table('lessons', function (Blueprint $table): void {
            if (! Schema::hasColumn('lessons', 'duration_minutes')) $table->unsignedSmallInteger('duration_minutes')->nullable();
            foreach (self::LESSON_TEXT as $column) {
                if (! Schema::hasColumn('lessons', $column)) $table->text($column)->nullable();
            }
        });

        foreach (['available_from', 'available_until'] as $column) {
            if (Schema::hasColumn('lessons', $column)) {
                Schema::table('lessons', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }

        if (! Schema::hasColumn('course_quizzes', 'lesson_id')) {
            Schema::table('course_quizzes', function (Blueprint $table): void {
                $table->foreignId('lesson_id')->nullable()->after('course_id')->constrained('lessons')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('course_quizzes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('lesson_id');
        });
        Schema::table('lessons', function (Blueprint $table): void {
            $table->dropColumn(['duration_minutes', ...self::LESSON_TEXT]);
            $table->dateTime('available_from')->nullable();
            $table->dateTime('available_until')->nullable();
        });
        Schema::table('courses', function (Blueprint $table): void {
            $table->dropColumn(['available_from', 'available_until', 'pass_mark']);
        });
    }
};
