<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PublisherAccountResource\Pages;
use App\Models\PublisherAccount;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** Network Application Information: where you stand with each network. Applying itself stays manual. */
class PublisherAccountResource extends Resource
{
    protected static ?string $model = PublisherAccount::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationGroup = 'Directory';

    protected static ?string $navigationLabel = 'Applications';

    protected static ?string $modelLabel = 'application';

    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('network_id')->relationship('network', 'name')->required()->disabledOn('edit')->unique(ignoreRecord: true),
            Forms\Components\Select::make('status')->options(PublisherAccount::STATUSES)->required(),
            Forms\Components\TextInput::make('external_account_id')->label('Your account or publisher ID'),
            Forms\Components\DatePicker::make('applied_at'),
            Forms\Components\DatePicker::make('approved_at'),
            Forms\Components\DatePicker::make('reminder_at')->label('Remind me on'),
            Forms\Components\TextInput::make('manager_contact')->label('Account manager'),
            Forms\Components\Placeholder::make('requirements')->label('What the network asks for')
                ->content(fn (?PublisherAccount $record) => $record?->network?->application_requirements ?: '—'),
            Forms\Components\Textarea::make('notes')->rows(3)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('network.name')->searchable()->sortable()->weight('bold'),
            Tables\Columns\TextColumn::make('status')->badge()
                ->formatStateUsing(fn ($state) => PublisherAccount::STATUSES[$state] ?? $state)
                ->color(fn ($state) => match ($state) {
                    'approved' => 'success', 'applied' => 'warning', 'rejected', 'closed' => 'danger', default => 'gray'
                }),
            Tables\Columns\TextColumn::make('external_account_id')->label('Account ID')->placeholder('—'),
            Tables\Columns\TextColumn::make('applied_at')->date()->sortable(),
            Tables\Columns\TextColumn::make('approved_at')->date()->sortable(),
            Tables\Columns\TextColumn::make('reminder_at')->date()->sortable()
                ->color(fn ($state) => $state && $state->isPast() ? 'danger' : null),
            Tables\Columns\TextColumn::make('network.signup_url')->label('Sign-up page')->url(fn ($record) => $record->network?->signup_url, true)->limit(30)->placeholder('—'),
        ])
            ->filters([Tables\Filters\SelectFilter::make('status')->options(PublisherAccount::STATUSES)])
            ->actions([Tables\Actions\EditAction::make()])
            ->defaultSort('status');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePublisherAccounts::route('/')];
    }
}
