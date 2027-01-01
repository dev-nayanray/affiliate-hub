<?php

namespace App\Filament\Widgets;

use App\Models\Transaction;
use Filament\Widgets\ChartWidget;

class EarningsByNetwork extends ChartWidget
{
    protected static ?int $sort = 2;

    protected static ?string $maxHeight = '280px';

    public function getHeading(): string
    {
        return 'Earnings by network, last 30 days ('.config('hub.reporting_currency').')';
    }

    protected function getData(): array
    {
        $rows = Transaction::query()
            ->join('networks', 'networks.id', '=', 'transactions.network_id')
            ->where('event_at', '>=', now()->subDays(30))
            ->where('status', '!=', 'reversed')
            ->groupBy('networks.name')
            ->selectRaw('networks.name as network, sum(commission_reporting) as total')
            ->orderByDesc('total')
            ->get();

        return [
            'datasets' => [['label' => 'Earnings', 'data' => $rows->pluck('total')->map(fn ($v) => round((float) $v, 2))->all()]],
            'labels' => $rows->pluck('network')->all(),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
