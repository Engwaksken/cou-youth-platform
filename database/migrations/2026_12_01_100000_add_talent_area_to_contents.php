<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which Talent page (music, sports, arts, media, other) a piece of Talent content belongs to. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contents') && ! Schema::hasColumn('contents', 'talent_area')) {
            Schema::table('contents', function (Blueprint $table): void {
                $table->string('talent_area', 20)->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('contents') && Schema::hasColumn('contents', 'talent_area')) {
            Schema::table('contents', function (Blueprint $table): void {
                $table->dropIndex(['talent_area']);
                $table->dropColumn('talent_area');
            });
        }
    }
};
