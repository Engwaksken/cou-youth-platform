<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class EventContactMetadataMigrationTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = DB::getDefaultConnection();
        config(['database.connections.event_migration_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
        ]]);
        DB::setDefaultConnection('event_migration_test');
        Schema::create('events', fn (Blueprint $table) => $table->id());
    }

    protected function tearDown(): void
    {
        DB::purge('event_migration_test');
        DB::setDefaultConnection($this->originalConnection);
        parent::tearDown();
    }

    private function metadataMigration(): Migration
    {
        return require database_path('migrations/2026_11_29_090000_add_directions_and_contact_fields_to_events_table.php');
    }

    private function wideningMigration(): Migration
    {
        return require database_path('migrations/2026_11_29_100000_widen_events_contact_email.php');
    }

    public function test_contact_email_is_widened_to_254_characters(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->string('contact_email', 100)->nullable());

        $this->wideningMigration()->up();

        $contactEmail = collect(DB::select("PRAGMA table_info('events')"))->firstWhere('name', 'contact_email');
        // SQLite normalizes declared varchar lengths to just "varchar".
        $this->assertMatchesRegularExpression('/^varchar(?:\(254\))?$/i', $contactEmail->type);
    }

    public function test_metadata_migration_down_only_removes_columns_it_created(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->string('contact_name')->nullable());
        $migration = $this->metadataMigration();
        $migration->up();

        $migration->down();

        $this->assertTrue(Schema::hasColumn('events', 'contact_name'));
        $this->assertFalse(Schema::hasColumn('events', 'directions'));
        $this->assertFalse(Schema::hasColumn('events', 'contact_phone'));
        $this->assertFalse(Schema::hasColumn('events', 'contact_email'));
    }

    public function test_widening_migration_down_narrows_column_when_values_fit(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->string('contact_email', 254)->nullable());
        DB::table('events')->insert(['contact_email' => str_repeat('a', 200)]);

        $this->wideningMigration()->down();

        $this->assertTrue(Schema::hasColumn('events', 'contact_email'));
        // SQLite does not preserve varchar length declarations in its schema SQL.
        $this->assertSame(str_repeat('a', 200), DB::table('events')->value('contact_email'));
    }

    public function test_widening_migration_down_rejects_long_value_without_changing_schema_or_data(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->string('contact_email', 254)->nullable());
        $original = str_repeat('x', 254);
        DB::table('events')->insert(['contact_email' => $original]);
        $originalDefinition = DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'events'")->sql;

        try {
            $this->wideningMigration()->down();
            $this->fail('Expected narrowing to reject an email longer than 200 characters.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'Cannot narrow events.contact_email to 200 characters: one or more non-null values exceed 200 characters.',
                $exception->getMessage()
            );
        }

        $this->assertSame($originalDefinition, DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'events'")->sql);
        $this->assertSame($original, DB::table('events')->value('contact_email'));
    }
}
