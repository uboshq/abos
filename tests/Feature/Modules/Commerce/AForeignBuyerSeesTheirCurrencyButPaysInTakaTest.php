<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\Currency;
use App\Modules\MasterData\Models\ExchangeRate;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ D6 মাল্টি-কারেন্সি (30 Dec 2026):
 *    দোকানে চালু আর আজ হার আছে এমন মুদ্রাই বাছা যায়; দাম আন্দাজে (≈) মাস্টার ডেটার হারে;
 *    অর্ডারের বিল টাকায়, কেবল "কী দেখেছিলেন" লেখা; হার না থাকা মুদ্রা দেখানো হয় না।
 */
final class AForeignBuyerSeesTheirCurrencyButPaysInTakaTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        app(SettingsService::class)->set('master_data.multi_currency_enabled', true);

        $usd = Currency::query()->firstOrCreate(['code' => 'USD'], ['name_en' => 'US Dollar', 'symbol' => '$', 'decimal_places' => 2, 'is_active' => true, 'is_default' => false]);
        $usd->forceFill(['is_active' => true, 'is_default' => false, 'decimal_places' => 2])->save();
        ExchangeRate::query()->create(['currency_id' => $usd->id, 'effective_from' => now()->subDay()->toDateString(), 'rate' => '120']);
        // ⓘ হার নেই — দেখানো হবে না
        $gbp = Currency::query()->firstOrCreate(['code' => 'GBP'], ['name_en' => 'Pound', 'symbol' => '£', 'decimal_places' => 2, 'is_active' => true, 'is_default' => false]);
        $gbp->rates()->delete();

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBM', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBM', 'name_en' => 'Web Money', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'show_currencies' => ['USD', 'GBP']]);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
    }

    public function test_no_currency_choice_when_the_company_works_in_one_currency(): void
    {
        app(SettingsService::class)->set('master_data.multi_currency_enabled', false);
        $this->get(route('commerce.storefront.show', $this->shop->public_id).'?cur=USD')->assertOk()->assertDontSee('≈ USD', false);
    }

    public function test_prices_show_in_usd_but_the_order_and_bill_stay_in_taka(): void
    {
        $page = route('commerce.storefront.show', $this->shop->public_id);

        $this->get($page)->assertOk()->assertSee('USD')->assertDontSee('GBP')->assertDontSee('≈ USD');
        // ⓘ 170 ÷ 120 = 1.4166… → 1.42
        $this->get($page.'?cur=USD')->assertOk()->assertSee('BDT 170.00', false)->assertSee('≈ USD 1.42', false);
        // ⓘ হার নেই এমন মুদ্রা বাছা যায় না
        $this->get($page.'?cur=GBP')->assertOk()->assertDontSee('≈ GBP');

        $this->get($page.'?cur=USD')->assertOk();
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Abroad Buyer', 'phone' => '01719900021', 'fulfilment' => 'pickup', 'qty' => [$this->tea->id => '1'],
        ])->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->with('salesOrder')->latest('id')->firstOrFail();
        $this->assertSame('USD', $order->shown_currency);
        $this->assertSame(0, bccomp('120', (string) $order->shown_rate, 6));
        // ⛔ বিল টাকায় — মুদ্রা বাছায় অঙ্ক বদলায় না
        $this->assertSame(0, bccomp('170', (string) $order->salesOrder?->total, 2));
    }

    /** ⭐ abos-64 — একটা পাতায় একটা মুদ্রার হার একবারই পড়া হয় (দাম যত লাইনই হোক) */
    public function test_a_page_reads_each_rate_once(): void
    {
        $page = route('commerce.storefront.show', $this->shop->public_id);
        $this->get($page.'?cur=USD')->assertOk();

        $table = (new ExchangeRate)->getTable();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($page)->assertOk()->assertSee('≈ USD', false);
        $reads = collect(DB::getQueryLog())->filter(fn (array $q) => str_contains($q['query'], $table))->count();
        DB::disableQueryLog();

        // ⓘ দোকানে চালু প্রতিটা মুদ্রায় একবার (হার না থাকা মুদ্রাও একবার দেখা হয়)
        $this->assertSame(count((array) $this->shop->fresh()->show_currencies), $reads, 'হার '.$reads.' বার পড়া হলো');
    }
}
