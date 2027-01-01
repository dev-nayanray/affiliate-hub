<?php

namespace App\Filament\Resources\ConnectionResource\RelationManagers;

use App\Filament\Resources\ErrorLogResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class ErrorLogsRelationManager extends RelationManager
{
    protected static string $relationship = 'errorLogs';

    protected static ?string $title = 'Error logs';

    public function table(Table $table): Table
    {
        return ErrorLogResource::table($table);
    }
}
