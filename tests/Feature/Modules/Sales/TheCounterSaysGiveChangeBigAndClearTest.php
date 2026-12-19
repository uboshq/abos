<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Sales\Models\InvoiceExtra;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\ShiftService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ফেরত দিন — কাউন্টারে স্পষ্ট আর বড় (মালিক, ২০ ডিসেম্বর ২০২৬; Square · Shopify POS · Lightspeed-এর মতো)।
 *
 * ⛔ আগে: নগদের পপআপে টাইপ করার সময় ফেরত দেখাত, পপআপ বন্ধ হলে কাউন্টারে কোথাও নেই।
 * দাবি:
 *  - বিলের হিসাবের বাক্সে "মোট দেয়"-এর নিচে নগদ জমা আর সবচেয়ে বড় "ফেরত দিন" — পর্দা-পাঠকের ঘোষণার ঘরে;
 *  - বিল শেষে ফেরত থাকলে পুরো পর্দা: বিশাল অঙ্ক, বিল নম্বর, "নতুন বিল" — তথ্য বিক্রি শেষের পাতার একই উপাত্তে (রসিদ, ডিসপ্লে একই কথা);
 *  - ভাগে পরিশোধ (ব্যাংক + নগদ): নগদের ভাগে বেশি দিলে ফেরত নগদ থেকে, বিল জমা আর ফেরত মনে রাখে, খাতায় আদায় = বিলের টাকা।
 */
final class TheCounterSaysGiveChangeBigAndClearTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $till = app(CashTillService::class)->create(['name_en' => 'Counter CD', 'name_bn' => 'কাউন্টার CD', 'holder_id' => $owner->id]);
        app(ShiftService::class)->open($till, '0');
        $this->product = Product::query()->where('track_serial', false)->firstOrFail();
    }

    public function test_the_bill_box_has_the_change_rows_and_the_done_screen_waits(): void
    {
        $page = (string) $this->get(route('sales.pos.index', ['counter' => 1]))->assertOk()->assertViewIs('sales::pos.counter')->getContent();

        $this->assertMatchesRegularExpression('/<div aria-live="polite" data-pos-bs-change-live>/', $page, '⛔ ফেরতের ঘোষণার ঘর নেই।');
        $this->assertStringContainsString('data-pos-bs-cash', $page, '⛔ বাক্সে "নগদ জমা" নেই।');
        $this->assertStringContainsString('data-pos-bs-change', $page, '⛔ বাক্সে "ফেরত দিন" নেই।');
        $this->assertStringContainsString('data-pos-done', $page, '⛔ বিল শেষের পর্দা নেই।');
        $this->assertStringContainsString('data-pos-tp-cash', $page, '⛔ ভাগে পরিশোধে "নগদে দিলেন" ঘর নেই।');
        // ⓘ বিক্রি শেষের উপাত্ত নেই — পর্দাও জাগে না
        $this->assertStringNotContainsString('id="pos-display-paid"', $page);
    }

    public function test_after_a_cash_bill_with_change_the_page_carries_the_change_for_the_done_screen(): void
    {
        $counter = route('sales.pos.index', ['counter' => 1]);
        $page = (string) $this->followingRedirects()->from($counter)->post(route('sales.pos.checkout', ['counter' => 1]), [
            'lines' => [['product_id' => $this->product->id, 'qty' => '1', 'rate' => '700']],
            'paid' => '1000',
        ])->assertOk()->assertViewIs('sales::pos.counter')->getContent();

        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
        $this->assertSame(1, preg_match('/<script type="application\/json" id="pos-display-paid"[^>]*>(.*?)<\/script>/s', $page, $m), '⛔ বিক্রি শেষের পাতায় পরিশোধের উপাত্ত নেই।');
        $paid = json_decode($m[1], true);
        $this->assertSame((string) $invoice->document_no, $paid['bill_no']);
        $this->assertSame(0, bccomp((string) $paid['change'], bcsub('1000', (string) $invoice->total, 4), 4), '⛔ পর্দার ফেরত বিলের ফেরতের সাথে মেলে না।');
        $this->assertStringContainsString('data-pos-done', $page);
    }

    public function test_split_bank_and_cash_with_more_cash_gives_change_from_the_cash_part(): void
    {
        $bank = Account::query()->create([
            'company_id' => $this->company->id, 'code' => '1102-CHGDUE', 'name_en' => 'Change Bank', 'name_bn' => 'Change Bank',
            'parent_id' => StandardChart::find(StandardChart::BANK)->id, 'type' => Account::ASSET, 'nature' => Account::DEBIT,
            'money_kind' => Account::BANK, 'is_active' => true, 'status' => DocumentStatus::CONFIRMED,
        ]);
        $method = PaymentMethod::query()->create([
            'company_id' => $this->company->id, 'code' => 'CHGDUEBANK', 'name_en' => 'Change Bank', 'name_bn' => 'Change Bank',
            'kind' => 'bank', 'account_id' => $bank->id, 'needs_reference' => true, 'is_active' => true,
        ]);

        // ⓘ পর্দা যেমন পাঠায় ([[pos-change.js]] cashPartFor): ব্যাংকে ৫০০, নগদের ভাগে ক্রেতা যা দিলেন (৫০০), "যা দিলেন" = যোগ
        $this->from(route('sales.pos.index', ['counter' => 1]))->post(route('sales.pos.checkout', ['counter' => 1]), [
            'lines' => [['product_id' => $this->product->id, 'qty' => '1', 'rate' => '700']],
            'paid' => '1000',
            'payments' => [
                ['payment_method_id' => (string) $method->id, 'amount' => '500', 'reference' => 'CHG-1'],
                ['payment_method_id' => '', 'amount' => '500'],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
        $extra = InvoiceExtra::query()->where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertSame(0, bccomp((string) $extra->tendered, '1000', 4), '⛔ ক্রেতা মোট কত দিলেন তা বিলে নেই।');
        $this->assertSame(0, bccomp((string) $extra->change_given, bcsub('1000', (string) $invoice->total, 4), 4), '⛔ ফেরত বিলে নেই।');
        $this->assertSame(0, bccomp($invoice->collectedAmount(), (string) $invoice->total, 4), '⛔ আদায় বিলের টাকার চেয়ে আলাদা — ফেরত খাতায় উঠেছে।');
    }
}
