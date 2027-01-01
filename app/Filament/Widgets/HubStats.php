<?php

namespace App\Filament\Widgets;

use App\Models\Connection;
use App\Models\Transaction;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class HubStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $cur = config('hub.reporting_currency');
        $since = now()->subDays(30);
        $base = Transaction::query()->where('event_at', '>=', $since)->where('status', '!=', 'reversed');

        $earned = (float) (clone $base)->sum('commission_reporting');
        $pending = (float) (clone $base)->where('status', 'pending')->sum('commission_reporting');
        $unconverted = (clone $base)->whereNull('commission_reporting')->count();

        $connected = Connection::where('status', 'verified')->count();
        $attention = Connection::whereIn('health', ['red', 'amber'])->count();

        return [
            Stat::make('Earned, last 30 days', number_format($earned, 2).' '.$cur)
                ->description($unconverted ? "{$unconverted} rows wait for an exchange rate" : 'Excludes reversed')
                ->color($unconverted ? 'warning' : 'success'),
            Stat::make('Still pending', number_format($pending, 2).' '.$cur)->description('Not yet approved by the network'),
            Stat::make('Connections', "{$connected} connected")
                ->description($attention ? "{$attention} need attention" : 'All healthy')
                ->color($attention ? 'danger' : 'success'),
        ];
    }
}
