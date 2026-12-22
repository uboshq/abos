<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\OnlineOrderStatus;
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
 * ⭐ E4 (3 Jan 2028) — সময়-ঘর: দোকান চালু করলে ক্রেতাকে বাছতেই হয়; আগাম সময়ের আগের ঘর আসে না; ভরা ঘর বন্ধ, বাতিল অর্ডার জায়গা ছাড়ে;
 *    বাছা সময় অর্ডারে আর পেমেন্টের পাতায়; দোকানের ফর্ম ভুল ঘর ফেরায়।
 */
final class ABuyerChoosesWhenAndAFullWindowClosesTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $this->travelTo(now()->startOfDay()->setTime(8, 0));

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        // ⓘ web-only lists — the shop form refuses a general list, which would reprice the counter ([[ShopPriceLists]], CO 22 Dec 2026)
        $list = \App\Modules\Commerce\Support\ShopPriceLists::webOnly(PriceList::query()->create(['code' => 'TWEBT4', 'name_en' => 'Web', 'is_active' => true]));
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBT4', 'name_en' => 'Web Page', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        $this->shop->forceFill(['slots_on' => true, 'slot_windows' => ['10:00-12:00', '16:00-18:00'], 'slot_days' => 2, 'slot_capacity' => 1, 'slot_lead_minutes' => 60])->save();
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_the_buyer_must_choose_and_the_choice_lands_on_the_order(): void
    {
        $today = now()->toDateString();
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('name="slot"', false)->assertSee($today.'|10:00-12:00', false);

        $this->checkout('01719900061', null)->assertSessionHasErrors('slot');
        $this->checkout('01719900061', 'nonsense')->assertSessionHasErrors('slot');
        $this->checkout('01719900061', $today.'|16:00-18:00')->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->latest('id')->firstOrFail();
        $this->assertSame($today, $order->slot_date?->toDateString());
        $this->assertSame('16:00-18:00', $order->slot_window);
        $this->get(route('commerce.pay.show', $order->pay_token))->assertOk()->assertSee('16:00-18:00');
    }

    public function test_a_full_window_closes_and_a_cancelled_order_frees_it(): void
    {
        $slot = now()->toDateString().'|10:00-12:00';
        $this->checkout('01719900062', $slot)->assertSessionHasNoErrors();
        $this->checkout('01719900063', $slot)->assertSessionHasErrors('slot');
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertDontSee($slot, false);

        OnlineOrder::query()->latest('id')->firstOrFail()->forceFill(['status' => OnlineOrderStatus::CANCELLED])->save();
        $this->checkout('01719900063', $slot)->assertSessionHasNoErrors();
    }

    public function test_a_window_too_soon_or_past_is_not_offered(): void
    {
        $this->travelTo(now()->setTime(9, 30));
        $soon = now()->toDateString().'|10:00-12:00';
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertDontSee($soon, false)
            ->assertSee(now()->addDay()->toDateString().'|10:00-12:00', false);
        $this->checkout('01719900064', $soon)->assertSessionHasErrors('slot');
    }

    public function test_the_shop_form_refuses_a_bad_window_or_none_when_on(): void
    {
        $this->actingAs($this->owner);
        $base = ['code' => 'WEBT4', 'name_en' => 'Web Page', 'default_locale' => 'en', 'currency' => 'BDT', 'slots_on' => '1'];

        $this->put(route('commerce.shop.update', $this->shop), $base + ['slot_windows' => '25:00-26:00'])->assertSessionHasErrors('slot_windows');
        $this->put(route('commerce.shop.update', $this->shop), $base + ['slot_windows' => '12:00-10:00'])->assertSessionHasErrors('slot_windows');
        $this->put(route('commerce.shop.update', $this->shop), $base + ['slot_windows' => ''])->assertSessionHasErrors('slot_windows');
        $this->put(route('commerce.shop.update', $this->shop), $base + ['slot_windows' => '18:00-20:00, 09:00-11:00'])->assertSessionHasNoErrors();
        $this->assertSame(['09:00-11:00', '18:00-20:00'], $this->shop->fresh()->slot_windows);
    }

    private function checkout(string $phone, ?string $slot): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('commerce.storefront.checkout', $this->shop->public_id), array_filter([
            'name' => 'Slot Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'qty' => [$this->tea->id => '1'], 'slot' => $slot,
        ], fn ($v) => $v !== null));
    }
}
