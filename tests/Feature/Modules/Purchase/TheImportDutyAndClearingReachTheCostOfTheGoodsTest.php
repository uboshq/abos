<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Purchase;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Services\PurchaseBillService;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ আমদানির শুল্ক আর সিএন্ডএফ/খালাস খরচ — ক্রয়ের ফ্যাক্টরি ভাগ (মালিক, ২২ ডিসেম্বর ২০২৬; [[PurchaseBillService::importCost()]])।
 *
 * ── এই ফাইল যা পাহারা দেয় ────────────────────────────────────────────
 *   ১. শুল্ক আর খালাস খরচ ভাড়ার মতো টাকার অনুপাতে মালের দামে ঢোকে (IAS 2 ¶১১)
 *   ২. খতিয়ানে যতটা স্তরে বসেছে ঠিক ততটাই মজুদে ডেবিট, ক্রেডিট পুরোটা ২১১৯-এ — পরিবহনের প্রদেয়-তে নয়
 *   ৩. ভাউচার মেলে; শুল্ক না থাকলে ২১১৯-এ কিছুই বসে না
 *   ৪. বিলের পাতায় দুই ঘর দেখায়
 */
final class TheImportDutyAndClearingReachTheCostOfTheGoodsTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    private Warehouse $warehouse;

    private Product $cheap;

    private Product $dear;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        app(StandardChart::class)->install();
        app(SettingsService::class)->set('purchase.receipt_needs_order', false);

        $this->supplier = Supplier::query()->firstOrFail();
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        [$this->cheap, $this->dear] = Product::query()
            ->whereNull('tax_id')->where('track_batch', false)->where('track_serial', false)->where('qc_required', false)
            ->orderBy('id')->take(2)->get()->all();
    }

    public function test_duty_and_clearing_go_into_the_cost_of_the_goods_by_value(): void
    {
        $cheapBefore = $this->valueOnHand($this->cheap);
        $dearBefore = $this->valueOnHand($this->dear);

        $bill = $this->bill('300', '200', '0');

        $this->assertSame(0, bccomp((string) $bill->import_duty, '300', 4));
        $this->assertSame(0, bccomp((string) $bill->clearing_cost, '200', 4));
        // ⓘ সস্তা সারি ১০০০ / মোট ৫০০০ — ৫০০-র এক-পঞ্চমাংশ ১০০; দামি সারি ৪০০০ — চার-পঞ্চমাংশ ৪০০
        $this->assertSame(0, bccomp(bcsub($this->valueOnHand($this->cheap), $cheapBefore, 4), '1100', 4), '⛔ শুল্ক আর খালাস সস্তা মালের দামে ঠিক ভাগে বসেনি।');
        $this->assertSame(0, bccomp(bcsub($this->valueOnHand($this->dear), $dearBefore, 4), '4400', 4), '⛔ শুল্ক আর খালাস দামি মালের দামে ঠিক ভাগে বসেনি।');
    }

    public function test_the_books_carry_it_to_its_own_payable_and_balance(): void
    {
        $bill = $this->bill('300', '200', '150');
        $entries = $this->entriesOf($bill);

        $this->assertSame(0, bccomp($this->sum($entries, StandardChart::IMPORT_CHARGES_PAYABLE, 'credit'), '500', 4), '⛔ শুল্ক আর খালাস নিজের প্রদেয় ঘরে বসেনি।');
        $this->assertSame(0, bccomp($this->sum($entries, StandardChart::TRANSPORT_PAYABLE, 'credit'), '150', 4), '⛔ ভাড়ার ঘরে শুল্ক মিশে গেছে।');
        // ⓘ মজুদে ডেবিট শুল্কছাড়া একই বিলের চেয়ে ঠিক ৫০০ বেশি — স্তরে যতটা বসেছে
        $plain = $this->sum($this->entriesOf($this->bill('0', '0', '150')), StandardChart::INVENTORY, 'debit');
        $this->assertSame(0, bccomp(bcsub($this->sum($entries, StandardChart::INVENTORY, 'debit'), $plain, 4), '500', 4), '⛔ খাতার মজুদ আর স্তরের দাম আলাদা।');

        $debit = $entries->reduce(fn (string $s, $e) => bcadd($s, (string) $e->debit, 4), '0');
        $credit = $entries->reduce(fn (string $s, $e) => bcadd($s, (string) $e->credit, 4), '0');
        $this->assertSame(0, bccomp($debit, $credit, 4), "ভাউচারটা মেলেনি — ডেবিট {$debit}, ক্রেডিট {$credit}।");
    }

    public function test_no_duty_means_nothing_on_the_import_payable(): void
    {
        $bill = $this->bill('0', '0', '0');

        $this->assertSame(0, bccomp($this->sum($this->entriesOf($bill), StandardChart::IMPORT_CHARGES_PAYABLE, 'credit'), '0', 4));
    }

    public function test_the_bill_page_shows_both(): void
    {
        $bill = $this->bill('300', '200', '0');

        $this->get(route('purchase.bill.show', $bill))->assertOk()
            ->assertSee(__('purchase::field.import_duty'))
            ->assertSee(__('purchase::field.clearing_cost'));
    }

    private function bill(string $duty, string $clearing, string $fare): PurchaseBill
    {
        $service = app(PurchaseBillService::class);
        $bill = $service->create([
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'trx_date' => now()->toDateString(),
            'transport_cost' => $fare,
            'import_duty' => $duty,
            'clearing_cost' => $clearing,
        ], [
            ['product_id' => $this->cheap->id, 'qty' => '10', 'rate' => '100', 'tax' => '0'],
            ['product_id' => $this->dear->id, 'qty' => '10', 'rate' => '400', 'tax' => '0'],
        ]);

        return $service->confirm($bill)->fresh();
    }

    private function valueOnHand(Product $product): string
    {
        return app(CostLayerService::class)->valueOnHand($product->fresh());
    }

    /** @return \Illuminate\Support\Collection<int, LedgerEntry> */
    private function entriesOf(PurchaseBill $bill)
    {
        return LedgerEntry::query()->where('source_type', PurchaseBill::drillSourceType())->where('source_id', $bill->id)->get();
    }

    /** @param  \Illuminate\Support\Collection<int, LedgerEntry>  $entries */
    private function sum($entries, string $code, string $side): string
    {
        $id = (int) Account::query()->where('code', $code)->value('id');

        return $entries->where('account_id', $id)->reduce(fn (string $s, $e) => bcadd($s, (string) $e->{$side}, 4), '0');
    }
}
