<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Support\CompanyContext;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\CostLayer;
use App\Modules\Inventory\Models\CostLayerUse;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\MasterData\Models\Unit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ মজুদের স্তর প্রতিটা ভগ্নাংশ গোনে — দাম বদলে (revalue), গড়ের খরচে (costOf), পরের স্তরের চিহ্নে, আর বাতিলের বার্তায়
 * (Infection inf2d, ২৯ নভেম্বর ২০২৬: CostLayerService-এ ১৩৩টা mutant টিকে গিয়েছিল — পুরনো test-গুলো কেবল গোটা সংখ্যা দিত)।
 *
 * ⓘ সংখ্যাগুলো হাতে গোনা (bcmath, কাটা — রাউন্ড নয়), প্রতিটার পাশে হিসাব লেখা। দশমিকের ৬ ঘর থেকে ৪ ঘরে কাটা হয় শেষে,
 * তাই যেখানে ভুলটা ৪ ঘরে পৌঁছায় না, সেখানে কোনো test-ই ধরতে পারে না (সমতুল্য mutant) — সেগুলো এখানে নেই।
 */
final class TheCostLayersCountEveryFractionTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_a_new_price_with_six_decimals_moves_every_fraction_of_the_shelf_and_the_sold_part(): void
    {
        $p = $this->product();
        $costs = $this->costs();
        $costs->receive($p, '10000.5', '12.3456', 'test_receipt', 11, 'GRN-11');
        $costs->issue($p, '2500.2505', 'test_sale', 11, 'S-11');

        // ⓘ দামের পার্থক্য ১২.৩৪৫৬৭৮৯ − ১২.৩৪৫৬ = ০.০০০০৭৮৯ → ৬ ঘরে ০.০০০০৭৮
        //    তাক ৭৫০০.২৪৯৫ × ০.০০০০৭৮ = ০.৫৮৫০১৯৪৬১ → ০.৫৮৫০; বিক্রি ২৫০০.২৫০৫ × ০.০০০০৭৮ = ০.১৯৫০১৯৫৩৯ → ০.১৯৫০
        $split = $costs->revalue('test_receipt', 11, $p->id, '12.3456789', now()->toDateString());

        $this->assertSame(['shelf_qty' => '7500.2495', 'shelf_diff' => '0.5850', 'sold_qty' => '2500.2505', 'sold_diff' => '0.1950'], $split,
            '⛔ দামের পার্থক্য বা তাক/বিক্রির ভাগ দশমিকের কোনো ঘরে হারাল।');

        // ⓘ পুরনো দামে খালি করার সারি: ৭৫০০.২৪৯৫ × ১২.৩৪৫৬ = ৯২৫৯৫.০৮০২২৭ → ৯২৫৯৫.০৮০২
        $mark = CostLayerUse::query()->where('source_type', 'test_receipt:revalue')->where('source_id', 11)->sole();
        $this->assertSame(0, bccomp((string) $mark->qty, '7500.2495', 4), '⛔ খালি করার সারিতে তাকের মাল ভুল।');
        $this->assertSame(0, bccomp((string) $mark->amount, '92595.0802', 4), '⛔ খালি করার সারির টাকা দশমিকের ঘর হারাল।');
    }

    public function test_one_layer_at_the_same_price_does_not_stop_the_next_layer_from_taking_the_new_price(): void
    {
        $p = $this->product();
        $costs = $this->costs();
        // ⓘ একই চালানের দুই স্তর: প্রথমটা আগেই ১২ দরে, দ্বিতীয়টা ১০ দরে
        $costs->receive($p, '3', '12', 'test_receipt', 12, 'GRN-12');
        $costs->receive($p, '4', '10', 'test_receipt', 12, 'GRN-12');

        $split = $costs->revalue('test_receipt', 12, $p->id, '12', now()->toDateString());

        $this->assertSame(['shelf_qty' => '4.0000', 'shelf_diff' => '8.0000', 'sold_qty' => '0.0000', 'sold_diff' => '0.0000'], $split,
            '⛔ একই দামের প্রথম স্তরে এসে থেমে গেল — দ্বিতীয় স্তর নতুন দাম পেল না।');
        $this->assertSame(0, bccomp($costs->valueOnHand($p), '84', 4), '⛔ ৭টা মাল ১২ দরে (৮৪) দাঁড়াল না।');
    }

    public function test_a_change_in_the_sixth_decimal_is_still_a_new_price(): void
    {
        $p = $this->product();
        $costs = $this->costs();
        $costs->receive($p, '1000', '5', 'test_receipt', 13, 'GRN-13');

        // ⓘ ০.০০০০০১ × ১০০০ = ০.০০১
        $split = $costs->revalue('test_receipt', 13, $p->id, '5.000001', now()->toDateString());

        $this->assertSame(['shelf_qty' => '1000.0000', 'shelf_diff' => '0.0010', 'sold_qty' => '0.0000', 'sold_diff' => '0.0000'], $split,
            '⛔ ষষ্ঠ ঘরের দাম-বদল "দাম বদলায়নি" ধরা হল।');
    }

    public function test_a_cancelled_receipt_is_not_revalued(): void
    {
        $p = $this->product();
        $costs = $this->costs();
        $costs->receive($p, '5', '80', 'test_receipt', 14, 'GRN-14');
        $costs->cancelLayers('test_receipt', 14, now()->toDateString());
        $rows = [CostLayer::query()->count(), CostLayerUse::query()->count()];

        $this->assertSame(['shelf_qty' => '0.0000', 'shelf_diff' => '0.0000', 'sold_qty' => '0.0000', 'sold_diff' => '0.0000'],
            $costs->revalue('test_receipt', 14, $p->id, '90', now()->toDateString()),
            '⛔ বাতিল চালানের স্তর নতুন দামে গেল — বাতিল মালকে "বিক্রি হয়েছে" ধরল।');
        $this->assertSame($rows, [CostLayer::query()->count(), CostLayerUse::query()->count()], '⛔ বাতিল চালানে দাম-বদলের সারি লেখা হল।');
    }

    public function test_an_empty_shelf_leaves_a_mark_but_no_new_layer_and_a_tiny_shelf_still_moves(): void
    {
        $costs = $this->costs();

        // ⓘ সব বেরিয়ে গেছে — চিহ্নের সারি (শূন্য পরিমাণ) থাকে, নতুন স্তর নয়
        $all = $this->product();
        $costs->receive($all, '2', '10', 'test_receipt', 15, 'GRN-15');
        $costs->issue($all, '2', 'test_sale', 15, 'S-15');
        $layers = CostLayer::query()->where('product_id', $all->id)->count();
        $this->assertSame(['shelf_qty' => '0.0000', 'shelf_diff' => '0.0000', 'sold_qty' => '2.0000', 'sold_diff' => '2.0000'],
            $costs->revalue('test_receipt', 15, $all->id, '11', now()->toDateString()));
        $this->assertSame($layers, CostLayer::query()->where('product_id', $all->id)->count(), '⛔ খালি তাকে শূন্য মালের নতুন স্তর বসল।');
        $this->assertSame(1, CostLayerUse::query()->where('source_type', 'test_receipt:revalue')->where('source_id', 15)->count(),
            '⛔ খালি তাকের চিহ্ন নেই — পরের ডাকে বিক্রির অংশ আবার গোনা হবে।');

        // ⓘ তাকে ০.০০০৪ — ছোট হলেও মাল, নতুন দামে নতুন স্তরে যায়
        $tiny = $this->product();
        $costs->receive($tiny, '1.0004', '10', 'test_receipt', 16, 'GRN-16');
        $costs->issue($tiny, '1', 'test_sale', 16, 'S-16');
        $costs->revalue('test_receipt', 16, $tiny->id, '20', now()->toDateString());
        $this->assertSame(0, bccomp($costs->valueOnHand($tiny), '0.008', 4), '⛔ তাকের ০.০০০৪ নতুন দামে (২০) গেল না।');
    }

    public function test_a_cost_beyond_the_layers_takes_the_average_to_the_sixth_decimal(): void
    {
        $costs = $this->costs();

        // ⓘ স্তরে ১@১ আর ২@২ — মূল্য ৫, মাল ৩, গড় ৫ ÷ ৩ = ১.৬৬৬৬৬৬; বাকি ১০০০০ × ১.৬৬৬৬৬৬ = ১৬৬৬৬.৬৬; মোট ৫ + ১৬৬৬৬.৬৬
        $p = $this->product();
        $costs->receive($p, '1', '1', 'test_receipt', 17, 'GRN-17');
        $costs->receive($p, '2', '2', 'test_receipt', 18, 'GRN-18');
        $this->assertSame('16671.6600', $costs->costOf($p, '10003'), '⛔ স্তরের বাইরের অংশের গড় দশমিকের ঘর হারাল।');

        // ⓘ তাকে কেবল ০.০০০৪@১০ — তবু সেটাই গড়: ০.০০০৪ × ১০ + ০.৯৯৯৬ × ১০ = ১০
        $tiny = $this->product();
        $costs->receive($tiny, '0.0004', '10', 'test_receipt', 19, 'GRN-19');
        $this->assertSame('10.0000', $costs->costOf($tiny, '1'), '⛔ তাকের ০.০০০৪ "মাল নেই" ধরা হল — বাকিটার খরচ শূন্য।');
    }

    public function test_the_mark_for_a_later_layer_says_every_fraction_drawn(): void
    {
        $p = $this->product();
        $costs = $this->costs();
        $costs->receive(product: $p, qty: '5', unitCost: '10', sourceType: 'test.in', sourceId: 1, date: now()->subDays(10));
        $costs->receive(product: $p, qty: '5.0005', unitCost: '20', sourceType: 'test.in', sourceId: 2, date: now()->subDays(2));
        $costs->issue(product: $p, qty: '5', sourceType: 'test.sale', sourceId: 1, documentNo: 'FR-SALE-1', date: now()->subDay());
        $costs->issue(product: $p, qty: '2.0005', sourceType: 'test.sale', sourceId: 2, documentNo: 'FR-SALE-2', date: now()->subDays(5));

        $mark = AuditTrail::query()->where('action', 'cost_from_later_layer')->where('auditable_id', $p->id)->sole();
        $this->assertStringContainsString(': 2.0005 of ', (string) $mark->reason, '⛔ চিহ্নে টানা মালের দশমিক হারাল।');
    }

    public function test_a_refused_cancel_names_the_paper_not_a_row_number(): void
    {
        $costs = $this->costs();

        // ⓘ চালানের মাল বেরিয়ে গেছে — বাতিল থামে, আর বার্তায় চালানের নম্বর
        $p = $this->product();
        $costs->receive($p, '5', '10', 'test_receipt', 21, 'GRN-21');
        $costs->issue($p, '1', 'test_sale', 21, 'S-21');
        $this->assertRefusalNames('GRN-21', fn () => $costs->cancelLayers('test_receipt', 21, now()->toDateString()));

        // ⓘ ফেরত আসা মাল আবার বেরিয়ে গেছে — ফেরতের বাতিল থামে, আর বার্তায় ফেরতের নম্বর
        $q = $this->product();
        $costs->receive($q, '10', '10', 'test_receipt', 22, 'GRN-22');
        $costs->issue($q, '4', 'test_sale', 31, 'S-31');
        $costs->returnToLayers($q, '4', 'test_sale', 31, 'test_return', 32, 'SR-32');
        $costs->issue($q, '10', 'test_sale', 33, 'S-33');
        $this->assertRefusalNames('SR-32', fn () => $costs->undoReturn('test_return', 32, now()->toDateString()));
    }

    private function assertRefusalNames(string $paper, \Closure $act): void
    {
        try {
            $act();
            $this->fail("⛔ {$paper}: ছোঁয়া মাল থাকতেও থামল না।");
        } catch (ValidationException $e) {
            $this->assertStringContainsString($paper, (string) ($e->errors()['status'][0] ?? ''), "⛔ থামার বার্তায় কাগজের নম্বর ({$paper}) নেই।");
        }
    }

    private function product(): Product
    {
        return Product::query()->create(['code' => 'FR-'.mb_substr(md5(uniqid('', true)), 0, 8), 'name_en' => 'Fraction probe',
            'name_bn' => 'ভগ্নাংশের নমুনা', 'unit_id' => Unit::query()->where('code', 'PCS')->firstOrFail()->id, 'is_active' => true]);
    }

    private function costs(): CostLayerService
    {
        return app(CostLayerService::class);
    }
}
