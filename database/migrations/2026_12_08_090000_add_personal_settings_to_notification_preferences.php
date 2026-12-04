<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_preferences', function (Blueprint $table): void {
            if (! Schema::hasColumn('notification_preferences', 'general')) {
                // Updates with no topic, sent to a whole audience (church news, new media, announcements).
                $table->boolean('general')->default(true);
            }
            if (! Schema::hasColumn('notification_preferences', 'quiet_hours')) {
                // No phone notifications between quiet_start and quiet_end, in the members' local time.
                $table->boolean('quiet_hours')->default(false);
                $table->string('quiet_start', 5)->default('21:00');
                $table->string('quiet_end', 5)->default('07:00');
            }
            if (! Schema::hasColumn('notification_preferences', 'email_frequency')) {
                // instant: one email per update the sender chose to email; daily / weekly: one summary email.
                $table->string('email_frequency', 10)->default('instant');
                $table->timestamp('email_digest_sent_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('notification_preferences', function (Blueprint $table): void {
            foreach (['general', 'quiet_hours', 'quiet_start', 'quiet_end', 'email_frequency', 'email_digest_sent_at'] as $column) {
                if (Schema::hasColumn('notification_preferences', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
