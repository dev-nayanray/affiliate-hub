<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TransactionResource\Pages;
use App\Models\Transaction;
use App\Services\CsvExporter;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Unified reporting: every network's commissions in one list, in the original and the reporting currency. */
class TransactionResource extends Resource
{
    protected static ?string $model = Transaction::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'Earnings';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $reporting = config('hub.reporting_currency');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('network', 'connection'))
            ->columns([
                Tables\Columns\TextColumn::make('event_at')->label('Date')->dateTime('d M Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('network.name')->label('Network')->sortable(),
                Tables\Columns\TextColumn::make('program_name')->label('Advertiser')->searchable()->limit(30),
                Tables\Columns\TextColumn::make('commission')->label('Commission')
                    ->formatStateUsing(fn ($state, Transaction $r) => number_format((float) $state, 2).' '.$r->currency),
                Tables\Columns\TextColumn::make('commission_reporting')->label("In {$reporting}")->numeric(2)->placeholder('No rate yet')
                    ->summarize(Sum::make()->label('Total')->numeric(2)),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn ($state) => match ($state) {
                        'approved', 'paid' => 'success', 'reversed' => 'danger', default => 'warning'
                    }),
                Tables\Columns\TextColumn::make('sub_id')->label('Sub-ID')->searchable()->toggleable(),
                Tables\Columns\TextColumn::make('site')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('external_id')->label('Network ID')->searchable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('network')->relationship('network', 'name')->multiple(),
                Tables\Filters\SelectFilter::make('status')->options(Transaction::STATUSES)->multiple(),
                Tables\Filters\Filter::make('dates')->form([
                    Forms\Components\DatePicker::make('from'),
                    Forms\Components\DatePicker::make('until'),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('event_at', '>=', $d))
                    ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('event_at', '<=', $d))),
            ])
            ->headerActions([
                Tables\Actions\Action::make('export')->label('Export CSV')->icon('heroicon-o-arrow-down-tray')
                    ->action(fn ($livewire) => app(CsvExporter::class)->download(
                        $livewire->getFilteredTableQuery()->with('network'),
                        [
                            'date' => fn ($t) => $t->event_at?->toIso8601String(), 'network' => 'network.name', 'advertiser' => 'program_name',
                            'network_id' => 'external_id', 'commission' => 'commission', 'currency' => 'currency',
                            'commission_reporting' => 'commission_reporting', 'reporting_currency' => 'reporting_currency',
                            'fx_rate' => 'fx_rate', 'status' => 'status', 'sub_id' => 'sub_id', 'site' => 'site',
                        ],
                        'earnings.csv',
                    )),
            ])
            ->defaultSort('event_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListTransactions::route('/')];
    }
}
