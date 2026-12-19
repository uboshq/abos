<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Contracts\CustomerConsent;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\PickupCodes;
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
 * ⭐ গ্যাপ ৩২ — দোকান থেকে নেওয়ায় ক্রেতার কোড: তৈরি হলে কোড, ক্রেতার পাতায় দেখায়, সম্মতিতে SMS;
 *    কোড ছাড়া বা ভুল কোডে হাতে দেওয়া নয়; বারবার ভুলে কোড বদলায়; একসাথে হাতে দেওয়ায় নয়; কর্মীর পাতায় কোড দেখায় না।
 */
final class APickupNeedsTheBuyersCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_pickup_is_handed_over_only_with_the_buyers_code(): void
    {
        $order = $this->pickupOrder();
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);

        $this->post(route('commerce.order.ready', $order))->assertSessionHasNoErrors();
        $code = (string) $order->fresh()->pickup_code;
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertSame(1, SmsOutbox::query()->where('source', 'commerce_pickup_code')->count(), 'সম্মতিতে ক্রেতার ফোনে');

        // ⛔ কর্মীর পাতায় কোড নয়; ক্রেতার পাতায় আছে
        $this->get(route('commerce.order.show', $order))->assertOk()->assertDontSee($code);
        $this->assertArrayNotHasKey('pickup_code', $order->fresh()->toArray());

        // ⛔ একসাথে হাতে দেওয়ায় নয়
        $this->post(route('commerce.order.bulk'), ['action' => 'hand_over', 'ids' => [$order->public_id]])
            ->assertSessionHas('bulk_failed', fn ($failed) => count($failed) === 1);

        // ⛔ কোড ছাড়া বা ভুল কোডে নয়
        $this->post(route('commerce.order.hand_over', $order))->assertSessionHasErrors('pickup_code');
        $wrong = $code === '000000' ? '111111' : '000000';
        foreach (range(1, PickupCodes::MAX_MISSES - 2) as $n) {
            $this->post(route('commerce.order.hand_over', $order), ['pickup_code' => $wrong])->assertSessionHasErrors('pickup_code');
        }
        $this->assertSame($code, (string) $order->fresh()->pickup_code, 'সীমার আগে কোড একই');

        // ⓘ শেষ ভুলে কোড বদলায়, নতুন SMS
        $this->post(route('commerce.order.hand_over', $order), ['pickup_code' => $wrong])->assertSessionHasErrors('pickup_code');
        $renewed = (string) $order->fresh()->pickup_code;
        $this->assertSame(OnlineOrderStatus::READY, $order->fresh()->status);
        $this->assertSame(2, SmsOutbox::query()->where('source', 'commerce_pickup_code')->count());

        auth()->logout();
        $this->get(route('commerce.pay.show', $order->fresh()->pay_token))->assertOk()->assertSee($renewed);

        $this->actingAs($owner);
        if ($renewed !== $code) {
            $this->post(route('commerce.order.hand_over', $order), ['pickup_code' => $code])->assertSessionHasErrors('pickup_code');
        }
        $this->post(route('commerce.order.hand_over', $order), ['pickup_code' => $renewed])->assertSessionHasNoErrors();
        $this->assertSame(OnlineOrderStatus::HANDED_OVER, $order->fresh()->status);
    }

    public function test_new_codes_stop_after_three_renewals_a_day(): void
    {
        $order = $this->pickupOrder();
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->post(route('commerce.order.ready', $order))->assertSessionHasNoErrors();
        $orders = app(\App\Modules\Commerce\Services\OnlineOrders::class);
        $sent = fn () => SmsOutbox::query()->where('source', 'commerce_pickup_code')->count();
        $this->assertSame(1, $sent());

        // ⓘ সেবা থেকে সরাসরি (পথের মিনিটে ২০-র সীমা এড়াতে) — প্রতি পাঁচ ভুলে এক নতুন কোড, দিনে তিনবার
        $wrongFor = fn () => (string) $order->fresh()->pickup_code === '000000' ? '111111' : '000000';
        foreach (range(1, PickupCodes::MAX_MISSES * PickupCodes::MAX_RENEWALS_PER_DAY) as $n) {
            try {
                $orders->handOver($order->fresh(), $wrongFor());
                $this->fail('ভুল কোডে হাতে দেওয়া হলো');
            } catch (\Illuminate\Validation\ValidationException) {
            }
        }
        $this->assertSame(1 + PickupCodes::MAX_RENEWALS_PER_DAY, $sent());

        // ⛔ আজ আর নতুন কোড নয়, SMS নয় — ঠিক কোডেও আজ নয়
        $last = (string) $order->fresh()->pickup_code;
        foreach (range(1, PickupCodes::MAX_MISSES + 1) as $n) {
            try {
                $orders->handOver($order->fresh(), $wrongFor());
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertArrayHasKey('pickup_code', $e->errors());
            }
        }
        $this->assertSame($last, (string) $order->fresh()->pickup_code);
        $this->assertSame(1 + PickupCodes::MAX_RENEWALS_PER_DAY, $sent());
        try {
            $orders->handOver($order->fresh(), $last);
            $this->fail('আজ বন্ধ থাকার কথা');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertSame(__('commerce::pickup_code.refuse.locked'), $e->errors()['pickup_code'][0]);
        }

        // ⓘ পরের দিন — ঠিক কোডে হাতে দেওয়া যায়
        $this->travel(1)->days();
        $orders->handOver($order->fresh(), $last);
        $this->assertSame(OnlineOrderStatus::HANDED_OVER, $order->fresh()->status);
    }

    private function pickupOrder(): OnlineOrder
    {
        $this->app->instance(CustomerConsent::class, new class implements CustomerConsent
        {
            public function allows(int $customerId, string $channel): ?bool
            {
                return true;
            }
        });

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
        $list = PriceList::query()->create(['code' => 'TWEBPK', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBPK', 'name_en' => 'Web Pickup Code', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'pickup_code_required' => true, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        $this->post(route('commerce.storefront.checkout', $shop->public_id),
            ['name' => 'Code Buyer', 'phone' => '01719900061', 'fulfilment' => 'pickup', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->sole();

        return $order;
    }
}
