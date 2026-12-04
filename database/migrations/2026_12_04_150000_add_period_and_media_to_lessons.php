<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table): void {
            if (! Schema::hasColumn('lessons', 'available_from')) $table->dateTime('available_from')->nullable()->after('position');
            if (! Schema::hasColumn('lessons', 'available_until')) $table->dateTime('available_until')->nullable()->after('available_from');
            if (! Schema::hasColumn('lessons', 'media_type')) $table->string('media_type', 20)->nullable()->after('media_url');
            if (! Schema::hasColumn('lessons', 'media_path')) $table->string('media_path')->nullable()->after('media_type');
            if (! Schema::hasColumn('lessons', 'media_name')) $table->string('media_name')->nullable()->after('media_path');
        });

        // Lessons saved before this change that have a link are "link" lessons.
        \Illuminate\Support\Facades\DB::table('lessons')->whereNotNull('media_url')->where('media_url', '!=', '')->update(['media_type' => 'url']);
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table): void {
            $table->dropColumn(['available_from', 'available_until', 'media_type', 'media_path', 'media_name']);
        });
    }
};
