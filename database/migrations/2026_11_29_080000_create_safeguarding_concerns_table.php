<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Report a concern": a private channel to safeguarding officers, separate from content reports. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('safeguarding_concerns', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 12)->unique();
            $table->foreignId('reporter_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('organisation_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 30);
            $table->boolean('urgent')->default(false);
            $table->text('about');          // encrypted
            $table->text('description');    // encrypted
            $table->boolean('contact_ok')->default(true);
            $table->string('status', 20)->default('new'); // new | in_review | closed
            $table->text('officer_notes')->nullable(); // encrypted
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'urgent']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('safeguarding_concerns');
    }
};
