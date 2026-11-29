<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Content types become a plain string so new hubs (volunteering, community transformation,
 * advocacy, pastoral messages) need no further schema change. Allowed values are checked
 * by the admin content form.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('contents') || ! Schema::hasColumn('contents', 'type')) {
            return;
        }

        Schema::table('contents', function (Blueprint $table): void {
            $table->string('type', 40)->change();
        });
    }

    public function down(): void
    {
        // Kept as a string: narrowing back to an enum could fail on rows using the new types.
    }
};
