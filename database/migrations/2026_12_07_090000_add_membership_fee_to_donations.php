<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Online payments that pay a membership contribution, and the payment row they create. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('donations', 'membership_fee_id')) {
            Schema::table('donations', function (Blueprint $table): void {
                $table->foreignId('membership_fee_id')->nullable()->after('campaign_id')
                    ->constrained('membership_fees')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('membership_fee_payments', 'donation_id')) {
            Schema::table('membership_fee_payments', function (Blueprint $table): void {
                $table->foreignId('donation_id')->nullable()->unique()
                    ->constrained('donations')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('membership_fee_payments', 'donation_id')) {
            Schema::table('membership_fee_payments', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('donation_id');
            });
        }

        if (Schema::hasColumn('donations', 'membership_fee_id')) {
            Schema::table('donations', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('membership_fee_id');
            });
        }
    }
};
