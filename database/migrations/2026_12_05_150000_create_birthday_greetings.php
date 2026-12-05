<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Birthday greetings to youth: a member setting to switch them off, and a log of each greeting
 * (one per member per year) with how it was delivered, so admins and leaders can follow up.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notification_preferences') && ! Schema::hasColumn('notification_preferences', 'birthdays')) {
            Schema::table('notification_preferences', function (Blueprint $table): void {
                $table->boolean('birthdays')->default(true);
            });
        }

        if (! Schema::hasTable('birthday_greetings')) {
            Schema::create('birthday_greetings', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('organisation_unit_id')->nullable()->constrained()->nullOnDelete();
                $table->unsignedSmallInteger('year');
                $table->date('birthday_on');
                $table->string('status', 20)->default('sent'); // sent | failed
                $table->boolean('in_app')->default(false);
                $table->unsignedTinyInteger('push_devices')->default(0);
                $table->string('sms_status', 20)->nullable();   // sent | failed | skipped
                $table->string('email_status', 20)->nullable(); // sent | failed | skipped
                $table->string('error', 500)->nullable();
                $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete(); // a manual resend
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'year']);
                $table->index(['year', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('birthday_greetings');

        if (Schema::hasColumn('notification_preferences', 'birthdays')) {
            Schema::table('notification_preferences', fn (Blueprint $table) => $table->dropColumn('birthdays'));
        }
    }
};
