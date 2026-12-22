<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Models\TradeCatalog;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\ShopShelf;
use App\Modules\Commerce\Services\TradeCatalogs;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\MasterData\Support\PartyKinds;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ১৩ — প্রতিষ্ঠানের নিজের ক্যাটালগ: নিজের দামের তালিকা সবার আগে; "কেবল বাছা পণ্য" হলে বাকিগুলো তাকে নেই, অর্ডারেও বসে না।
 * ⛔ সাধারণ (B2C) গ্রাহকের ক্যাটালগ হয় না; দোকানে না তোলা পণ্য নয়; অন্য প্রতিষ্ঠান বা সাধারণ ক্রেতার তাক বদলায় না; বন্ধ করলে আগের তাক।
 */
final class ABusinessSeesItsOwnCatalogTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    public function test_a_business_gets_its_own_prices_and_only_its_chosen_products(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $other = Product::query()->create(['code' => 'CAT-2', 'name_en' => 'Catalog Other', 'name_bn' => 'Catalog Other', 'unit_id' => $tea->unit_id, 'is_active' => true]);
        $hiddenFromShop = Product::query()->create(['code' => 'CAT-3', 'name_en' => 'Not In Shop', 'name_bn' => 'Not In Shop', 'unit_id' => $tea->unit_id, 'is_active' => true]);
        // ⓘ web-only lists — the shop form refuses a general list, which would reprice the counter ([[ShopPriceLists]], CO 22 Dec 2026)
        $shelfList = \App\Modules\Commerce\Support\ShopPriceLists::webOnly(PriceList::query()->create(['code' => 'TWEBCAT', 'name_en' => 'Web', 'is_active' => true]));
        $tradeList = \App\Modules\Commerce\Support\ShopPriceLists::webOnly(PriceList::query()->create(['code' => 'TTRADECAT', 'name_en' => 'Trade', 'is_active' => true]));
        $ownList = \App\Modules\Commerce\Support\ShopPriceLists::webOnly(PriceList::query()->create(['code' => 'TOWNCAT', 'name_en' => 'Own', 'is_active' => true]));
        $day = now()->subDay()->toDateString();
        foreach ([[$shelfList, $tea, '170'], [$tradeList, $tea, '150'], [$ownList, $tea, '140'], [$shelfList, $other, '90'], [$tradeList, $other, '80']] as [$list, $p, $price]) {
            PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $p->id, 'price' => $price, 'valid_from' => $day]);
        }

        $shop = Storefront::query()->create(['code' => 'WEBCAT', 'name_en' => 'Web Catalog', 'branch_id' => $branch->id, 'price_list_id' => $shelfList->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'trade_open' => true, 'trade_price_list_id' => $tradeList->id]);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        foreach ([$tea, $other] as $p) {
            StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $p->id, 'published' => true]);
        }

        $b2b = PartyType::query()->create(['code' => 'TWBCAT', 'name_en' => 'Test Wholesale', 'name_bn' => 'পরীক্ষার পাইকারি', 'applies_to' => 'customer',
            'segment' => PartyKinds::B2B, 'is_active' => true]);
        $b2c = PartyType::query()->create(['code' => 'TRTCAT', 'name_en' => 'Test Retail', 'name_bn' => 'পরীক্ষার সাধারণ', 'applies_to' => 'customer',
            'segment' => PartyKinds::B2C, 'is_active' => true]);
        /** @var array{0: Customer, 1: Customer, 2: Customer} $people */
        $people = $this->branchCustomers((int) $branch->id, 3);
        [$trader, $otherTrader, $retail] = $people;
        $trader->forceFill(['phone' => '01719400001', 'party_type_id' => $b2b->id, 'credit_limit' => '1000000000'])->save();
        $otherTrader->forceFill(['phone' => '01719400002', 'party_type_id' => $b2b->id, 'credit_limit' => '1000000000'])->save();
        $retail->forceFill(['phone' => '01719400003', 'party_type_id' => $b2c->id])->save();

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        $this->get(route('commerce.trade_catalog.index'))->assertOk()->assertSee(__('commerce::trade_catalog.none'));

        // ⛔ সাধারণ গ্রাহক নয়; দোকানে না তোলা পণ্য নয়; "কেবল বাছা" হলে খালি নয়
        $this->post(route('commerce.trade_catalog.store'), ['storefront_id' => $shop->id, 'customer_code' => $retail->code, 'codes' => 'CAT-2'])
            ->assertSessionHasErrors('customer_code');
        $this->post(route('commerce.trade_catalog.store'), ['storefront_id' => $shop->id, 'customer_code' => $trader->code, 'codes' => "CAT-3\nNOPE-1"])
            ->assertSessionHasErrors('codes');
        $this->post(route('commerce.trade_catalog.store'), ['storefront_id' => $shop->id, 'customer_code' => $trader->code, 'only_listed' => '1', 'codes' => ''])
            ->assertSessionHasErrors('codes');
        $this->assertSame(0, TradeCatalog::query()->count());

        $this->post(route('commerce.trade_catalog.store'), ['storefront_id' => $shop->id, 'customer_code' => $trader->code,
            'price_list_id' => $ownList->id, 'only_listed' => '1', 'codes' => (string) $tea->code])->assertSessionHasNoErrors();
        $catalog = TradeCatalog::query()->sole();
        $this->assertSame([(int) $tea->id], app(TradeCatalogs::class)->productIds($catalog));
        $this->get(route('commerce.trade_catalog.index'))->assertOk()->assertSee($trader->code)->assertSee('TOWNCAT');

        $shelf = fn (bool $trade, ?int $customer) => app(ShopShelf::class)->linesFor($shop, [$tea, $other, $hiddenFromShop], null, $trade, $customer);

        // ⓘ প্রতিষ্ঠান: নিজের দাম, কেবল বাছা পণ্য
        $mine = $shelf(true, (int) $trader->id);
        $this->assertSame(0, bccomp((string) $mine[$tea->id]->price, '140', 2));
        $this->assertArrayNotHasKey($other->id, $mine);
        // ⓘ অন্য প্রতিষ্ঠান দোকানের পাইকারি তাক; সাধারণ ক্রেতা দোকানের দাম — ক্যাটালগ ছোঁয় না
        $theirs = $shelf(true, (int) $otherTrader->id);
        $this->assertSame(0, bccomp((string) $theirs[$tea->id]->price, '150', 2));
        $this->assertSame(0, bccomp((string) $theirs[$other->id]->price, '80', 2));
        $guest = $shelf(false, (int) $trader->id);
        $this->assertSame(0, bccomp((string) $guest[$tea->id]->price, '170', 2));

        // ⛔ ক্যাটালগের বাইরের পণ্য অর্ডারেও বসে না
        try {
            app(OnlineOrders::class)->place($shop, ['customer_id' => (int) $trader->id, 'fulfilment' => 'pickup', 'pay_mode' => 'account',
                'pickup_branch_id' => (int) $branch->id], [['product_id' => $other->id, 'qty' => '1']]);
            $this->fail('ক্যাটালগের বাইরের পণ্য অর্ডারে বসেছে');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines', $e->errors());
        }

        // ⓘ ক্রেতা নিজে লগইন করে দোকানে নিজের দাম দেখেন, অন্য পণ্য দেখেন না
        auth()->logout();
        $this->post(route('commerce.account.code', $shop->public_id), ['phone' => '01719400001'])->assertSessionHasNoErrors();
        $body = (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m));
        $this->post(route('commerce.account.enter', $shop->public_id), ['phone' => '01719400001', 'code' => $m[1]]);
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertSee('140.00')->assertDontSee('Catalog Other');

        // ⓘ বন্ধ করলে আগের পাইকারি তাক
        $this->actingAs($owner)->delete(route('commerce.trade_catalog.destroy', $catalog))->assertRedirect();
        $this->assertFalse((bool) $catalog->fresh()->is_active);
        $back = app(ShopShelf::class)->linesFor($shop, [$tea, $other], null, true, (int) $trader->id);
        $this->assertSame(0, bccomp((string) $back[$tea->id]->price, '150', 2));
        $this->assertArrayHasKey($other->id, $back);

        // ⛔ চাবি ছাড়া কেউ ক্যাটালগ বানাতে পারেন না
        $this->actingAs(User::factory()->create())->post(route('commerce.trade_catalog.store'), ['storefront_id' => $shop->id, 'customer_code' => $trader->code])
            ->assertForbidden();
    }
}
