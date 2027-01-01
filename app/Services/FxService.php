<?php

namespace App\Services;

use App\Models\FxRate;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;

/**
 * Converts amounts into the reporting currency. Originals are never overwritten.
 * ECB publishes daily EUR rates for about 30 currencies; others (such as BDT) are added by hand.
 */
class FxService
{
    public const ECB_DAILY = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';

    /** Rate to turn 1 unit of $from into $to, using the latest rate on or before $date. */
    public function rate(string $from, string $to, CarbonInterface $date): ?float
    {
        $from = strtoupper($from);
        $to = strtoupper($to);
        if ($from === $to) {
            return 1.0;
        }

        if ($direct = $this->lookup($from, $to, $date)) {
            return $direct;
        }
        if ($inverse = $this->lookup($to, $from, $date)) {
            return 1 / $inverse;
        }

        // Cross through EUR (how ECB publishes).
        $eurFrom = $from === 'EUR' ? 1.0 : $this->lookup('EUR', $from, $date);
        $eurTo = $to === 'EUR' ? 1.0 : $this->lookup('EUR', $to, $date);
        if ($eurFrom && $eurTo) {
            return $eurTo / $eurFrom;
        }

        return null;
    }

    /** @return array{0: ?float, 1: ?float} converted amount and rate used */
    public function convert(float $amount, string $from, string $to, CarbonInterface $date): array
    {
        $rate = $this->rate($from, $to, $date);

        return [$rate === null ? null : round($amount * $rate, 4), $rate];
    }

    /** Pulls today's ECB reference rates. Returns how many rates were stored. */
    public function fetchEcb(): int
    {
        $xml = Http::timeout(30)->get(self::ECB_DAILY)->throw()->body();

        return $this->storeEcbXml($xml);
    }

    public function storeEcbXml(string $xml): int
    {
        $doc = simplexml_load_string($xml);
        if ($doc === false) {
            return 0;
        }
        $doc->registerXPathNamespace('e', 'http://www.ecb.int/vocabulary/2002-08-01/eurofxref');
        $days = $doc->xpath('//e:Cube[@time]') ?: [];

        $count = 0;
        foreach ($days as $day) {
            $date = (string) $day['time'];
            foreach ($day->children() as $cube) {
                FxRate::updateOrCreate(
                    ['date' => $date, 'base' => 'EUR', 'quote' => (string) $cube['currency']],
                    ['rate' => (float) $cube['rate'], 'source' => 'ecb'],
                );
                $count++;
            }
        }

        return $count;
    }

    private function lookup(string $base, string $quote, CarbonInterface $date): ?float
    {
        $rate = FxRate::query()
            ->where('base', $base)->where('quote', $quote)
            ->whereDate('date', '<=', $date->toDateString())
            ->orderByDesc('date')
            ->value('rate');

        return $rate === null ? null : (float) $rate;
    }
}
