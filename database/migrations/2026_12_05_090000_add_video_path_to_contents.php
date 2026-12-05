<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An uploaded video for a piece of content (images use featured_image, links external_url). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contents') && ! Schema::hasColumn('contents', 'video_path')) {
            Schema::table('contents', function (Blueprint $table): void {
                $table->string('video_path')->nullable()->after('featured_image');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('contents') && Schema::hasColumn('contents', 'video_path')) {
            Schema::table('contents', function (Blueprint $table): void {
                $table->dropColumn('video_path');
            });
        }
    }
};
