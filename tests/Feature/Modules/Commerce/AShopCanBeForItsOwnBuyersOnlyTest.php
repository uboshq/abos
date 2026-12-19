<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৩৮ — কেবল নিজের ক্রেতার দোকান: অতিথি লগইনের পাতায় যান, কিছুই (দাম, পণ্যের পাতা, ফিড) দেখেন না, অর্ডার দিতে পারেন না;
 *    পেমেন্ট লিংক আর লগইনের পাতা খোলে; robots.txt সব বন্ধ; লগইন করা চেনা ক্রেতা আগের মতো কেনেন।
 */
final class AShopCanBeForItsOwnBuyersOnlyTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    public function test_a_guest_sees_only_the_login_and_a_known_buyer_shops_as_before(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন অনলাইন ক্রেতার শুরুর বাকি-সীমা (CO, 20 Dec 2026) — নিয়ম ক-তে ক্যাশ অন ডেলিভারি সীমায় মাপা হয়, আর নতুন ক্রেতা সীমা ০ নিয়ে
        //   জন্মান; এই পরীক্ষা বাকির নিয়মের নয়, তাই দোকানের নিজের সেটিংয়ে শুরুর সীমা (ch1, 20 Dec 2026)
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '1000000');
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBBO', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBBO', 'name_en' => 'Web Own Buyers', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $tea->id, 'published' => true]);

        // ⓘ চালুর আগে একজন কিনেছিলেন — তাঁর ফোন এখন দোকানের চেনা
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), ['name' => 'Known Buyer', 'phone' => '01719800001',
            'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        $paid = OnlineOrder::query()->firstOrFail();

        $this->shop->update(['buyers_only' => true]);
        $login = route('commerce.account.login', $this->shop->public_id);

        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertRedirect($login);
        $this->get(route('commerce.storefront.sitemap', $this->shop->public_id))->assertRedirect($login);
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), ['name' => 'Stranger', 'phone' => '01719800002',
            'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$tea->id => '1']])->assertForbidden();
        $this->assertSame(1, OnlineOrder::query()->count());

        $this->get($login)->assertOk();
        $this->get(route('commerce.pay.show', $paid->pay_token))->assertOk();
        $this->get(route('commerce.storefront.robots', $this->shop->public_id))->assertOk()->assertSee('Disallow: /');

        // ⓘ অচেনা ফোনে কোড যায় না
        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => '01719800002'])->assertSessionHasNoErrors();
        $this->assertSame(0, SmsOutbox::query()->where('source', 'commerce_login')->count());

        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => '01719800001'])->assertSessionHasNoErrors();
        $body = (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m));
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => '01719800001', 'code' => $m[1]])->assertRedirect();

        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('Premium Tea 250gm');
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), ['name' => 'Known Buyer', 'phone' => '01719800001',
            'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        $this->assertSame(2, OnlineOrder::query()->count());

        // ⓘ রিভিউ — দোকানের ফর্মে স্পষ্ট লেখা: চালু করলে ফিড আর হেডলেস API-ও বন্ধ
        $this->actingAs(\App\Models\User::query()->where('email', 'owner@abos.test')->firstOrFail())
            ->get(route('commerce.shop.edit', $this->shop))->assertOk()->assertSee(__('commerce::shop.field.buyers_only'));
    }
}
