<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_notifications', function (Blueprint $table): void {
            if (! Schema::hasColumn('platform_notifications', 'topic')) {
                // Matches a notification_preferences column; null means a general update everyone gets.
                $table->string('topic', 30)->nullable();
            }
            if (! Schema::hasColumn('platform_notifications', 'audience')) {
                // 'targeted' goes to an age group and church unit; 'direct' to named members only.
                $table->string('audience', 20)->default('targeted');
            }
        });

        Schema::table('notification_preferences', function (Blueprint $table): void {
            if (! Schema::hasColumn('notification_preferences', 'missions')) {
                $table->boolean('missions')->default(true);
            }
        });
    }

    public function down(): void
    {
        Schema::table('platform_notifications', function (Blueprint $table): void {
            foreach (['topic', 'audience'] as $column) {
                if (Schema::hasColumn('platform_notifications', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('notification_preferences', function (Blueprint $table): void {
            if (Schema::hasColumn('notification_preferences', 'missions')) {
                $table->dropColumn('missions');
            }
        });
    }
};
