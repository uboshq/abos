<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\ShopPause;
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
 * ⭐ গ্যাপ ২০ — দোকান সাময়িক বন্ধ: বার্তা দেখায়, অনলাইন চেকআউট ফেরে; তুলে দিলে আবার অর্ডার।
 * ⛔ শেষ শুরুর আগে নয়; ভবিষ্যতের বন্ধ এখন খাটে না; নতুনটা বসালে আগেরটা শেষ; চাবি ছাড়া নয়।
 */
final class APausedShopShowsWhyAndTakesNoOnlineOrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_pause_shows_its_message_and_stops_checkout_until_lifted(): void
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
        $list = PriceList::query()->create(['code' => 'TWEBPS', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBPS', 'name_en' => 'Web Pause', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $checkout = fn (string $phone) => $this->post(route('commerce.storefront.checkout', $shop->public_id),
            ['name' => 'Pause Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'qty' => [$tea->id => '1']]);

        $this->actingAs($owner);
        $this->get(route('commerce.shop_pause.index'))->assertOk();
        // ⛔ শেষ শুরুর আগে নয়
        $this->post(route('commerce.shop_pause.store'), ['storefront_id' => $shop->id, 'starts_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'ends_at' => now()->format('Y-m-d\TH:i'), 'message_en' => 'Bad'])->assertSessionHasErrors('ends_at');
        // ⓘ ভবিষ্যতের বন্ধ এখন খাটে না
        $this->post(route('commerce.shop_pause.store'), ['storefront_id' => $shop->id, 'starts_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'message_en' => 'Later break'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertDontSee('Later break');

        // ⓘ এখনই বন্ধ — আগেরটা শেষ হয়
        $this->actingAs($owner)->post(route('commerce.shop_pause.store'), ['storefront_id' => $shop->id,
            'ends_at' => now()->addDays(2)->format('Y-m-d\TH:i'), 'message_en' => 'Closed for Eid'])->assertSessionHasNoErrors();
        $this->assertSame(1, ShopPause::query()->where('is_active', true)->count());
        $pause = ShopPause::query()->where('is_active', true)->sole();
        auth()->logout();

        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertSee('Closed for Eid');
        $checkout('01719700001')->assertSessionHasErrors('pause');
        $this->assertSame(0, OnlineOrder::query()->count());

        // ⛔ চাবি ছাড়া তোলা নয়
        $this->actingAs(User::factory()->create())->delete(route('commerce.shop_pause.destroy', $pause))->assertForbidden();

        $this->actingAs($owner)->delete(route('commerce.shop_pause.destroy', $pause))->assertRedirect();
        auth()->logout();
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertDontSee('Closed for Eid');
        $checkout('01719700002')->assertSessionHasNoErrors();
        $this->assertSame(1, OnlineOrder::query()->count());
    }
}
