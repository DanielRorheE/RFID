<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SqliteDataImportTest extends TestCase
{
    private const TABLES = [
        'users',
        'borrowers',
        'items',
        'loans',
        'devices',
        'scan_events',
        'qr_checkout_requests',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $sqlite = config('database.connections.sqlite');
        config([
            'database.connections.sqlite_source' => array_merge($sqlite, ['database' => ':memory:']),
            'database.connections.sqlite_target' => array_merge($sqlite, ['database' => ':memory:']),
        ]);

        DB::purge('sqlite_source');
        DB::purge('sqlite_target');

        foreach (['sqlite_source', 'sqlite_target'] as $connection) {
            foreach (self::TABLES as $tableName) {
                Schema::connection($connection)->create($tableName, function (Blueprint $table): void {
                    $table->id();
                    $table->string('payload')->nullable();
                });
            }
        }
    }

    public function test_it_imports_records_with_original_ids_into_empty_destination_tables(): void
    {
        DB::connection('sqlite_source')->table('borrowers')->insert([
            'id' => 37,
            'payload' => 'Borrower record',
        ]);
        DB::connection('sqlite_source')->table('loans')->insert([
            'id' => 91,
            'payload' => 'Loan record',
        ]);

        $this->artisan('app:import-sqlite-data', [
            '--source' => 'sqlite_source',
            '--target' => 'sqlite_target',
            '--force' => true,
        ])
            ->assertExitCode(0)
            ->expectsOutputToContain('Imported 2 application records.');

        $this->assertDatabaseHas('borrowers', [
            'id' => 37,
            'payload' => 'Borrower record',
        ], 'sqlite_target');
        $this->assertDatabaseHas('loans', [
            'id' => 91,
            'payload' => 'Loan record',
        ], 'sqlite_target');
    }

    public function test_it_refuses_to_import_when_any_destination_table_has_rows(): void
    {
        DB::connection('sqlite_source')->table('borrowers')->insert([
            'id' => 37,
            'payload' => 'Source record',
        ]);
        DB::connection('sqlite_target')->table('items')->insert([
            'id' => 1,
            'payload' => 'Existing destination record',
        ]);

        $this->artisan('app:import-sqlite-data', [
            '--source' => 'sqlite_source',
            '--target' => 'sqlite_target',
            '--force' => true,
        ])
            ->assertExitCode(1)
            ->expectsOutputToContain('Destination table [items] is not empty; no records were imported.');

        $this->assertDatabaseMissing('borrowers', ['id' => 37], 'sqlite_target');
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite_source');
        DB::purge('sqlite_target');

        parent::tearDown();
    }
}
