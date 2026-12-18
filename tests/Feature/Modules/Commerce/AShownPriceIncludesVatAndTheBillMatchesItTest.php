<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Models\Bundle;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\MasterData\Models\Tax;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ ভ্যাটসহ দাম (CO-র সিদ্ধান্ত): বিক্রির ভ্যাট চালু থাকলে দোকান দাম দেখায় ভ্যাটসহ, পাশে "ভ্যাটসহ";
 *    ⛔ দেখানো দাম × পরিমাণ = বিলের মোট, হুবহু (পয়সার গোলেও); টাকার পাতায় "এর মধ্যে ভ্যাট"।
 *    কিটেও একই। পাইকারি দোকান চাইলে ভ্যাট ছাড়া দেখায় — তখন বিল ইঞ্জিনের নিজের নিয়মে ভ্যাট যোগ করে। ভ্যাট বন্ধ: কিছুই বদলায় না।
 */
final class AShownPriceIncludesVatAndTheBillMatchesItTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Product $biscuit;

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
        app(SettingsService::class)->set('sales.vat_enabled', true);

        $vat = Tax::query()->create(['company_id' => $company->id, 'code' => 'WEB-VAT15', 'name_en' => 'VAT 15%', 'name_bn' => 'VAT 15%',
            'rate' => '15', 'kind' => 'vat', 'is_inclusive' => false, 'is_active' => true]);
        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $this->tea->forceFill(['tax_id' => $vat->id])->save();
        $this->biscuit = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();
        $this->biscuit->forceFill(['tax_id' => null])->save();

        $list = PriceList::query()->create(['code' => 'TWEBVAT', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '99.99', 'valid_from' => now()->subDay()->toDateString()]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->biscuit->id, 'price' => '30', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBVAT', 'name_en' => 'Web VAT', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->biscuit->id, 'published' => true]);
    }

    public function test_the_shown_price_includes_vat_and_shown_times_qty_is_the_bill_to_the_paisa(): void
    {
        // ⓘ 99.99 + 15% = 114.9885 → 114.99
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()
            ->assertSee('BDT 114.99', false)->assertSee(__('commerce::checkout.vat_tag'))->assertDontSee('BDT 99.99', false);

        $this->buy('01719911001', [$this->tea->id => '3', $this->biscuit->id => '2']);
        $order = OnlineOrder::query()->with('salesOrder')->latest('id')->firstOrFail();

        // ⛔ 114.99 × 3 + 30 × 2 = 404.97 — হুবহু; ভ্যাট 344.97 − 299.97 = 45.00
        $this->assertSame(0, bccomp('404.97', (string) $order->salesOrder->total, 4), 'দেখানো দাম × পরিমাণ ≠ বিলের মোট');
        $this->assertSame(0, bccomp('45.00', (string) $order->salesOrder->tax, 4));
        $this->assertSame(0, bccomp('99.99', (string) $order->salesOrder->lines->firstWhere('product_id', $this->tea->id)?->rate, 4), 'দর ভ্যাট ছাড়াই থাকে — খাতায় ভ্যাট আলাদা');

        $this->get(route('commerce.pay.show', $order->pay_token))->assertOk()
            ->assertSee('3 × 114.99', false)->assertSee(__('commerce::checkout.vat_of_which'))->assertSee('45.00')->assertSee('BDT 404.97', false);
    }

    public function test_a_kit_shows_and_bills_the_same_vat_inclusive_sum(): void
    {
        $kit = Bundle::query()->create(['storefront_id' => $this->shop->id, 'name_en' => 'Tea Pack', 'is_active' => true]);
        $kit->items()->create(['product_id' => $this->tea->id, 'qty' => '1']);
        $kit->items()->create(['product_id' => $this->biscuit->id, 'qty' => '2']);

        // ⓘ 114.99 + 2 × 30 = 174.99
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('BDT 174.99', false);

        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Kit VAT', 'phone' => '01719911002', 'fulfilment' => 'pickup', 'kit' => [$kit->id => '2'],
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, bccomp('349.98', (string) OnlineOrder::query()->with('salesOrder')->latest('id')->firstOrFail()->salesOrder->total, 4));
    }

    public function test_a_trade_shop_may_show_prices_without_vat_and_vat_off_changes_nothing(): void
    {
        $this->shop->forceFill(['prices_ex_vat' => true])->save();
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()
            ->assertSee('BDT 99.99', false)->assertSee(__('commerce::checkout.vat_added'));

        // ⓘ বিল ইঞ্জিনের নিয়মে: 299.97 + পয়সায় গোল 15% (44.9955 → 45.00)
        $this->buy('01719911003', [$this->tea->id => '3']);
        $this->assertSame(0, bccomp('344.97', (string) OnlineOrder::query()->with('salesOrder')->latest('id')->firstOrFail()->salesOrder->total, 4));

        app(SettingsService::class)->set('sales.vat_enabled', false);
        $this->shop->forceFill(['prices_ex_vat' => false])->save();
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()
            ->assertSee('BDT 99.99', false)->assertDontSee(__('commerce::checkout.vat_tag'));
        $this->buy('01719911004', [$this->tea->id => '3']);
        $this->assertSame(0, bccomp('299.97', (string) OnlineOrder::query()->with('salesOrder')->latest('id')->firstOrFail()->salesOrder->total, 4));
    }

    /** @param  array<int, string>  $qty */
    private function buy(string $phone, array $qty): void
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'VAT Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'qty' => $qty,
        ])->assertSessionHasNoErrors();
    }
}
