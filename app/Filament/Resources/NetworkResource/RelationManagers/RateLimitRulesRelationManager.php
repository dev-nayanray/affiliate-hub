<?php

namespace App\Filament\Resources\NetworkResource\RelationManagers;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class RateLimitRulesRelationManager extends RelationManager
{
    protected static string $relationship = 'rateLimitRules';

    protected static ?string $title = 'API rate limits';

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('endpoint_group')->required()->default('general')
                ->helperText('general, actions, reports, products, graphql, rest...'),
            Forms\Components\TextInput::make('max_requests')->numeric()->required()->minValue(1),
            Forms\Components\TextInput::make('window_seconds')->numeric()->required()->minValue(1)->helperText('60 = a minute, 3600 = an hour'),
            Forms\Components\Select::make('source')->options(['docs' => 'Network docs', 'headers' => 'Response headers', 'manual' => 'Set by hand'])->default('manual'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('endpoint_group'),
            Tables\Columns\TextColumn::make('max_requests')->label('Requests'),
            Tables\Columns\TextColumn::make('window_seconds')->label('Per')->formatStateUsing(fn ($s) => match ((int) $s) {
                1 => 'second', 60 => 'minute', 3600 => 'hour', 86400 => 'day', default => "{$s} s"
            }),
            Tables\Columns\TextColumn::make('source')->badge(),
        ])
            ->headerActions([Tables\Actions\CreateAction::make()])
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()]);
    }
}
