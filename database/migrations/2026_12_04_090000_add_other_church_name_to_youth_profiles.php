<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('youth_profiles') || Schema::hasColumn('youth_profiles', 'other_church_name')) {
            return;
        }

        // A church the youth typed in because it is not yet in the church list.
        Schema::table('youth_profiles', function (Blueprint $table): void {
            $table->string('other_church_name', 190)->nullable()->after('organisation_unit_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('youth_profiles', 'other_church_name')) {
            Schema::table('youth_profiles', function (Blueprint $table): void {
                $table->dropColumn('other_church_name');
            });
        }
    }
};
