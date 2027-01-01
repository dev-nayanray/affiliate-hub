<?php

namespace App\Filament\Resources\ConnectionResource\RelationManagers;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

/** API Key Management: masked values only. To change a key, paste a new one on the connection form. */
class CredentialsRelationManager extends RelationManager
{
    protected static string $relationship = 'credentials';

    protected static ?string $title = 'Keys and tokens';

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('scopes'),
            Forms\Components\DatePicker::make('rotate_by'),
            Forms\Components\DateTimePicker::make('expires_at'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('key'),
            Tables\Columns\TextColumn::make('masked_hint')->label('Value')->fontFamily('mono'),
            Tables\Columns\TextColumn::make('kind')->badge(),
            Tables\Columns\TextColumn::make('key_version')->label('Key version'),
            Tables\Columns\TextColumn::make('rotate_by')->date()->placeholder('—')
                ->color(fn ($state) => $state && $state->lte(now()->addDays(14)) ? 'warning' : null),
            Tables\Columns\TextColumn::make('expires_at')->dateTime()->placeholder('—'),
            Tables\Columns\TextColumn::make('last_used_at')->since()->placeholder('Never'),
            Tables\Columns\TextColumn::make('updated_at')->label('Saved')->since(),
        ])->actions([
            Tables\Actions\EditAction::make()->label('Dates and scopes'),
            Tables\Actions\DeleteAction::make()->label('Revoke'),
        ]);
    }
}
