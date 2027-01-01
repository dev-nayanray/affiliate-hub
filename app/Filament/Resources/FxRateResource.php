<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FxRateResource\Pages;
use App\Models\FxRate;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** ECB rates arrive daily; currencies the ECB does not publish (such as BDT) are added here. */
class FxRateResource extends Resource
{
    protected static ?string $model = FxRate::class;

    protected static ?string $navigationIcon = 'heroicon-o-currency-dollar';

    protected static ?string $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'Exchange rates';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\DatePicker::make('date')->required()->default(now()),
            Forms\Components\TextInput::make('base')->label('1 unit of')->length(3)->required()->dehydrateStateUsing(fn ($s) => strtoupper($s)),
            Forms\Components\TextInput::make('quote')->label('equals this many of')->length(3)->required()->dehydrateStateUsing(fn ($s) => strtoupper($s)),
            Forms\Components\TextInput::make('rate')->numeric()->required()->minValue(0.00000001),
            Forms\Components\Hidden::make('source')->default('manual'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('date')->date()->sortable(),
            Tables\Columns\TextColumn::make('base'),
            Tables\Columns\TextColumn::make('quote'),
            Tables\Columns\TextColumn::make('rate')->numeric(6),
            Tables\Columns\TextColumn::make('source')->badge(),
        ])
            ->filters([Tables\Filters\SelectFilter::make('source')->options(['ecb' => 'ECB', 'manual' => 'Manual'])])
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()])
            ->defaultSort('date', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageFxRates::route('/')];
    }
}
