<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Services\CsvImporter;
use App\Services\FxService;
use Carbon\CarbonImmutable;

class CsvAndFxTest extends HubTestCase
{
    private function csv(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, $content);

        return $path;
    }

    public function test_daraz_style_csv_dry_run_then_commit(): void
    {
        $this->rate('USD', 'BDT', 120.0);
        $c = $this->connection('daraz-bd', 'csv', ['default_currency' => 'BDT']);
        $path = $this->csv("\xEF\xBB\xBFOrder ID,Order Date,Seller,Commission,Status\n"
            ."D-1,2026-12-05,Tech Shop,\"1,200.00\",Confirmed\n"
            ."D-2,2026-12-06,Tech Shop,৳ 240,Pending\n"
            ."D-3,not a date,Tech Shop,10,Pending\n"
            .",2026-12-07,Tech Shop,10,Pending\n");

        $importer = app(CsvImporter::class);
        $mapping = $importer->guessMapping($importer->headers($path));
        $this->assertSame(['external_id' => 'Order ID', 'event_at' => 'Order Date', 'commission' => 'Commission', 'status' => 'Status', 'program_name' => 'Seller'], $mapping);

        $dry = $importer->import($c, $path, $mapping, true);
        $this->assertSame(2, $dry['new']);
        $this->assertSame(2, $dry['rejected']);
        $this->assertSame(0, Transaction::count());

        $done = $importer->import($c, $path, $mapping, false);
        $this->assertSame(2, $done['new']);
        $t = Transaction::where('external_id', 'D-1')->first();
        $this->assertSame('BDT', $t->currency);
        $this->assertSame('approved', $t->status);
        $this->assertEqualsWithDelta(10.0, (float) $t->commission_reporting, 0.0001);

        $again = $importer->import($c, $path, $mapping, false);
        $this->assertSame(2, $again['unchanged']);
        $this->assertSame(2, Transaction::count());
    }

    public function test_fx_uses_inverse_and_eur_cross_rates(): void
    {
        $fx = app(FxService::class);
        $this->rate('EUR', 'USD', 1.10);
        $this->rate('EUR', 'GBP', 0.85);
        $date = CarbonImmutable::parse('2026-12-10');

        $this->assertEqualsWithDelta(1 / 1.10, $fx->rate('USD', 'EUR', $date), 1e-9);
        $this->assertEqualsWithDelta(1.10 / 0.85, $fx->rate('GBP', 'USD', $date), 1e-9);
        $this->assertNull($fx->rate('BDT', 'USD', $date));
        $this->assertNull($fx->rate('USD', 'EUR', CarbonImmutable::parse('2026-11-01')), 'no rate before the first known date');
    }

    public function test_ecb_xml_is_stored(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><gesmes:Envelope xmlns:gesmes="http://www.gesmes.org/xml/2002-08-01" xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref"><Cube><Cube time="2026-12-31"><Cube currency="USD" rate="1.0912"/><Cube currency="GBP" rate="0.8601"/></Cube></Cube></gesmes:Envelope>';
        $this->assertSame(2, app(FxService::class)->storeEcbXml($xml));
    }
}
