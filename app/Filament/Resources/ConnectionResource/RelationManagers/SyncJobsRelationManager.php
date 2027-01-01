<?php

namespace App\Filament\Resources\ConnectionResource\RelationManagers;

use App\Exceptions\RateLimitedException;
use App\Models\SyncJob;
use App\Services\SyncService;
use Cron\CronExpression;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class SyncJobsRelationManager extends RelationManager
{
    protected static string $relationship = 'syncJobs';

    protected static ?string $title = 'Scheduled sync';

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('type')->options(SyncJob::TYPES)->required(),
            Forms\Components\TextInput::make('cron')->label('Schedule (cron, UTC)')->required()->default('15 2 * * *')
                ->helperText('15 2 * * * = every day at 02:15 UTC')
                ->rule(fn () => function (string $attribute, $value, $fail) {
                    if (! CronExpression::isValidExpression((string) $value)) {
                        $fail('Not a valid cron expression.');
                    }
                }),
            Forms\Components\TextInput::make('window_days')->label('Days to look back')->numeric()->minValue(1)->maxValue(365)->default(30)
                ->helperText('Commissions change status for weeks, so each run re-reads this many days.'),
            Forms\Components\Toggle::make('paused'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('type')->badge(),
            Tables\Columns\TextColumn::make('cron')->fontFamily('mono'),
            Tables\Columns\TextColumn::make('window_days')->label('Look back')->suffix(' days'),
            Tables\Columns\IconColumn::make('paused')->boolean(),
            Tables\Columns\TextColumn::make('last_run_at')->since()->placeholder('Never'),
            Tables\Columns\TextColumn::make('next_run_at')->dateTime()->placeholder('Next check'),
            Tables\Columns\TextColumn::make('cursor.next_from')->label('Resume from')->placeholder('—'),
        ])
            ->headerActions([Tables\Actions\CreateAction::make()->after(function (SyncJob $record) {
                $record->scheduleNext();
                $record->save();
            })])
            ->actions([
                Tables\Actions\Action::make('run')->label('Run now')->icon('heroicon-o-play')->action(function (SyncJob $record) {
                    try {
                        $run = app(SyncService::class)->run($record);
                        Notification::make()->title("Run {$run->status}: {$run->rows_in} read, {$run->rows_changed} changed")
                            ->{$run->status === 'success' ? 'success' : 'danger'}()->send();
                    } catch (RateLimitedException $e) {
                        Notification::make()->title("Rate limit reached; resume in {$e->retryAfter} seconds")->warning()->send();
                    }
                }),
                Tables\Actions\EditAction::make()->after(function (SyncJob $record) {
                    $record->scheduleNext();
                    $record->save();
                }),
                Tables\Actions\DeleteAction::make(),
            ]);
    }
}
