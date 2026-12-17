<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\ShiftService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বিলের পাতায় ভ্যাটমুক্তির কারণ আর কাগজের নম্বর (১৮ ডিসেম্বর ২০২৬; [[show.blade.php]] `data-vat-exempt`)।
 * ⓘ কারণ বসানোর পথ [[ANoVatBillKeepsWhyAndWhichPaperTest]]-এ ঢাকা; এখানে কেবল পাতা, তাই ঘর দুটো সরাসরি বসানো।
 *
 * ভাঙার উপায়: ঘরটা সরালে, কারণ/নম্বর না দেখালে, বা সাধারণ বিলেও দেখালে — এই পরীক্ষা লাল।
 */
final class ANoVatBillShowsWhyOnItsPageTest extends TestCase
{
    use RefreshDatabase;

    private SalesInvoice $bill;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $till = app(CashTillService::class)->create(['name_en' => 'Counter V', 'name_bn' => 'কাউন্টার V', 'holder_id' => $owner->id]);
        app(ShiftService::class)->open($till, '0');

        $this->bill = app(PosService::class)->checkout(
            ['warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id, 'paid' => '100', 'idempotency_key' => 'novat-show'],
            [['product_id' => Product::query()->firstOrFail()->id, 'qty' => '1', 'rate' => '100']],
        )['invoice'];
    }

    public function test_a_diplomatic_bill_shows_why_and_which_paper(): void
    {
        SalesInvoice::query()->whereKey($this->bill->id)->update(['vat_exempt_reason' => 'diplomatic', 'vat_exempt_ref' => 'MOFA-2026-0412']);

        $html = (string) $this->get(route('sales.invoice.show', $this->bill->id))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<div data-vat-exempt>.*?'.preg_quote(e(__('sales::field.vat_exempt_why.diplomatic')), '#').'.*?MOFA-2026-0412.*?</div>#s', $html,
            '⛔ বিলের পাতায় ভ্যাটমুক্তির কারণ বা সনদের নম্বর নেই।');
    }

    public function test_an_exempt_goods_bill_shows_the_reason_without_a_paper(): void
    {
        SalesInvoice::query()->whereKey($this->bill->id)->update(['vat_exempt_reason' => 'exempt_goods', 'vat_exempt_ref' => null]);

        $html = (string) $this->get(route('sales.invoice.show', $this->bill->id))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<div data-vat-exempt>.*?'.preg_quote(e(__('sales::field.vat_exempt_why.exempt_goods')), '#').'\s*</dd>#s', $html,
            '⛔ ভ্যাটমুক্ত পণ্যের কারণ নেই, বা খালি নম্বরের জায়গায় কিছু বসেছে।');
    }

    public function test_an_ordinary_bill_has_no_vat_exempt_box(): void
    {
        $this->get(route('sales.invoice.show', $this->bill->id))->assertOk()->assertDontSee('data-vat-exempt', false);
    }
}
