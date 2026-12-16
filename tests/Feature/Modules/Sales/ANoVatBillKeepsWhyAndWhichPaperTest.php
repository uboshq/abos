<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\OpeningBalanceService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\ProductService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\Tax;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\CounterVat;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SignsTheDiscountAsTheOwner;
use Tests\TestCase;

/**
 * ⭐ ট্যাক্স-ফ্রি ও কূটনৈতিক বিক্রি — ভ্যাটমুক্ত বিল কেন, আর কোন কাগজে (মালিক, ১৮ ডিসেম্বর ২০২৬)।
 * ⓘ সাহায্যকারী [[EveryCounterSaleMustMatchTheBooksFiveWaysTest]]-এর ছাঁচে: সরাসরি বিক্রির ফর্ম, নিজের পণ্য আর ডিলার।
 *
 * ভাঙার উপায়:
 * - [[DirectSaleRules]]-এ `required_if:vat_mode,exempt` সরালে — কারণহীন পরীক্ষা লাল।
 * - `vat_exempt_ref`-এর `required_if` সরালে — কাগজহীন কূটনৈতিক পরীক্ষা লাল।
 * - [[CounterVat::exemption()]] বিলে না বসালে — কারণ+নং জমার পরীক্ষা লাল।
 * - অন্য ভ্যাট বাছাইয়ে কারণ খালি না করলে — exclusive পরীক্ষা লাল।
 * - [[RetailBooksController::taxFree()]]-এ `whereNull('cancelled_at')` বা লাল দাগ সরালে — পাতার পরীক্ষা লাল।
 */
final class ANoVatBillKeepsWhyAndWhichPaperTest extends TestCase
{
    use RefreshDatabase;
    use SignsTheDiscountAsTheOwner;

    private Company $company;

    private User $owner;

    private Warehouse $warehouse;

    private Customer $dealer;

    private Product $vatted;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        app(StandardChart::class)->install();
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();

        $this->dealer = Customer::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->company->defaultBranch()?->id,
            'code' => 'CUS-NOVAT',
            'name_en' => 'No VAT Embassy',
            'credit_limit' => '0',
            'credit_days' => 0,
            'status' => DocumentStatus::CONFIRMED,
            'is_active' => true,
        ])->fresh();

        $this->vatted = $this->vattedProduct();
    }

    // ══ ফর্ম ═══════════════════════════════════════════════════════════════

    public function test_a_no_vat_sale_without_a_reason_is_refused(): void
    {
        $this->sell(['vat_mode' => 'exempt'])->assertSessionHasErrors('vat_exempt_reason');
        $this->assertSame(0, $this->bills(), '⛔ কারণ ছাড়া ভ্যাটমুক্ত বিল হয়ে গেল।');
    }

    public function test_an_unknown_reason_is_refused(): void
    {
        $this->sell(['vat_mode' => 'exempt', 'vat_exempt_reason' => 'friend', 'vat_exempt_ref' => 'X1'])->assertSessionHasErrors('vat_exempt_reason');
        $this->assertSame(0, $this->bills());
    }

    /** @return array<string, array{0: string}> */
    public static function reasonsWithPaper(): array
    {
        return array_combine(CounterVat::REASONS_WITH_PAPER, array_map(fn (string $r) => [$r], CounterVat::REASONS_WITH_PAPER));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('reasonsWithPaper')]
    public function test_a_reason_that_needs_a_paper_is_refused_without_its_number(string $reason): void
    {
        $this->sell(['vat_mode' => 'exempt', 'vat_exempt_reason' => $reason])->assertSessionHasErrors('vat_exempt_ref');
        $this->assertSame(0, $this->bills(), "⛔ {$reason}: কাগজের নম্বর ছাড়া বিল হয়ে গেল।");
    }

    public function test_a_diplomatic_sale_with_its_number_has_no_vat_and_keeps_why_and_which_paper(): void
    {
        $this->sell(['vat_mode' => 'exempt', 'vat_exempt_reason' => 'diplomatic', 'vat_exempt_ref' => '  MOFA-2026-0412 '])
            ->assertSessionHasNoErrors();

        $invoice = $this->lastBill();
        $this->assertSame(0, bccomp((string) $invoice->tax, '0', 4), '⛔ কূটনৈতিক বিলে ভ্যাট বসেছে।');
        $this->assertSame(0, bccomp((string) $invoice->total, '300', 4), '⛔ ২ × ১৫০ = ৩০০ — মোটে ভ্যাট ঢুকেছে।');
        $this->assertSame(['diplomatic', 'MOFA-2026-0412'], [$invoice->vat_exempt_reason, $invoice->vat_exempt_ref], '⛔ কারণ বা সনদের নম্বর বিলে বসেনি।');
    }

    public function test_exempt_goods_need_no_paper(): void
    {
        $this->sell(['vat_mode' => 'exempt', 'vat_exempt_reason' => 'exempt_goods'])->assertSessionHasNoErrors();

        $invoice = $this->lastBill();
        $this->assertSame(['exempt_goods', null], [$invoice->vat_exempt_reason, $invoice->vat_exempt_ref]);
    }

    public function test_an_exclusive_vat_sale_keeps_no_reason_even_if_one_was_sent(): void
    {
        $this->sell(['vat_mode' => 'exclusive', 'vat_rate' => '15', 'vat_exempt_reason' => 'tourist', 'vat_exempt_ref' => 'P1234567'], '345')
            ->assertSessionHasNoErrors();

        $invoice = $this->lastBill();
        $this->assertSame(1, bccomp((string) $invoice->tax, '0', 4), 'দৃশ্যটাই বানানো যায়নি — ভ্যাট বসেনি।');
        $this->assertSame([null, null], [$invoice->vat_exempt_reason, $invoice->vat_exempt_ref], '⛔ ভ্যাটসহ বিলে ভ্যাটমুক্তির কারণ রয়ে গেল।');
    }

    // ══ পাতা ═══════════════════════════════════════════════════════════════

    public function test_the_tax_free_page_lists_posted_no_vat_bills_but_not_cancelled_ones_and_marks_a_missing_paper_red(): void
    {
        $this->sell(['vat_mode' => 'exempt', 'vat_exempt_reason' => 'diplomatic', 'vat_exempt_ref' => 'MOFA-1'])->assertSessionHasNoErrors();
        $kept = $this->lastBill();
        $this->sell(['vat_mode' => 'exempt', 'vat_exempt_reason' => 'tourist', 'vat_exempt_ref' => 'P-2', 'confirm_duplicate' => '1'])->assertSessionHasNoErrors();
        $cancelled = $this->lastBill();
        $this->sell(['vat_mode' => 'exempt', 'vat_exempt_reason' => 'export', 'vat_exempt_ref' => 'EXP-3', 'confirm_duplicate' => '1'])->assertSessionHasNoErrors();
        $paperless = $this->lastBill();
        $this->sell(['vat_mode' => 'exclusive', 'vat_rate' => '15'], '172.50', '1')->assertSessionHasNoErrors(); // ⓘ ভ্যাটসহ বিল (১৫০ + ২২.৫০) — পাতায় আসে না
        $plain = $this->lastBill();

        // ⓘ পাতার ছাঁকনিই মাপা হয় — বাতিলের পথ নয়; পুরনো কাগজহীন সারি (এই নিয়মের আগের) হাতে বানানো
        SalesInvoice::query()->whereKey($cancelled->id)->update(['cancelled_at' => now()]);
        SalesInvoice::query()->whereKey($paperless->id)->update(['vat_exempt_ref' => null]);

        $response = $this->get(route('pos.tax_free'))->assertOk();
        $rows = collect($response->viewData('rows'))->keyBy(fn (array $row) => $row[0]['text']);

        $this->assertTrue($rows->has($kept->document_no), '⛔ ভ্যাটমুক্ত পাকা বিল পাতায় নেই।');
        $this->assertFalse($rows->has($cancelled->document_no), '⛔ বাতিল বিল ট্যাক্স-ফ্রি পাতায় এল।');
        $this->assertFalse($rows->has($plain->document_no), '⛔ ভ্যাটসহ সাধারণ বিল ট্যাক্স-ফ্রি পাতায় এল।');
        $this->assertNull($rows[$kept->document_no][4]['tone'], '⛔ কাগজসহ বিল লালে দেখাল।');
        $this->assertSame('bad', $rows[$paperless->document_no][4]['tone'], '⛔ কাগজ ছাড়া রপ্তানির সারি লালে নেই।');
        $response->assertSee('MOFA-1');
    }

    // ══ সাহায্যকারী ════════════════════════════════════════════════════════

    /** সরাসরি বিক্রি — ২ × ১৫০ (বা qty × ১৫০), পুরো নগদ ([[EveryCounterSaleMustMatchTheBooksFiveWaysTest]]-এর sell()) */
    private function sell(array $extra, string $cash = '300', string $qty = '2'): TestResponse
    {
        $lines = [['product_id' => $this->vatted->id, 'qty' => $qty, 'rate' => '150']];

        $response = $this->actingAs($this->owner)->post(route('sales.direct.store'), [
            'own_transport' => '1',
            'customer_id' => $this->dealer->id,
            'warehouse_id' => $this->warehouse->id,
            'lines' => $lines,
            'deposits' => [[
                'amount' => $cash,
                'account_id' => app(CashTillService::class)->ensurePrimaryTill()->account_id,
                'payment_method_id' => (int) PaymentMethod::query()->where('code', 'CASH')->firstOrFail()->id,
            ]],
            ...$extra,
        ]);

        $this->ownerSignsTheDiscounts();

        return $response;
    }

    private function bills(): int
    {
        return SalesInvoice::query()->where('customer_id', $this->dealer->id)->count();
    }

    private function lastBill(): SalesInvoice
    {
        $invoice = SalesInvoice::query()->where('customer_id', $this->dealer->id)->latest('id')->firstOrFail();
        $this->assertSame(DocumentStatus::CONFIRMED, $invoice->status, 'বিলটা নিশ্চিত হয়নি — দৃশ্যটাই বানানো যায়নি।');

        return $invoice;
    }

    /** ১৫% ভ্যাটের নিজের পণ্য, ২০টা খোলা মজুদে (দর ১০০) */
    private function vattedProduct(): Product
    {
        $tax = Tax::query()->where('code', 'VAT15')->first()
            ?? Tax::query()->create([
                'code' => 'VAT15', 'name_en' => 'VAT 15%', 'name_bn' => 'ভ্যাট ১৫%',
                'rate' => '15', 'kind' => 'vat', 'is_inclusive' => false, 'is_active' => true,
            ]);

        $product = app(ProductService::class)->create([
            'code' => 'NOVAT-OIL', 'name_en' => 'No VAT Oil', 'name_bn' => 'No VAT Oil',
            'unit_id' => Unit::query()->where('code', 'PCS')->value('id'),
            'purchase_price' => '100', 'sale_price' => '150', 'tax_id' => $tax->id,
        ]);

        $date = now()->subDays(3)->toDateString();
        $movement = app(StockService::class)->move(
            product: $product, warehouse: $this->warehouse,
            sourceType: 'opening', sourceId: $product->id,
            floor: '20', date: $date, narration: 'no-vat opening',
        );
        app(CostLayerService::class)->receive(
            product: $product, qty: '20', unitCost: '100',
            sourceType: 'opening', sourceId: $product->id,
            documentNo: 'OPENING', date: $date,
        );
        app(OpeningBalanceService::class)->forInventory(
            sourceId: $movement->id, documentNo: 'OPENING', amount: '2000', date: $date,
        );

        return $product->fresh();
    }
}
