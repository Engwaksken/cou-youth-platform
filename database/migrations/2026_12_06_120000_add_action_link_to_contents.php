<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A call-to-action link on a post, e.g. "Apply now" for an opportunity or scholarship.
 * Separate from external_url, which may be a YouTube video.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('contents')) {
            return;
        }
        Schema::table('contents', function (Blueprint $table): void {
            if (! Schema::hasColumn('contents', 'action_url')) {
                $table->string('action_url', 2048)->nullable()->after('external_url');
            }
            if (! Schema::hasColumn('contents', 'action_label')) {
                $table->string('action_label', 40)->nullable()->after('action_url');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('contents')) {
            return;
        }
        Schema::table('contents', function (Blueprint $table): void {
            foreach (['action_label', 'action_url'] as $column) {
                if (Schema::hasColumn('contents', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
