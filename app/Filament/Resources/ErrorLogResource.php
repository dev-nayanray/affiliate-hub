<?php

namespace App\Filament\Resources;

use App\Exceptions\RateLimitedException;
use App\Filament\Resources\ErrorLogResource\Pages;
use App\Models\ErrorLog;
use App\Models\SyncJob;
use App\Services\SyncService;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** Secrets are removed before an error is saved (see ErrorLog::booted). Kept 30 days. */
class ErrorLogResource extends Resource
{
    protected static ?string $model = ErrorLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-exclamation-circle';

    protected static ?string $navigationGroup = 'Connections';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('created_at')->label('Time')->dateTime()->sortable(),
            Tables\Columns\TextColumn::make('connection.name')->label('Connection')->placeholder('—'),
            Tables\Columns\TextColumn::make('job_type')->badge()->placeholder('—'),
            Tables\Columns\TextColumn::make('http_status')->label('HTTP')->placeholder('—'),
            Tables\Columns\TextColumn::make('code')->toggleable(),
            Tables\Columns\TextColumn::make('message')->limit(80)->wrap()->searchable()->tooltip(fn ($record) => $record->message),
            Tables\Columns\TextColumn::make('endpoint')->limit(40)->toggleable(isToggledHiddenByDefault: true),
            Tables\Columns\TextColumn::make('request_id')->toggleable(isToggledHiddenByDefault: true),
            Tables\Columns\TextColumn::make('retries'),
        ])
            ->filters([
                Tables\Filters\SelectFilter::make('connection')->relationship('connection', 'name'),
                Tables\Filters\SelectFilter::make('http_status')->options([401 => '401', 403 => '403', 404 => '404', 429 => '429', 500 => '500']),
            ])
            ->actions([
                Tables\Actions\Action::make('rerun')->label('Run again')->icon('heroicon-o-arrow-path')
                    ->visible(fn (ErrorLog $r) => $r->connection_id && $r->job_type && $r->job_type !== 'csv_import')
                    ->action(function (ErrorLog $record) {
                        $job = SyncJob::firstOrCreate(['connection_id' => $record->connection_id, 'type' => $record->job_type]);
                        try {
                            $run = app(SyncService::class)->run($job);
                            Notification::make()->title("Run {$run->status}")->{$run->status === 'success' ? 'success' : 'danger'}()->send();
                        } catch (RateLimitedException $e) {
                            Notification::make()->title("Rate limit reached; resume in {$e->retryAfter} seconds")->warning()->send();
                        }
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListErrorLogs::route('/')];
    }
}
