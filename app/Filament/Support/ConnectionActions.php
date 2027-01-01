<?php

namespace App\Filament\Support;

use App\Exceptions\AdapterException;
use App\Exceptions\RateLimitedException;
use App\Models\Connection;
use App\Models\SyncJob;
use App\Services\CsvImporter;
use App\Services\HealthService;
use App\Services\SyncService;
use App\Support\Scrubber;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ConnectionActions
{
    public static function test(): Action
    {
        return Action::make('test')->label('Test')->icon('heroicon-o-signal')
            ->action(function (Connection $record) {
                try {
                    $result = $record->adapter()->testConnection($record->load('credentials'));
                    $record->update(['status' => 'verified', 'last_verified_at' => now(), 'last_error' => null]);
                    Notification::make()->title($result->message)->success()->send();
                } catch (Throwable $e) {
                    $auth = $e instanceof AdapterException && $e->authProblem;
                    $record->update(['status' => $auth ? 'expired' : 'error', 'last_error' => Scrubber::text($e->getMessage())]);
                    Notification::make()->title('Test failed')->body(Scrubber::text($e->getMessage()))->danger()->persistent()->send();
                }
                app(HealthService::class)->refresh($record->fresh());
            });
    }

    public static function syncNow(): Action
    {
        return Action::make('syncNow')->label('Sync now')->icon('heroicon-o-arrow-path')
            ->visible(fn (Connection $record) => $record->driver !== 'csv')
            ->form([
                Forms\Components\Select::make('type')->options(SyncJob::TYPES)->default('transactions')->required(),
            ])
            ->action(function (Connection $record, array $data) {
                $job = SyncJob::firstOrCreate(['connection_id' => $record->id, 'type' => $data['type']]);
                try {
                    $run = app(SyncService::class)->run($job);
                    $run->status === 'success'
                        ? Notification::make()->title("Synced: {$run->rows_in} rows read, {$run->rows_changed} new or changed")->success()->send()
                        : Notification::make()->title('Sync failed')->body($run->message)->danger()->persistent()->send();
                } catch (RateLimitedException $e) {
                    Notification::make()->title("Rate limit reached; try again in {$e->retryAfter} seconds. Saved progress is kept.")->warning()->send();
                }
            });
    }

    public static function importCsv(): Action
    {
        $mapping = collect(CsvImporter::FIELDS)->keys()->map(fn ($field) => Forms\Components\TextInput::make("map.{$field}")
            ->label(str_replace('_', ' ', ucfirst($field)))
            ->placeholder('Auto-detect'))->all();

        return Action::make('importCsv')->label('Import CSV')->icon('heroicon-o-arrow-up-tray')
            ->form([
                Forms\Components\FileUpload::make('file')->label('Transactions report (.csv)')->required()
                    ->disk('local')->directory('imports')->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])->maxSize(20480),
                Forms\Components\TextInput::make('currency')->label('Currency when the file has none')->length(3)
                    ->default(fn (Connection $record) => $record->setting('default_currency')),
                Forms\Components\Toggle::make('commit')->label('Write the rows (off = dry run that only counts)')->default(false),
                Forms\Components\Section::make('Column names in your file')->description('Leave blank to detect them from the header row.')
                    ->collapsed()->columns(2)->schema($mapping),
            ])
            ->action(function (Connection $record, array $data) {
                $importer = app(CsvImporter::class);
                $path = Storage::disk('local')->path($data['file']);
                $map = array_merge(
                    $importer->guessMapping($importer->headers($path)),
                    $record->setting('csv_mapping', []),
                    array_filter($data['map'] ?? []),
                );
                $result = $importer->import($record, $path, $map, ! $data['commit'], $data['currency'] ?? null);

                if ($data['commit']) {
                    $record->update(['settings' => array_merge($record->settings ?? [], ['csv_mapping' => $map])]);
                    Storage::disk('local')->delete($data['file']);
                    app(HealthService::class)->refresh($record->fresh());
                }

                $title = ($data['commit'] ? 'Imported' : 'Dry run').": {$result['new']} new, {$result['changed']} changed, {$result['unchanged']} unchanged, {$result['rejected']} rejected";
                Notification::make()->title($title)
                    ->body(implode("\n", array_slice($result['errors'], 0, 8)) ?: null)
                    ->{$result['rejected'] || $result['errors'] ? 'warning' : 'success'}()
                    ->persistent()->send();
            });
    }
}
