<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Life Group meetings and attendance (concept module 3). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('life_group_meetings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('life_group_id')->constrained()->cascadeOnDelete();
            $table->date('held_on');
            $table->string('topic', 190)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['life_group_id', 'held_on']);
        });

        Schema::create('life_group_attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('life_group_meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('present'); // present | absent | excused
            $table->timestamps();
            $table->unique(['life_group_meeting_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('life_group_attendances');
        Schema::dropIfExists('life_group_meetings');
    }
};
