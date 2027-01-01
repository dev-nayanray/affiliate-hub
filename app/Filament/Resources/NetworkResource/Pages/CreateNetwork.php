<?php

namespace App\Filament\Resources\NetworkResource\Pages;

use App\Filament\Resources\NetworkResource;
use App\Models\PublisherAccount;
use Filament\Resources\Pages\CreateRecord;

class CreateNetwork extends CreateRecord
{
    protected static string $resource = NetworkResource::class;

    protected function afterCreate(): void
    {
        PublisherAccount::firstOrCreate(['network_id' => $this->record->id]);
    }
}
