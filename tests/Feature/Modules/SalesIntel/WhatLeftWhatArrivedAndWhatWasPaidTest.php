<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Dashboard\SalesIntelBoard;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Services\EntryCalculator;
use App\Modules\SalesIntel\Services\EntryService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ডেলিভারি, ফেরত আর আদায় — নমুনা v3-এর পর্দা ৭–৯ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - ডেলিভারি: বিল = পাঠানো × দর, নিট = (পৌঁছানো − ফেরত) × দর; পৌঁছানো পাঠানোর বেশি নয় (হাতে: ৳9,240 → ৳9,150)।
 * - ডেলিভারির সূত্র যেকোনো সারিতে: Σ সারি = বিল − (কম পৌঁছানো + ফেরত) (property test)।
 * - ফেরত: প্রতিটা সারিতে কারণ লাগে (হাতে: ৳1,260)।
 * - আদায়: কীভাবে না বললে নেয় না; অনুমোদিত হলেও ব্যাংকে না মিললে গোনা হয় না; নিজের লেখা নিজে মেলান না; "মেলেনি"-তে কারণ।
 */
final class WhatLeftWhatArrivedAndWhatWasPaidTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_delivery_of_the_approved_sample_by_hand(): void
    {
        $r = EntryCalculator::byDelivery([
            ['qty' => 120, 'qty_reached' => 118, 'qty_returned' => 0, 'rate' => '45'],
            ['qty' => 24, 'qty_reached' => 24, 'rate' => '160'],
        ]);

        $this->assertSame(['5310.0000', '3840.0000'], $r['lines']);
        $this->assertSame('9240.0000', $r['gross']);
        $this->assertSame('90.0000', $r['return']);
        $this->assertSame('9150.0000', $r['net']);
    }

    /** @return iterable<string, array{0: int}> */
    public static function seeds(): iterable
    {
        foreach (range(1, 100) as $seed) {
            yield "seed {$seed}" => [$seed];
        }
    }

    #[DataProvider('seeds')]
    public function test_the_delivery_formula_holds_for_any_lines(int $seed): void
    {
        mt_srand($seed);
        $lines = [];
        foreach (range(1, mt_rand(1, 10)) as $_) {
            $sent = mt_rand(0, 100000) / 1000;
            $reached = mt_rand(0, (int) ($sent * 1000)) / 1000;
            $lines[] = ['qty' => (string) $sent, 'qty_reached' => (string) $reached,
                'qty_returned' => (string) (mt_rand(0, (int) ($reached * 1000)) / 1000), 'rate' => (string) (mt_rand(1, 500000) / 100)];
        }

        $r = EntryCalculator::byDelivery($lines);
        $sum = array_reduce($r['lines'], fn (string $c, string $a) => bcadd($c, $a, 4), '0');

        $this->assertSame(bcsub($r['gross'], $r['return'], 4), $sum, "⛔ seed {$seed}: সারির যোগফল ≠ বিল − (কম + ফেরত)");
        $this->assertSame($r['net'], $sum);
        $this->assertGreaterThanOrEqual(0, bccomp($r['net'], '0', 4));
    }

    public function test_a_delivery_cannot_reach_more_than_was_sent_and_a_return_needs_its_reason(): void
    {
        foreach ([
            fn () => EntryCalculator::byDelivery([['qty' => 10, 'qty_reached' => 11, 'rate' => 5]]),
            fn () => EntryCalculator::byDelivery([['qty' => 10, 'qty_reached' => 8, 'qty_returned' => 9, 'rate' => 5]]),
            fn () => EntryCalculator::byReturn([['qty' => 12, 'rate' => 45]]),
            fn () => EntryCalculator::byReturn([['qty' => 12, 'rate' => 45, 'reason' => 'lost']]),
        ] as $i => $wrong) {
            try {
                $wrong();
                $this->fail("⛔ অসম্ভব এন্ট্রি {$i} গ্রহণ হল");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $r = EntryCalculator::byReturn([['qty' => 12, 'rate' => '45', 'reason' => 'expired'], ['qty' => 24, 'rate' => '30', 'reason' => 'damaged']]);
        $this->assertSame('1260.0000', $r['net']);
    }

    public function test_a_collection_counts_only_once_the_bank_matches_it(): void
    {
        $this->seed(DemoSeeder::class);
        Carbon::setTestNow('2026-12-15 12:00:00');
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $sr = User::factory()->create();
        $sr->companies()->attach($company->id, ['is_active' => true]);
        $this->actingAs($owner);

        $t = GeoUnit::query()->create(['level' => 'territory', 'code' => 'T', 'name_bn' => 'টেরিটরি']);
        $d = Distributor::query()->create(['code' => 'D-1', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $t->id]);
        $service = app(EntryService::class);
        $base = ['kind' => 'collection', 'mode' => 'value', 'entry_date' => '2026-12-01', 'distributor_id' => $d->id, 'source' => 'sr', 'gross' => '40000', 'reference' => 'DBBL-77120', 'bank_name' => 'ডাচ-বাংলা'];

        $this->expectExceptionOnce(fn () => $service->save($base, $sr), '⛔ কীভাবে না বলেই আদায় নেওয়া হল');

        $entry = $service->save($base + ['method' => 'bank'], $sr);
        $this->assertSame('claimed', $entry->fresh()?->getAttribute('match_status'));
        $service->decide($service->submit($entry, $sr), $owner, 'approved');

        $board = app(SalesIntelBoard::class);
        $this->assertSame('0.0000', $board->monthTotals(Carbon::today())['collection'], '⛔ ব্যাংকে না মিলতেই আদায় গোনা হল');

        $this->expectExceptionOnce(fn () => $service->match($entry->fresh(), $sr, true), '⛔ নিজের লেখা আদায় নিজে মেলালেন');
        $this->expectExceptionOnce(fn () => $service->match($entry->fresh(), $owner, false, ' '), '⛔ কারণ ছাড়া "মেলেনি"');

        $service->match($entry->fresh(), $owner, true);
        $this->assertSame('40000.0000', $board->monthTotals(Carbon::today())['collection']);
        Carbon::setTestNow();
    }

    private function expectExceptionOnce(callable $wrong, string $why): void
    {
        try {
            $wrong();
            $this->fail($why);
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }
}
