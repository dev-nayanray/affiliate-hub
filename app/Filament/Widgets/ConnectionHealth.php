<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ConnectionResource;
use App\Models\Connection;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class ConnectionHealth extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Integration health';

    public function table(Table $table): Table
    {
        return $table
            ->query(Connection::query()->orderByRaw("case health when 'red' then 0 when 'amber' then 1 when 'grey' then 2 else 3 end"))
            ->columns([
                Tables\Columns\TextColumn::make('name')->url(fn (Connection $r) => ConnectionResource::getUrl('edit', ['record' => $r])),
                Tables\Columns\TextColumn::make('health')->badge()
                    ->color(fn ($state) => match ($state) {
                        'green' => 'success', 'amber' => 'warning', 'red' => 'danger', default => 'gray'
                    }),
                Tables\Columns\TextColumn::make('health_reason')->label('Why'),
                Tables\Columns\TextColumn::make('last_success_at')->label('Last good sync')->since()->placeholder('Never'),
            ])
            ->emptyStateHeading('No connections yet')
            ->emptyStateDescription('Add one under Connections > Connect a network.')
            ->paginated(false);
    }
}
