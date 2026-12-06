<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When the giving receipt was emailed, so each payment gets exactly one receipt email. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('donations') && ! Schema::hasColumn('donations', 'receipt_emailed_at')) {
            Schema::table('donations', function (Blueprint $table): void {
                $table->timestamp('receipt_emailed_at')->nullable()->after('paid_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('donations', 'receipt_emailed_at')) {
            Schema::table('donations', function (Blueprint $table): void {
                $table->dropColumn('receipt_emailed_at');
            });
        }
    }
};
