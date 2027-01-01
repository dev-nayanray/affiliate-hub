<?php

namespace App\Filament\Resources;

use App\Filament\Resources\NetworkResource\Pages;
use App\Filament\Resources\NetworkResource\RelationManagers;
use App\Models\Network;
use App\Models\PublisherAccount;
use App\Services\CsvExporter;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class NetworkResource extends Resource
{
    protected static ?string $model = Network::class;

    protected static ?string $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?string $navigationGroup = 'Directory';

    protected static ?int $navigationSort = 1;

    public const AUTH_TYPES = [
        'api_key' => 'API key or token',
        'basic' => 'Basic (ID + token)',
        'oauth_client' => 'OAuth client credentials',
        'oauth_code' => 'OAuth sign-in screen',
        'csv' => 'CSV only',
    ];

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Network profile')->columns(2)->schema([
                Forms\Components\TextInput::make('name')->required()->maxLength(120),
                Forms\Components\TextInput::make('slug')->required()->unique(ignoreRecord: true)->alphaDash(),
                Forms\Components\Select::make('type')->options(['network' => 'Network', 'in_house' => 'In-house program', 'marketplace' => 'Marketplace'])->required(),
                Forms\Components\TextInput::make('tracking_platform'),
                Forms\Components\TextInput::make('website')->url(),
                Forms\Components\TextInput::make('docs_url')->label('Developer docs')->url(),
                Forms\Components\TextInput::make('cookie_days')->numeric()->minValue(0),
                Forms\Components\Select::make('commission_model')->options(['CPS' => 'CPS (per sale)', 'CPA' => 'CPA (per action)', 'CPL' => 'CPL (per lead)', 'Hybrid' => 'Hybrid']),
            ]),
            Forms\Components\Section::make('Payouts')->columns(3)->schema([
                Forms\Components\TagsInput::make('payout_methods')->placeholder('Bank, PayPal, Payoneer...'),
                Forms\Components\TextInput::make('payout_min')->numeric()->label('Payout minimum'),
                Forms\Components\TextInput::make('payout_currency')->length(3)->label('Currency'),
                Forms\Components\TextInput::make('payment_schedule')->columnSpanFull(),
            ]),
            Forms\Components\Section::make('Countries and categories')->columns(2)->schema([
                Forms\Components\Repeater::make('countries')->relationship()->columns(2)->defaultItems(0)->schema([
                    Forms\Components\TextInput::make('country_code')->label('Country (ISO code)')->length(2)->required()
                        ->dehydrateStateUsing(fn ($state) => strtoupper($state)),
                    Forms\Components\Select::make('role')->options(['publisher_allowed' => 'Publishers may join', 'traffic_paid' => 'Traffic is paid'])->default('publisher_allowed')->required(),
                ]),
                Forms\Components\Select::make('categories')->relationship('categories', 'name')->multiple()->preload(),
            ]),
            Forms\Components\Section::make('Applying')->schema([
                Forms\Components\TextInput::make('signup_url')->url(),
                Forms\Components\Textarea::make('application_requirements')->rows(3),
            ]),
            Forms\Components\Section::make('Integration')->columns(2)->schema([
                Forms\Components\CheckboxList::make('auth_types')->options(self::AUTH_TYPES)->columns(2),
                Forms\Components\Select::make('driver')->label('Adapter in this system')
                    ->options(collect(config('hub.drivers'))->keys()->mapWithKeys(fn ($k) => [$k => ucfirst($k)]))
                    ->placeholder('None yet'),
                Forms\Components\Toggle::make('has_product_feed'),
                Forms\Components\Toggle::make('has_webhooks')->label('Has webhooks or postbacks'),
                Forms\Components\Textarea::make('notes')->rows(4)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['publisherAccount.connections', 'countries', 'categories']))
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable()->weight('bold')
                    ->description(fn (Network $r) => $r->website),
                Tables\Columns\TextColumn::make('type')->badge()->formatStateUsing(fn ($state) => str_replace('_', '-', $state)),
                Tables\Columns\TextColumn::make('publisherAccount.status')->label('Application')->badge()
                    ->formatStateUsing(fn ($state) => PublisherAccount::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'approved' => 'success', 'applied' => 'warning', 'rejected', 'closed' => 'danger', default => 'gray'
                    }),
                Tables\Columns\TextColumn::make('connection_status')->label('Connection')->badge()
                    ->state(fn (Network $r) => $r->connectionStatus())
                    ->formatStateUsing(fn ($state) => str_replace('_', ' ', ucfirst($state)))
                    ->color(fn ($state) => match ($state) {
                        'verified' => 'success', 'error', 'expired' => 'danger', 'draft' => 'warning', default => 'gray'
                    }),
                Tables\Columns\TextColumn::make('driver')->label('Adapter')->placeholder('none')->badge()->color('info'),
                Tables\Columns\TextColumn::make('auth_types')->label('Connects by')->badge()
                    ->formatStateUsing(fn ($state) => self::AUTH_TYPES[$state] ?? $state),
                Tables\Columns\TextColumn::make('countries.country_code')->label('Countries')->badge()->limitList(5),
                Tables\Columns\TextColumn::make('categories.name')->label('Categories')->limitList(3)->toggleable(),
                Tables\Columns\TextColumn::make('cookie_days')->label('Cookie')->suffix(' days')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')->options(['network' => 'Network', 'in_house' => 'In-house', 'marketplace' => 'Marketplace']),
                Tables\Filters\SelectFilter::make('categories')->relationship('categories', 'name')->multiple(),
                Tables\Filters\Filter::make('country')->form([
                    Forms\Components\TextInput::make('code')->label('Accepts publishers from (ISO code, e.g. BD)')->length(2),
                ])->query(fn (Builder $query, array $data) => $query->when($data['code'] ?? null, fn ($q, $code) => $q->whereHas('countries', fn ($c) => $c->where('country_code', strtoupper($code))->where('role', 'publisher_allowed')))),
                Tables\Filters\TernaryFilter::make('driver')->label('Has an adapter')->nullable(),
            ])
            ->headerActions([
                Tables\Actions\Action::make('export')->label('Export CSV')->icon('heroicon-o-arrow-down-tray')
                    ->action(fn () => app(CsvExporter::class)->download(Network::query()->with('countries', 'categories'), [
                        'slug' => 'slug', 'name' => 'name', 'type' => 'type', 'website' => 'website', 'signup_url' => 'signup_url',
                        'cookie_days' => 'cookie_days', 'commission_model' => 'commission_model', 'payout_min' => 'payout_min',
                        'payout_currency' => 'payout_currency', 'auth_types' => 'auth_types', 'driver' => 'driver',
                        'countries' => fn ($n) => $n->countries->pluck('country_code')->unique()->implode('|'),
                        'categories' => fn ($n) => $n->categories->pluck('name')->implode('|'),
                        'notes' => 'notes',
                    ], 'networks.csv')),
            ])
            ->actions([Tables\Actions\EditAction::make()])
            ->defaultSort('name');
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\RateLimitRulesRelationManager::class,
            RelationManagers\CategoryMapsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListNetworks::route('/'),
            'create' => Pages\CreateNetwork::route('/create'),
            'edit' => Pages\EditNetwork::route('/{record}/edit'),
        ];
    }
}
