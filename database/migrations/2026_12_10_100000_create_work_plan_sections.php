<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A full annual work plan: the outcomes it aims for (with indicators and targets),
 * the milestones that mark the way, the activities that deliver it, and its risks.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('work_plan_outcomes')) {
            Schema::create('work_plan_outcomes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('work_plan_id')->constrained('annual_work_plans')->cascadeOnDelete();
                $table->string('title');
                $table->text('description')->nullable();
                $table->string('indicator')->nullable();
                $table->string('baseline')->nullable();
                $table->string('target')->nullable();
                $table->string('achieved')->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('work_plan_milestones')) {
            Schema::create('work_plan_milestones', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('work_plan_id')->constrained('annual_work_plans')->cascadeOnDelete();
                $table->foreignId('outcome_id')->nullable()->constrained('work_plan_outcomes')->nullOnDelete();
                $table->string('title');
                $table->date('due_date')->nullable();
                $table->string('status', 20)->default('pending');
                $table->date('achieved_on')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->index(['work_plan_id', 'due_date']);
            });
        }

        if (! Schema::hasTable('work_plan_activities')) {
            Schema::create('work_plan_activities', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('work_plan_id')->constrained('annual_work_plans')->cascadeOnDelete();
                $table->foreignId('outcome_id')->nullable()->constrained('work_plan_outcomes')->nullOnDelete();
                $table->foreignId('milestone_id')->nullable()->constrained('work_plan_milestones')->nullOnDelete();
                $table->string('title');
                $table->text('description')->nullable();
                $table->string('responsible_person')->nullable();
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->decimal('budget', 15, 2)->default(0);
                $table->decimal('spent', 15, 2)->default(0);
                $table->string('status', 20)->default('not_started');
                $table->unsignedTinyInteger('progress_percent')->default(0);
                $table->timestamps();
                $table->index(['work_plan_id', 'start_date']);
            });
        }

        if (! Schema::hasTable('work_plan_risks')) {
            Schema::create('work_plan_risks', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('work_plan_id')->constrained('annual_work_plans')->cascadeOnDelete();
                $table->string('title');
                $table->string('likelihood', 10)->default('medium');
                $table->string('impact', 10)->default('medium');
                $table->text('mitigation')->nullable();
                $table->string('owner')->nullable();
                $table->string('status', 10)->default('open');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('work_plan_risks');
        Schema::dropIfExists('work_plan_activities');
        Schema::dropIfExists('work_plan_milestones');
        Schema::dropIfExists('work_plan_outcomes');
    }
};
