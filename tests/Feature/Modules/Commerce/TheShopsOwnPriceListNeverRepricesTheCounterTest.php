<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\ShopPriceLists;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use App\Modules\Sales\Services\SalesPrice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ A shop's own price list never reprices the counter (CO, 22 Dec 2026).
 *
 * <p>A price list naming no customer, type or area is a GENERAL list — the counter's price engine reads it for every
 * customer ([[SalesPrice]]). An owner who set lower web prices on such a list would silently change every counter bill,
 * and the price guard would wave the lower rate through. So:
 *  ⓵ the shop form (and a business buyer's catalog) refuses a general list, naming the way out;
 *  ⓶ a web-only list ([[ShopPriceLists::webOnly()]]) is taken, and the shop still sells at it;
 *  ⓷ with that shop in the company, every customer's counter price for the product is exactly what it was before.
 */
final class TheShopsOwnPriceListNeverRepricesTheCounterTest extends TestCase
{
    use RefreshDatabase;

    private const WEB_PRICE = '99.00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_the_shop_form_refuses_a_general_list_and_takes_a_web_only_one(): void
    {
        $general = PriceList::query()->create(['code' => 'TGENWEB', 'name_en' => 'Web (for everyone)', 'is_active' => true]);
        $form = ['code' => 'WEBGEN', 'name_en' => 'Web shop', 'name_bn' => 'ওয়েব দোকান', 'default_locale' => 'bn', 'currency' => 'BDT', 'show_sold_out' => '1'];

        $this->post(route('commerce.shop.store'), $form + ['price_list_id' => $general->id])->assertSessionHasErrors('price_list_id');
        $this->post(route('commerce.shop.store'), $form + ['trade_price_list_id' => $general->id])->assertSessionHasErrors('trade_price_list_id');
        $this->assertSame(0, Storefront::query()->where('code', 'WEBGEN')->count(), '⛔ সবার দর তালিকা নিয়ে দোকান বসে গেল');

        $web = ShopPriceLists::webOnly($general);
        $this->assertFalse(ShopPriceLists::isGeneral($web->fresh()), 'webOnly() তালিকাটা বাঁধেনি');
        $this->assertSame((int) $web->party_type_id, (int) ShopPriceLists::webOnly($web)->party_type_id, 'দ্বিতীয়বার ডাকলে ধরন বদলাল');

        $this->post(route('commerce.shop.store'), $form + ['price_list_id' => $web->id])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame((int) $web->id, (int) Storefront::query()->where('code', 'WEBGEN')->value('price_list_id'));
    }

    public function test_a_counter_sale_keeps_the_counter_price_when_the_shop_has_cheaper_web_prices(): void
    {
        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $this->assertSame(1, bccomp((string) $tea->sale_price, self::WEB_PRICE, 2), 'দৃশ্যটাই ভুল — ওয়েবের দাম কাউন্টারের নিচে নয়');

        $prices = app(SalesPrice::class);
        $customers = Customer::query()->orderBy('id')->limit(20)->get();
        $this->assertNotEmpty($customers);
        $before = $customers->mapWithKeys(fn (Customer $c) => [$c->id => (string) $prices->for($c, $tea)->price])->all();
        $walkInBefore = (string) $prices->for(null, $tea)->price;

        // ⓘ the owner's cheaper web list, made web-only, and a shop selling at it
        $list = ShopPriceLists::webOnly(PriceList::query()->create(['code' => 'TWEBCHEAP', 'name_en' => 'Web prices', 'is_active' => true]));
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => self::WEB_PRICE, 'valid_from' => now()->subDay()->toDateString()]);
        $this->post(route('commerce.shop.store'), ['code' => 'WEBCHEAP', 'name_en' => 'Cheap web', 'price_list_id' => $list->id,
            'default_locale' => 'bn', 'currency' => 'BDT'])->assertSessionHasNoErrors();

        foreach ($customers as $c) {
            $this->assertSame(0, bccomp($before[$c->id], (string) $prices->for($c, $tea)->price, 4),
                "⛔ দোকানের দর তালিকা কাউন্টারে {$c->code}-এর দাম বদলে দিল");
        }
        $this->assertSame(0, bccomp($walkInBefore, (string) $prices->for(null, $tea)->price, 4), '⛔ হাঁটা-ক্রেতার কাউন্টারের দাম বদলাল');
        $this->assertSame(1, bccomp($walkInBefore, self::WEB_PRICE, 4), '⛔ কাউন্টারে ওয়েবের সস্তা দাম বসল');
    }
}
