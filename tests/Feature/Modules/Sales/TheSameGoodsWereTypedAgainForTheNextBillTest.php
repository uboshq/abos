<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\DirectSaleService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * একই ক্রেতা একই মাল আবার নিলে সব সারি আবার লিখতে হত (অডিট D-06, ৩০ ডিসেম্বর ২০২৬) — এখন "এই বিলের কপি"।
 */
final class TheSameGoodsWereTypedAgainForTheNextBillTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $biscuit;

    private SalesInvoice $bill;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->biscuit = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();

        $this->bill = app(DirectSaleService::class)->complete([
            'customer_id' => Customer::query()->where('name_en', 'Rahim Traders')->value('id'),
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'own_transport' => '1',
        ], [['product_id' => $this->biscuit->id, 'qty' => '3', 'rate' => '10', 'free_qty' => '0']])['invoice']->fresh();
    }

    public function test_the_same_goods_open_as_a_new_sale_at_todays_price(): void
    {
        $this->biscuit->forceFill(['sale_price' => '17'])->save();
        $bills = SalesInvoice::query()->count();

        $this->get(route('sales.invoice.show', $this->bill))->assertOk()->assertSee('data-copy-bill', false);

        $this->get(route('sales.direct.create', ['copy' => $this->bill->id]))->assertOk()
            ->assertSee($this->bill->document_no)
            ->assertViewHas('sourceResume', function ($r) {
                $lines = collect($r['screen']['lines'] ?? []);

                return $r['invoiceId'] === '' && (int) $r['customerId'] === (int) $this->bill->customer_id
                    && $lines->pluck('id')->unique()->all() === [(int) $this->biscuit->id]
                    && bccomp((string) $lines->reduce(fn ($s, $l) => bcadd($s, $l['qty'], 4), '0'), '3', 4) === 0
                    && $lines->every(fn ($l) => bccomp($l['rate'], '17', 4) === 0 && $l['freeQty'] === '0');
            });

        $this->assertSame($bills, SalesInvoice::query()->count(), 'কপি খোলা কিছুই লেখে না');
    }

    public function test_goods_no_longer_sold_are_not_copied(): void
    {
        $this->biscuit->forceFill(['is_active' => false])->save();

        $this->get(route('sales.direct.create', ['copy' => $this->bill->id]))->assertOk()
            ->assertViewHas('sourceResume', fn ($r) => $r === null);
    }

    public function test_without_the_key_to_see_bills_nothing_opens(): void
    {
        $seller = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id()]);
        $seller->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $seller->givePermissionTo(['sales.invoice.create', 'sales.challan.create']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($seller)->get(route('sales.direct.create', ['copy' => $this->bill->id]))->assertOk()
            ->assertViewHas('sourceResume', fn ($r) => $r === null);
    }
}
