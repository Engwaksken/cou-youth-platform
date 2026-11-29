<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mission_teams', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 180);
            $table->text('description')->nullable();
            $table->text('prayer_points')->nullable();
            $table->string('location', 200)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('status', 20)->default('forming');
            $table->foreignId('coordinator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'starts_on']);
        });

        Schema::create('mission_team_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mission_team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('member');
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['mission_team_id', 'user_id']);
        });

        Schema::create('mission_updates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mission_team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10);
            $table->string('title', 200);
            $table->text('body');
            $table->unsignedInteger('people_reached')->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();
            $table->index(['mission_team_id', 'kind', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mission_updates');
        Schema::dropIfExists('mission_team_members');
        Schema::dropIfExists('mission_teams');
    }
};
