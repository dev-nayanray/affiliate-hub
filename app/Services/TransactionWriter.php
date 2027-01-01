<?php

namespace App\Services;

use App\Adapters\TransactionData;
use App\Models\Connection;
use App\Models\Transaction;

/** Saves transactions idempotently: the same external id updates the row instead of adding a new one. */
class TransactionWriter
{
    public function __construct(private FxService $fx) {}

    /** @return bool true when the row was new or changed */
    public function write(Connection $connection, TransactionData $t): bool
    {
        $reporting = strtoupper((string) config('hub.reporting_currency'));
        [$converted, $rate] = $this->fx->convert($t->commission, $t->currency, $reporting, $t->eventAt);

        $row = Transaction::firstOrNew([
            'connection_id' => $connection->id,
            'external_id' => $t->externalId,
        ]);

        $row->fill([
            'network_id' => $connection->networkId(),
            'program_name' => $t->programName,
            'site' => $t->site,
            'sub_id' => $t->subId,
            'sale_amount' => $t->saleAmount,
            'commission' => $t->commission,
            'currency' => strtoupper($t->currency),
            'fx_rate' => $rate,
            'commission_reporting' => $converted,
            'reporting_currency' => $reporting,
            'status' => $t->status,
            'event_at' => $t->eventAt,
            'raw' => $t->raw,
        ]);

        $changed = ! $row->exists || $row->isDirty(['commission', 'status', 'currency', 'sale_amount', 'commission_reporting']);
        $row->save();

        return $changed;
    }

    /** Fills in reporting amounts for rows that had no exchange rate when they were saved. */
    public function reconvertMissing(): int
    {
        $reporting = strtoupper((string) config('hub.reporting_currency'));
        $count = 0;
        Transaction::query()
            ->where(fn ($q) => $q->whereNull('commission_reporting')->orWhere('reporting_currency', '!=', $reporting))
            ->chunkById(500, function ($rows) use ($reporting, &$count) {
                foreach ($rows as $row) {
                    [$converted, $rate] = $this->fx->convert((float) $row->commission, $row->currency, $reporting, $row->event_at);
                    if ($converted !== null) {
                        $row->update(['commission_reporting' => $converted, 'fx_rate' => $rate, 'reporting_currency' => $reporting]);
                        $count++;
                    }
                }
            });

        return $count;
    }
}
