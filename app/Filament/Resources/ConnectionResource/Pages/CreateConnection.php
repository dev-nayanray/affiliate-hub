<?php

namespace App\Filament\Resources\ConnectionResource\Pages;

use App\Filament\Resources\ConnectionResource;
use App\Models\SyncJob;
use Filament\Resources\Pages\CreateRecord;

class CreateConnection extends CreateRecord
{
    use SavesSecrets;

    protected static string $resource = ConnectionResource::class;

    protected function afterCreate(): void
    {
        $this->storeSecrets($this->record);

        if ($this->record->driver !== 'csv') {
            foreach (['transactions' => '15 2 * * *', 'programs' => '30 3 * * 1'] as $type => $cron) {
                $job = SyncJob::firstOrCreate(['connection_id' => $this->record->id, 'type' => $type], ['cron' => $cron]);
                $job->scheduleNext();
                $job->save();
            }
        }
    }
}
