<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The church a membership payment came from, so payments can be filtered by church as
 * well as diocese. Existing payments made by a member take the church on their profile.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('membership_fee_payments') || Schema::hasColumn('membership_fee_payments', 'organisation_unit_id')) {
            return;
        }

        Schema::table('membership_fee_payments', function (Blueprint $table): void {
            $table->foreignId('organisation_unit_id')->nullable()->after('user_id')->constrained('organisation_units')->nullOnDelete();
        });

        if (! Schema::hasTable('youth_profiles')) {
            return;
        }

        $hasDiocese = Schema::hasColumn('membership_fee_payments', 'diocese_id') && Schema::hasColumn('youth_profiles', 'diocese_id');

        DB::table('membership_fee_payments as p')
            ->join('youth_profiles as y', 'y.user_id', '=', 'p.user_id')
            ->whereNotNull('p.user_id')
            ->orderBy('p.id')
            ->select(array_merge(['p.id', 'y.organisation_unit_id'], $hasDiocese ? ['p.diocese_id', 'y.diocese_id as profile_diocese_id'] : []))
            ->chunk(500, function ($rows) use ($hasDiocese): void {
                foreach ($rows as $row) {
                    $changes = array_filter([
                        'organisation_unit_id' => $row->organisation_unit_id,
                        'diocese_id' => $hasDiocese && ! $row->diocese_id ? $row->profile_diocese_id : null,
                    ]);
                    if ($changes) {
                        DB::table('membership_fee_payments')->where('id', $row->id)->update($changes);
                    }
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('membership_fee_payments', 'organisation_unit_id')) {
            Schema::table('membership_fee_payments', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('organisation_unit_id');
            });
        }
    }
};
