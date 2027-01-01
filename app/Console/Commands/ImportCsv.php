<?php

namespace App\Console\Commands;

use App\Models\Connection;
use App\Services\CsvImporter;
use Illuminate\Console\Command;

class ImportCsv extends Command
{
    protected $signature = 'hub:import-csv {connection : Connection id} {file} {--commit : Write the rows (without it, a dry run)} {--currency=}';

    protected $description = 'Import a transactions CSV into a connection (dry run unless --commit)';

    public function handle(CsvImporter $importer): int
    {
        $connection = Connection::findOrFail($this->argument('connection'));
        $path = $this->argument('file');
        $mapping = array_merge($importer->guessMapping($importer->headers($path)), $connection->setting('csv_mapping', []));
        $this->table(['Field', 'Column'], collect($mapping)->map(fn ($v, $k) => [$k, $v])->values());

        $result = $importer->import($connection, $path, $mapping, ! $this->option('commit'), $this->option('currency'));
        $this->info(($this->option('commit') ? 'Imported' : 'Dry run').": {$result['new']} new, {$result['changed']} changed, {$result['unchanged']} unchanged, {$result['rejected']} rejected.");
        foreach (array_slice($result['errors'], 0, 20) as $error) {
            $this->warn($error);
        }

        return self::SUCCESS;
    }
}
