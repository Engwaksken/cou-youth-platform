<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academy_tracks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->string('level', 30)->default('foundation');
            $table->boolean('is_published')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('academy_track_courses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academy_track_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(1);
            $table->timestamps();
            $table->unique(['academy_track_id', 'course_id']);
        });

        Schema::create('academy_certifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academy_track_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('awaiting_signoff');
            $table->timestamp('requested_at')->nullable();
            $table->foreignId('signed_off_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_off_at')->nullable();
            $table->text('notes')->nullable();
            $table->string('certificate_number', 40)->nullable()->unique();
            $table->timestamps();
            $table->unique(['academy_track_id', 'user_id']);
        });

        Schema::create('mentorships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('mentee_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('organisation_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('academy_track_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('active');
            $table->text('goals')->nullable();
            $table->date('started_on')->nullable();
            $table->date('ended_on')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['mentor_id', 'status']);
            $table->index(['mentee_id', 'status']);
        });

        Schema::create('mentorship_checkins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mentorship_id')->constrained()->cascadeOnDelete();
            $table->date('met_on');
            $table->string('mode', 20)->default('in_person');
            $table->text('notes')->nullable();
            $table->foreignId('logged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentorship_checkins');
        Schema::dropIfExists('mentorships');
        Schema::dropIfExists('academy_certifications');
        Schema::dropIfExists('academy_track_courses');
        Schema::dropIfExists('academy_tracks');
    }
};
