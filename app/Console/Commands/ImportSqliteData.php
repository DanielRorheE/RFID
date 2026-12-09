<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ImportSqliteData extends Command
{
    protected $signature = 'app:import-sqlite-data
        {--source=sqlite_source : The named SQLite source connection}
        {--target=pgsql : The destination database connection}
        {--force : Skip the confirmation prompt}';

    protected $description = 'Copy application records from SQLite into an empty database';

    private const TABLES = [
        'users',
        'borrowers',
        'items',
        'loans',
        'devices',
        'scan_events',
        'qr_checkout_requests',
    ];

    public function handle(): int
    {
        $sourceName = (string) $this->option('source');
        $targetName = (string) $this->option('target');

        if ($sourceName === $targetName) {
            $this->error('Source and destination must be different connections.');

            return self::FAILURE;
        }

        $source = DB::connection($sourceName);
        $target = DB::connection($targetName);

        if ($source->getDriverName() !== 'sqlite') {
            $this->error('The source connection must use SQLite.');

            return self::FAILURE;
        }

        $sourceSchema = Schema::connection($sourceName);
        $targetSchema = Schema::connection($targetName);
        $rowCounts = [];

        foreach (self::TABLES as $table) {
            if (! $sourceSchema->hasTable($table) || ! $targetSchema->hasTable($table)) {
                $this->error("Required table [{$table}] is missing from the source or destination.");

                return self::FAILURE;
            }

            $sourceColumns = $sourceSchema->getColumnListing($table);
            $targetColumns = $targetSchema->getColumnListing($table);
            sort($sourceColumns);
            sort($targetColumns);

            if ($sourceColumns !== $targetColumns) {
                $this->error("The source and destination schemas differ for table [{$table}].");

                return self::FAILURE;
            }

            if ($target->table($table)->exists()) {
                $this->error("Destination table [{$table}] is not empty; no records were imported.");

                return self::FAILURE;
            }

            $rowCounts[$table] = $source->table($table)->count();
        }

        $totalRows = array_sum($rowCounts);

        if ($totalRows === 0) {
            $this->warn('The SQLite database contains no application records to import.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Import {$totalRows} records into the empty destination database?")) {
            return self::FAILURE;
        }

        $target->transaction(function () use ($rowCounts, $source, $target): void {
            foreach (self::TABLES as $table) {
                if ($rowCounts[$table] === 0) {
                    continue;
                }

                $source->table($table)->orderBy('id')->chunk(500, function ($records) use ($table, $target): void {
                    $target->table($table)->insert(
                        $records->map(static fn (object $record): array => (array) $record)->all()
                    );
                });
            }

            if ($target->getDriverName() === 'pgsql') {
                foreach (self::TABLES as $table) {
                    $quotedTable = $target->getQueryGrammar()->wrapTable($table);
                    $target->selectOne(
                        "SELECT setval(pg_get_serial_sequence(?, 'id'), COALESCE(MAX(id), 1), MAX(id) IS NOT NULL) FROM {$quotedTable}",
                        ['public.'.$table],
                    );
                }
            }
        });

        foreach ($rowCounts as $table => $count) {
            $this->line("{$table}: {$count}");
        }

        $this->info("Imported {$totalRows} application records.");

        return self::SUCCESS;
    }
}
