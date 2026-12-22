<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\ContentPage;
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
 * ⭐ গ্যাপ ৪০ — দোকানের শর্তের পাতা থাকলে (প্রকাশিত) চেকআউটে টিক বাধ্যতামূলক, অর্ডারে পাতা আর সময় লেখা;
 *    পাতা না থাকলে বা অপ্রকাশিত হলে চাওয়া হয় না; অন্য দোকানের পাতা বসানো যায় না।
 */
final class ABuyerAcceptsTheShopsTermsAtCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_terms_tick_is_required_and_recorded_only_when_the_page_is_live(): void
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
        // ⓘ web-only lists — the shop form refuses a general list, which would reprice the counter ([[ShopPriceLists]], CO 22 Dec 2026)
        $list = \App\Modules\Commerce\Support\ShopPriceLists::webOnly(PriceList::query()->create(['code' => 'TWEBTC', 'name_en' => 'Web', 'is_active' => true]));
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBTC', 'name_en' => 'Web Terms', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);
        $page = ContentPage::query()->create(['company_id' => $company->id, 'storefront_id' => $shop->id, 'slug' => 'terms', 'title_en' => 'Terms',
            'body_en' => 'Returns within 7 days.', 'is_published' => true]);

        $buy = fn (string $phone, array $extra = []) => $this->post(route('commerce.storefront.checkout', $shop->public_id),
            ['name' => 'Terms Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$tea->id => '1'], ...$extra]);

        // ⓘ শর্ত বসানো নেই — চাওয়া হয় না, অর্ডারে কিছু লেখা নয়
        $buy('01719110001')->assertSessionHasNoErrors();
        $this->assertNull(OnlineOrder::query()->latest('id')->firstOrFail()->terms_accepted_at);

        $shop->update(['terms_slug' => 'terms']);
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertSee('data-accept-terms', false);

        $buy('01719110002')->assertSessionHasErrors('accept_terms');
        $this->assertSame(1, OnlineOrder::query()->count());

        $buy('01719110003', ['accept_terms' => '1'])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->latest('id')->firstOrFail();
        $this->assertSame('terms', $order->terms_slug);
        $this->assertNotNull($order->terms_accepted_at);
        // ⓘ রিভিউ — কোন লেখায় সম্মতি: লেখার sha256; পরে পাতা বদলালেও অর্ডারের ছাপ একই থাকে
        $signed = hash('sha256', implode("\n", ['Terms', '', 'Returns within 7 days.', '']));
        $this->assertSame($signed, $order->terms_hash);
        $page->update(['body_en' => 'Returns within 3 days.']);
        $this->assertSame($signed, $order->fresh()->terms_hash);

        // ⓘ পাতা অপ্রকাশিত — অচল লিংকে সম্মতি চাওয়া হয় না
        $page->update(['is_published' => false]);
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertDontSee('data-accept-terms', false);
        $buy('01719110004')->assertSessionHasNoErrors();

        // ⛔ অন্য দোকানের পাতা বসানো যায় না
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner)->get(route('commerce.order.show', $order))->assertOk()->assertSee('data-terms-accepted', false);
        $this->put(route('commerce.shop.update', $shop), [...$shop->fresh()->only(['code', 'name_en', 'default_locale', 'currency', 'branch_id', 'price_list_id']),
            'terms_slug' => 'no-such-page'])->assertSessionHasErrors('terms_slug');
    }
}
