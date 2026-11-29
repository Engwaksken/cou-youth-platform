<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('events') && Schema::hasColumn('events', 'contact_email')) {
            Schema::table('events', function (Blueprint $table): void {
                $table->string('contact_email', 254)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('events') || ! Schema::hasColumn('events', 'contact_email')) {
            return;
        }

        $column = DB::connection()->getQueryGrammar()->wrap('contact_email');
        $lengthExpression = match (DB::connection()->getDriverName()) {
            // Appending a sentinel makes LEN count trailing spaces as well.
            'sqlsrv' => "LEN({$column} + '#') - 1",
            'sqlite' => "LENGTH({$column})",
            default => "CHAR_LENGTH({$column})",
        };

        $hasLongEmail = DB::table('events')
            ->whereNotNull('contact_email')
            ->whereRaw($lengthExpression.' > ?', [200])
            ->exists();

        if ($hasLongEmail) {
            throw new \RuntimeException(
                'Cannot narrow events.contact_email to 200 characters: one or more non-null values exceed 200 characters.'
            );
        }

        Schema::table('events', function (Blueprint $table): void {
            $table->string('contact_email', 200)->nullable()->change();
        });
    }
};
