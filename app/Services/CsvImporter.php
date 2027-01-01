<?php

namespace App\Services;

use App\Adapters\TransactionData;
use App\Models\Connection;
use App\Models\SyncRun;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use SplFileObject;
use Throwable;

/**
 * Imports a transactions report from any network (Daraz, or a network whose API is down).
 * A dry run reports new, changed and rejected rows without writing anything.
 */
class CsvImporter
{
    /** Fields the importer understands, with header words it recognises automatically. */
    public const FIELDS = [
        'external_id' => ['order id', 'order_id', 'transaction id', 'transaction_id', 'id', 'order number', 'commission id'],
        'event_at' => ['date', 'order date', 'transaction date', 'event date', 'created at', 'order_date'],
        'commission' => ['commission', 'commission amount', 'payout', 'earnings', 'commission_amount'],
        'sale_amount' => ['sale amount', 'order amount', 'amount', 'net sales', 'sale_amount', 'order value'],
        'currency' => ['currency'],
        'status' => ['status', 'order status', 'commission status'],
        'program_name' => ['advertiser', 'merchant', 'program', 'store', 'brand', 'seller'],
        'sub_id' => ['sub id', 'subid', 'sub_id', 'click ref', 'clickref', 'tracking id'],
    ];

    public function __construct(private TransactionWriter $writer) {}

    /** @return array<string, string> field => header, guessed from the file's first row */
    public function guessMapping(array $headers): array
    {
        $mapping = [];
        $normalised = array_map(fn ($h) => strtolower(trim((string) $h)), $headers);
        foreach (self::FIELDS as $field => $words) {
            foreach ($normalised as $i => $header) {
                if (in_array($header, $words, true)) {
                    $mapping[$field] = $headers[$i];
                    break;
                }
            }
        }

        return $mapping;
    }

    public function headers(string $path): array
    {
        $file = new SplFileObject($path);
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY);
        $first = $file->current() ?: [];
        if (isset($first[0])) {
            $first[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $first[0]); // strip BOM
        }

        return array_values(array_filter($first, fn ($h) => $h !== null && $h !== ''));
    }

    /**
     * @param  array<string, string>  $mapping  field => header
     * @return array{new: int, changed: int, unchanged: int, rejected: int, errors: array<int, string>}
     */
    public function import(Connection $connection, string $path, array $mapping, bool $dryRun = true, ?string $defaultCurrency = null): array
    {
        $result = ['new' => 0, 'changed' => 0, 'unchanged' => 0, 'rejected' => 0, 'errors' => []];
        foreach (['external_id', 'event_at', 'commission'] as $required) {
            if (empty($mapping[$required])) {
                $result['errors'][] = "Choose which column holds {$required}.";

                return $result;
            }
        }

        $currency = strtoupper($defaultCurrency ?: (string) $connection->setting('default_currency', config('hub.reporting_currency')));
        $file = new SplFileObject($path);
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);

        $headers = null;
        $line = 0;
        foreach ($file as $cells) {
            $line++;
            if ($cells === [null] || $cells === false) {
                continue;
            }
            if ($headers === null) {
                $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $cells[0]);
                $headers = array_map('trim', $cells);

                continue;
            }

            $row = @array_combine($headers, array_pad($cells, count($headers), null));
            if ($row === false) {
                $result['rejected']++;
                $result['errors'][] = "Line {$line}: wrong number of columns.";

                continue;
            }

            try {
                $data = $this->toData($row, $mapping, $currency);
            } catch (Throwable $e) {
                $result['rejected']++;
                if (count($result['errors']) < 50) {
                    $result['errors'][] = "Line {$line}: ".$e->getMessage();
                }

                continue;
            }

            $existing = Transaction::where('connection_id', $connection->id)->where('external_id', $data->externalId)->first();
            if ($dryRun) {
                $key = ! $existing ? 'new' : (($existing->status !== $data->status || (float) $existing->commission !== $data->commission) ? 'changed' : 'unchanged');
                $result[$key]++;

                continue;
            }

            $changed = $this->writer->write($connection, $data);
            $result[! $existing ? 'new' : ($changed ? 'changed' : 'unchanged')]++;
        }

        if (! $dryRun) {
            SyncRun::create([
                'connection_id' => $connection->id,
                'type' => 'csv_import',
                'status' => 'success',
                'started_at' => now(),
                'finished_at' => now(),
                'rows_in' => $result['new'] + $result['changed'] + $result['unchanged'] + $result['rejected'],
                'rows_changed' => $result['new'] + $result['changed'],
                'error_count' => $result['rejected'],
                'message' => 'CSV import',
            ]);
            $connection->update(['last_success_at' => now(), 'status' => 'verified']);
        }

        return $result;
    }

    private function toData(array $row, array $mapping, string $currency): TransactionData
    {
        $get = fn (string $field) => isset($mapping[$field]) && $mapping[$field] !== '' ? trim((string) ($row[$mapping[$field]] ?? '')) : null;

        $id = $get('external_id');
        if ($id === null || $id === '') {
            throw new \InvalidArgumentException('empty id');
        }

        $commission = self::number($get('commission'));
        if ($commission === null) {
            throw new \InvalidArgumentException('commission is not a number');
        }

        $date = $get('event_at');
        try {
            $eventAt = CarbonImmutable::parse((string) $date, 'UTC');
        } catch (Throwable) {
            throw new \InvalidArgumentException("date \"{$date}\" not understood");
        }

        $rowCurrency = strtoupper((string) ($get('currency') ?: $currency));
        if (! preg_match('/^[A-Z]{3}$/', $rowCurrency)) {
            throw new \InvalidArgumentException("currency \"{$rowCurrency}\" is not a 3-letter code");
        }

        return new TransactionData(
            externalId: $id,
            commission: $commission,
            currency: $rowCurrency,
            status: TransactionData::normaliseStatus($get('status')),
            eventAt: $eventAt,
            saleAmount: self::number($get('sale_amount')),
            programName: $get('program_name'),
            subId: $get('sub_id'),
            raw: $row,
        );
    }

    /** Reads "1,234.50", "৳ 1,234", "12.5 BDT" and similar. */
    public static function number(?string $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        $clean = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', $value));

        return is_numeric($clean) ? (float) $clean : null;
    }
}
