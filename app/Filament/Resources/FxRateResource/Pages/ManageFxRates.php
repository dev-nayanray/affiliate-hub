<?php

namespace App\Filament\Resources\FxRateResource\Pages;

use App\Filament\Resources\FxRateResource;
use App\Services\TransactionWriter;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageFxRates extends ManageRecords
{
    protected static string $resource = FxRateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
            Actions\Action::make('reconvert')->label('Convert missing amounts')->action(function () {
                $n = app(TransactionWriter::class)->reconvertMissing();
                Notification::make()->title("{$n} transactions converted")->success()->send();
            }),
        ];
    }
}
