<?php

namespace App\Filament\Resources\ConnectionResource\Pages;

use App\Filament\Resources\ConnectionResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditConnection extends EditRecord
{
    use SavesSecrets;

    protected static string $resource = ConnectionResource::class;

    protected function afterSave(): void
    {
        $this->storeSecrets($this->record);
    }

    protected function getHeaderActions(): array
    {
        return [Actions\DeleteAction::make()];
    }
}
