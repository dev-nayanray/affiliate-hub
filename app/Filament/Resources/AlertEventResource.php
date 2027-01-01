<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AlertEventResource\Pages;
use App\Models\AlertEvent;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class AlertEventResource extends Resource
{
    protected static ?string $model = AlertEvent::class;

    protected static ?string $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?string $navigationGroup = 'Connections';

    protected static ?string $navigationLabel = 'Alerts';

    protected static ?int $navigationSort = 4;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('created_at')->label('Time')->dateTime()->sortable(),
            Tables\Columns\TextColumn::make('level')->badge()->color(fn ($s) => $s === 'red' ? 'danger' : ($s === 'amber' ? 'warning' : 'gray')),
            Tables\Columns\TextColumn::make('title'),
            Tables\Columns\TextColumn::make('body')->limit(80)->wrap(),
            Tables\Columns\TextColumn::make('channels')->badge()->placeholder('Not sent: set mail or Telegram in .env'),
        ])->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAlertEvents::route('/')];
    }
}
