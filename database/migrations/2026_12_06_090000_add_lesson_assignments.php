<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->text('assignment_instructions')->nullable();
            $table->string('assignment_submission', 10)->nullable(); // text, file or either
            $table->boolean('assignment_required')->default(false);
        });

        Schema::create('lesson_assignment_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('status', 20)->default('submitted'); // submitted, approved, needs_changes
            $table->text('feedback')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['lesson_id', 'user_id']);
            $table->index(['status', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_assignment_submissions');
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropColumn(['assignment_instructions', 'assignment_submission', 'assignment_required']);
        });
    }
};
