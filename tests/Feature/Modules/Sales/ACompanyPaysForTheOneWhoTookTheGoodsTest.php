<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\BranchSettings;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\InvoiceBilledFor;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\CounterFeatures;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ কোম্পানির বিল (অ্যাপোলোর Corporate Billing, মালিক ১৮ ডিসেম্বর ২০২৬) — বিলের গ্রাহক কোম্পানি, যিনি মাল নিলেন তাঁর নাম/ফোন/রেফ
 *   আলাদা সারিতে, আর কোম্পানির ভাগ = মোট − ক্রেতা যা দিলেন ([[PosController::keepBilledFor()]])।
 *
 * ভাঙার উপায় (প্রতিটা নিচের কোনো একটা পরীক্ষা লাল করে):
 * - হাঁটা খদ্দেরের নামে কোম্পানির বিল নিলে — হাঁটা খদ্দেরের পরীক্ষা লাল।
 * - ভাগ ভুল গুনলে (মোট বা দেওয়া টাকা ধরলে) — ভাগের পরীক্ষা লাল।
 * - সুইচ বন্ধেও নিলে — সুইচের পরীক্ষা লাল।
 */
final class ACompanyPaysForTheOneWhoTookTheGoodsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Warehouse $warehouse;

    private Product $product;

    private Customer $firm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->firstOrFail();

        $walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $this->firm = Customer::query()->whereKeyNot($walkIn)->firstOrFail();
        $this->firm->forceFill(['credit_limit' => 1000000])->save();
    }

    private function checkout(int $customerId, string $paid, string $key): TestResponse
    {
        return $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $customerId,
            'paid' => $paid,
            'idempotency_key' => $key,
            'lines' => [['product_id' => $this->product->id, 'qty' => '1', 'rate' => '2000']],
            'company_bill' => ['name' => 'Rahim Uddin', 'phone' => '01711000000', 'ref' => 'EMP-17'],
        ]);
    }

    public function test_the_company_share_is_what_the_buyer_did_not_pay(): void
    {
        $this->checkout($this->firm->id, '500', 'cb-1')->assertSessionHasNoErrors()->assertRedirect();

        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
        $row = InvoiceBilledFor::query()->where('invoice_id', $invoice->id)->firstOrFail();

        $this->assertSame('Rahim Uddin', $row->name);
        $this->assertSame('EMP-17', $row->ref);
        $this->assertSame(0, bccomp(bcsub((string) $invoice->total, '500', 4), (string) $row->company_share, 4), '⛔ কোম্পানির ভাগ = মোট − দেওয়া টাকা নয়।');
    }

    public function test_a_walk_in_buyer_cannot_be_the_company(): void
    {
        $walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        // ⓘ ডেমোর বীজ হাঁটা খদ্দের বসায় (DemoSeeder, sales.walkin_customer_id) — না থাকলে থামা, এড়িয়ে যাওয়া নয় (fc20)
        $this->assertNotSame(0, $walkIn, '⛔ ডেমোর বীজে হাঁটা খদ্দের বসানো নেই — দাবিটা মাপার কিছু নেই।');

        $this->checkout($walkIn, '500', 'cb-2')->assertSessionHasErrors('company_bill');
        $this->assertSame(0, InvoiceBilledFor::query()->count());
    }

    public function test_the_switch_off_refuses_a_company_bill(): void
    {
        app(BranchSettings::class)->set(CounterFeatures::key('company_bill'), (int) $this->company->defaultBranch()?->id, false);

        $this->checkout($this->firm->id, '500', 'cb-3')->assertSessionHasErrors('company_bill');
        $this->assertSame(0, InvoiceBilledFor::query()->count());
    }
}
