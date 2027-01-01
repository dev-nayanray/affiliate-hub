<?php

namespace App\Filament\Resources\NetworkResource\RelationManagers;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class CategoryMapsRelationManager extends RelationManager
{
    protected static string $relationship = 'categoryMaps';

    protected static ?string $title = 'Category mapping';

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('external_category')->label("Network's category name or id")->required(),
            Forms\Components\Select::make('category_id')->label('Your category')->relationship('category', 'name')->searchable()->preload(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('external_category')->label("Network's category"),
            Tables\Columns\TextColumn::make('category.name')->label('Your category')->placeholder('Not mapped'),
        ])
            ->headerActions([Tables\Actions\CreateAction::make()])
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()]);
    }
}
