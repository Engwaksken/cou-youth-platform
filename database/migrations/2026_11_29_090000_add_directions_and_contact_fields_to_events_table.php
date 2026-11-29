<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OWNERSHIP_TABLE = 'events_contact_fields_migration_columns';

    public function up(): void
    {
        if (! Schema::hasTable('events')) {
            return;
        }

        $createdColumns = [];

        Schema::table('events', function (Blueprint $table) use (&$createdColumns): void {
            if (! Schema::hasColumn('events', 'directions')) {
                $table->text('directions')->nullable();
                $createdColumns[] = 'directions';
            }

            if (! Schema::hasColumn('events', 'contact_name')) {
                $table->string('contact_name', 160)->nullable();
                $createdColumns[] = 'contact_name';
            }

            if (! Schema::hasColumn('events', 'contact_phone')) {
                $table->string('contact_phone', 40)->nullable();
                $createdColumns[] = 'contact_phone';
            }

            if (! Schema::hasColumn('events', 'contact_email')) {
                $table->string('contact_email', 254)->nullable();
                $createdColumns[] = 'contact_email';
            }
        });

        // Persist ownership so down() can distinguish our columns from ones
        // that existed before this migration, including across processes.
        if ($createdColumns !== []) {
            if (! Schema::hasTable(self::OWNERSHIP_TABLE)) {
                Schema::create(self::OWNERSHIP_TABLE, function (Blueprint $table): void {
                    $table->string('column_name', 64)->primary();
                });
            }

            foreach ($createdColumns as $column) {
                if (! \Illuminate\Support\Facades\DB::table(self::OWNERSHIP_TABLE)->where('column_name', $column)->exists()) {
                    \Illuminate\Support\Facades\DB::table(self::OWNERSHIP_TABLE)->insert(['column_name' => $column]);
                }
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('events')) {
            return;
        }

        // No ownership record means this migration ran before ownership was
        // tracked (or the columns pre-existed); preserve the schema safely.
        if (! Schema::hasTable(self::OWNERSHIP_TABLE)) {
            return;
        }

        $ownedColumns = \Illuminate\Support\Facades\DB::table(self::OWNERSHIP_TABLE)->pluck('column_name')->all();
        $existingColumns = array_values(array_filter($ownedColumns, fn (string $column): bool => Schema::hasColumn('events', $column)));

        if ($existingColumns !== []) {
            Schema::table('events', function (Blueprint $table) use ($existingColumns): void {
                $table->dropColumn($existingColumns);
            });
        }

        Schema::drop(self::OWNERSHIP_TABLE);
    }
};
