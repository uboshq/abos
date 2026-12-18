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
 * ⭐ গ্যাপ ২৯ — অর্ডার কারণসহ আটকে রাখা: আটকানো থাকলে তৈরি বা হাতে দেওয়া হয় না (একা বা একসাথে), ছাড়লে আবার চলে।
 * ⛔ কারণ ছাড়া নয়; চাবি ছাড়া নয়; ক্রেতার পাতায় কারণ কখনো নয়; বাতিল তবু চলে।
 */
final class AHeldOrderWaitsUntilItIsReleasedTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_held_order_does_not_move_until_released(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBHD', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBHD', 'name_en' => 'Web Hold', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        foreach (['01719900021', '01719900022'] as $phone) {
            $this->post(route('commerce.storefront.checkout', $shop->public_id),
                ['name' => 'Hold Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        }
        [$order, $other] = OnlineOrder::query()->orderBy('id')->get()->all();

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);

        // ⛔ কারণ ছাড়া নয়
        $this->post(route('commerce.order.hold', $order), ['hold_reason' => '  '])->assertSessionHasErrors('hold_reason');
        $this->post(route('commerce.order.hold', $order), ['hold_reason' => 'Address does not match the phone'])->assertSessionHasNoErrors();
        $this->assertNotNull($order->fresh()->held_at);
        $this->assertSame($owner->id, (int) $order->fresh()->held_by);
        $this->post(route('commerce.order.hold', $order), ['hold_reason' => 'again'])->assertSessionHasErrors('hold_reason');

        // ⛔ আটকানো থাকলে তৈরি নয় — একা বা একসাথে
        $this->post(route('commerce.order.ready', $order))->assertSessionHasErrors('status');
        $this->post(route('commerce.order.bulk'), ['action' => 'ready', 'ids' => [$order->public_id, $other->public_id]])
            ->assertSessionHas('bulk_failed', fn ($failed) => count($failed) === 1);
        $this->assertSame(OnlineOrderStatus::PLACED, $order->fresh()->status);
        $this->assertSame(OnlineOrderStatus::READY, $other->fresh()->status);

        $this->get(route('commerce.order.show', $order))->assertOk()->assertSee('Address does not match the phone')
            ->assertDontSee(route('commerce.order.ready', $order));
        $this->get(route('commerce.order.index'))->assertOk()->assertSee(__('commerce::order_hold.badge'));

        // ⛔ ক্রেতার পাতায় কারণ নয়
        $this->get(route('commerce.pay.show', $order->fresh()->pay_token))->assertOk()->assertDontSee('Address does not match the phone');

        // ⛔ চাবি ছাড়া ছাড়ানো নয়
        $this->actingAs(User::factory()->create())->post(route('commerce.order.release', $order))->assertForbidden();
        $this->assertNotNull($order->fresh()->held_at);

        $this->actingAs($owner);
        $this->post(route('commerce.order.release', $order))->assertSessionHasNoErrors();
        $this->assertNull($order->fresh()->held_at);
        $this->assertNull($order->fresh()->hold_reason);
        $this->post(route('commerce.order.ready', $order))->assertSessionHasNoErrors();
        $this->assertSame(OnlineOrderStatus::READY, $order->fresh()->status);

        // ⓘ তৈরি অর্ডার আটকালে হাতে দেওয়া হয় না, কিন্তু বাতিল চলে
        $this->post(route('commerce.order.hold', $other), ['hold_reason' => 'Damaged box'])->assertSessionHasNoErrors();
        $this->post(route('commerce.order.hand_over', $other))->assertSessionHasErrors('status');
        $this->post(route('commerce.order.cancel', $other), ['reason' => 'Buyer gave up'])->assertSessionHasNoErrors();
        $this->assertSame(OnlineOrderStatus::CANCELLED, $other->fresh()->status);
    }
}
