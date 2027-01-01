<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ConnectionResource\Pages;
use App\Filament\Resources\ConnectionResource\RelationManagers;
use App\Filament\Support\ConnectionActions;
use App\Models\Connection;
use App\Models\PublisherAccount;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ConnectionResource extends Resource
{
    protected static ?string $model = Connection::class;

    protected static ?string $navigationIcon = 'heroicon-o-link';

    protected static ?string $navigationGroup = 'Connections';

    protected static ?int $navigationSort = 1;

    public const AUTH_FOR_DRIVER = ['awin' => 'api_key', 'impact' => 'basic', 'cj' => 'api_key', 'csv' => 'csv'];

    public static function form(Form $form): Form
    {
        $drivers = collect(config('hub.drivers'));

        $settingFields = [];
        $secretFields = [];
        foreach ($drivers as $driver => $class) {
            foreach ($class::settingFields() as $key => $label) {
                $settingFields[] = Forms\Components\TextInput::make("settings.{$key}")->label($label)
                    ->visible(fn (Get $get) => $get('driver') === $driver)
                    ->required(fn (Get $get) => $get('driver') === $driver && $driver !== 'csv');
            }
            foreach ($class::credentialFields() as $key => $label) {
                $secretFields[] = Forms\Components\TextInput::make("secrets.{$key}")->label($label)
                    ->password()->autocomplete('new-password')->dehydrated(false)
                    ->visible(fn (Get $get) => $get('driver') === $driver)
                    ->required(fn (Get $get, string $operation) => $get('driver') === $driver && $operation === 'create')
                    ->helperText(fn (?Connection $record) => $record && ($c = $record->credentials->firstWhere('key', $key))
                        ? "Saved as {$c->masked_hint}. Leave blank to keep it; paste a new value to replace it."
                        : 'Stored encrypted; you will only see the last 4 characters after saving.');
            }
        }

        return $form->schema([
            Forms\Components\Section::make('Connection')->columns(2)->schema([
                Forms\Components\Select::make('publisher_account_id')->label('Network')
                    ->options(fn () => PublisherAccount::with('network')->get()->mapWithKeys(fn ($a) => [$a->id => $a->network->name]))
                    ->required()->searchable()->live()
                    ->afterStateUpdated(function ($state, Forms\Set $set) {
                        $driver = PublisherAccount::find($state)?->network?->driver;
                        if ($driver) {
                            $set('driver', $driver);
                        }
                    }),
                Forms\Components\TextInput::make('name')->required()->placeholder('Awin - DeskStack'),
                Forms\Components\Select::make('driver')->label('Adapter')->required()->live()
                    ->options($drivers->keys()->mapWithKeys(fn ($d) => [$d => ucfirst($d)])),
                Forms\Components\Select::make('report_timezone')->label("Network's report time zone")
                    ->options(fn () => collect(timezone_identifiers_list())->mapWithKeys(fn ($z) => [$z => $z]))
                    ->searchable()->default('UTC'),
            ]),
            Forms\Components\Section::make('Settings')->columns(2)->schema($settingFields)
                ->visible(fn (Get $get) => filled($get('driver'))),
            Forms\Components\Section::make('Keys and tokens')->description('Use read-only keys where the network offers them. Nothing here is ever shown again in full.')
                ->columns(2)->schema(array_merge($secretFields, [
                    Forms\Components\DatePicker::make('rotate_by')->label('Rotate keys by')->dehydrated(false)
                        ->helperText('A warning shows 14 days before.'),
                ]))
                ->visible(fn (Get $get) => filled($get('driver')) && $get('driver') !== 'csv'),
            Forms\Components\Section::make('Advanced')->collapsed()->schema([
                Forms\Components\TextInput::make('api_base_url')->url()->placeholder('Leave blank for the network default'),
                Forms\Components\TextInput::make('region'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('publisherAccount.network'))
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->weight('bold')
                    ->description(fn (Connection $r) => $r->publisherAccount?->network?->name),
                Tables\Columns\TextColumn::make('driver')->badge()->color('info'),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn ($state) => match ($state) {
                        'verified' => 'success', 'error', 'expired' => 'danger', default => 'warning'
                    }),
                Tables\Columns\IconColumn::make('health')->label('Health')
                    ->icon(fn ($state) => match ($state) {
                        'green' => 'heroicon-o-check-circle', 'amber' => 'heroicon-o-exclamation-triangle', 'red' => 'heroicon-o-x-circle', default => 'heroicon-o-minus-circle'
                    })
                    ->color(fn ($state) => match ($state) {
                        'green' => 'success', 'amber' => 'warning', 'red' => 'danger', default => 'gray'
                    })
                    ->tooltip(fn (Connection $r) => $r->health_reason),
                Tables\Columns\TextColumn::make('health_reason')->label('Why')->limit(50)->toggleable(),
                Tables\Columns\TextColumn::make('last_success_at')->label('Last good sync')->since()->placeholder('Never')->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['draft' => 'Draft', 'verified' => 'Verified', 'error' => 'Error', 'expired' => 'Expired']),
                Tables\Filters\SelectFilter::make('health')->options(['green' => 'Green', 'amber' => 'Amber', 'red' => 'Red', 'grey' => 'Not synced']),
            ])
            ->actions([
                ConnectionActions::test(),
                ConnectionActions::syncNow(),
                ConnectionActions::importCsv(),
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\CredentialsRelationManager::class,
            RelationManagers\SyncJobsRelationManager::class,
            RelationManagers\SyncRunsRelationManager::class,
            RelationManagers\ErrorLogsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListConnections::route('/'),
            'create' => Pages\CreateConnection::route('/create'),
            'edit' => Pages\EditConnection::route('/{record}/edit'),
        ];
    }
}
