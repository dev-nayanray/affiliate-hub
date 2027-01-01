<?php

namespace App\Filament\Resources\PublisherAccountResource\Pages;

use App\Filament\Resources\PublisherAccountResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManagePublisherAccounts extends ManageRecords
{
    protected static string $resource = PublisherAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
