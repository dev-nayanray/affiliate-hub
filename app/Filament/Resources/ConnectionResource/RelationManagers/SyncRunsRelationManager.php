<?php

namespace App\Filament\Resources\ConnectionResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class SyncRunsRelationManager extends RelationManager
{
    protected static string $relationship = 'syncRuns';

    protected static ?string $title = 'Run history';

    public function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('started_at')->dateTime()->sortable(),
            Tables\Columns\TextColumn::make('type')->badge(),
            Tables\Columns\TextColumn::make('status')->badge()
                ->color(fn ($state) => match ($state) {
                    'success' => 'success', 'failed' => 'danger', 'partial' => 'warning', default => 'gray'
                }),
            Tables\Columns\TextColumn::make('rows_in')->label('Read'),
            Tables\Columns\TextColumn::make('rows_changed')->label('New or changed'),
            Tables\Columns\TextColumn::make('error_count')->label('Errors'),
            Tables\Columns\TextColumn::make('message')->limit(60)->tooltip(fn ($record) => $record->message),
        ])->defaultSort('started_at', 'desc');
    }
}
