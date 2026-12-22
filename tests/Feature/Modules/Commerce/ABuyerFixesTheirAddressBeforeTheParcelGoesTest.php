<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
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
 * ⭐ গ্যাপ ৪৬ — ক্রেতা পাঠানোর আগে ঠিকানা আর ফোন ঠিক করেন: সুইচ বন্ধে নয় (ডিফল্ট), এলাকা বদলায় না, বড়জোর তিনবার,
 *    দোকান থেকে নেওয়ায় নয়, তৈরি হয়ে গেলে নয়; অন্যের অর্ডারে 404; কর্মীর সময়রেখায় দেখা যায়।
 */
final class ABuyerFixesTheirAddressBeforeTheParcelGoesTest extends TestCase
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
        // ⓘ নতুন অনলাইন ক্রেতার শুরুর বাকি-সীমা (CO, 20 Dec 2026) — নিয়ম ক-তে ক্যাশ অন ডেলিভারি সীমায় মাপা হয়, আর নতুন ক্রেতা সীমা ০ নিয়ে
        //   জন্মান; এই পরীক্ষা বাকির নিয়মের নয়, তাই দোকানের নিজের সেটিংয়ে শুরুর সীমা (ch1, 20 Dec 2026)
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '1000000');
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBAF', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBAF', 'name_en' => 'Web Address', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
    }

    public function test_the_pay_link_fixes_the_address_only_while_allowed(): void
    {
        $order = $this->order('01719460001');
        $url = route('commerce.pay.address', $order->pay_token);
        $good = ['ship_address' => 'House 9, Road 2', 'ship_phone' => '01719460099'];

        // ⓘ বন্ধ (ডিফল্ট) — ফর্ম নেই, পাঠালেও ফেরে
        $this->get(route('commerce.pay.show', $order->pay_token))->assertOk()->assertDontSee('data-address-fix', false);
        $this->put($url, $good)->assertSessionHasErrors('ship_address');
        $this->assertSame('House 1', $order->fresh()->ship_address);

        $this->shop->forceFill(['buyer_address_edit' => true])->save();
        $this->get(route('commerce.pay.show', $order->pay_token))->assertOk()->assertSee('data-address-fix', false);

        // ⛔ রিভিউ (abos-64) — লিংক থেকে ফোন বদলায় না (পাঠালেও উপেক্ষা), ফর্মে ফোনের ঘর নেই
        $this->get(route('commerce.pay.show', $order->pay_token))->assertOk()->assertDontSee('name="ship_phone"', false);
        $this->put($url, ['ship_address' => 'x'])->assertSessionHasErrors('ship_address');
        $this->put($url, $good + ['ship_area' => 'Dhaka'])->assertSessionHasNoErrors();

        $fresh = $order->fresh();
        $this->assertSame('House 9, Road 2', $fresh->ship_address);
        $this->assertSame('01719460001', $fresh->ship_phone, 'phone not changed from the pay link');
        // ⓘ পুরোনো নম্বরে খবর; ঝুঁকি আবার গোনা (প্রথম অর্ডার নিজেকে বাদ দিয়ে গোনা — তাই first_order থাকে)
        $this->assertSame(1, SmsOutbox::query()->where('source', 'commerce_address_changed')->where('phone', '01719460001')->count());
        $this->assertContains('first_order', (array) $fresh->risk_reasons);
        $this->assertSame('Mymensingh', $fresh->ship_area, 'এলাকা বদলায় না');
        $this->assertSame(1, (int) $fresh->address_changes);

        // ⓘ একই লেখা আবার — বদল গোনা হয় না
        $this->put($url, $good)->assertSessionHasNoErrors();
        $this->assertSame(1, (int) $order->fresh()->address_changes);
        $this->assertSame(1, SmsOutbox::query()->where('source', 'commerce_address_changed')->count(), 'no text when nothing changed');

        // ⓘ লিংকের গতির সীমা ৫/মিনিট (commerce.pay.address) — এটা সপ্তম বদল, এক মিনিটে হলে 429 পেত, সেশনে ভুল থাকে না (rt22b);
        //    ক্রেতা পরে আবার আসেন: এক মিনিট পরে। "তিনবারের বেশি নয়" নিয়ম গতির সীমা থেকে আলাদা, সেটাই এখানে দেখা
        $this->travel(61)->seconds();
        $this->put($url, ['ship_address' => 'House 10', 'ship_phone' => '01719460099'])->assertSessionHasNoErrors();
        $this->put($url, ['ship_address' => 'House 11', 'ship_phone' => '01719460099'])->assertSessionHasNoErrors();
        $this->put($url, ['ship_address' => 'House 12', 'ship_phone' => '01719460099'])->assertSessionHasErrors('ship_address');
        $this->assertSame('House 11', $order->fresh()->ship_address, 'তিনবারের পরে নয়');

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('commerce.order.show', $order))->assertOk()
            ->assertSee(__('commerce::timeline.address_changed', ['n' => '3']));
    }

    public function test_not_once_ready_and_not_for_pickup(): void
    {
        $this->shop->forceFill(['buyer_address_edit' => true])->save();
        $order = $this->order('01719460002');

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(OnlineOrders::class)->markReady($order);
        auth()->logout();

        $this->put(route('commerce.pay.address', $order->pay_token), ['ship_address' => 'House 5', 'ship_phone' => '01719460002'])
            ->assertSessionHasErrors('ship_address');
        $this->assertSame('House 1', $order->fresh()->ship_address);

        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), ['name' => 'Pickup Buyer', 'phone' => '01719460003',
            'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$this->tea->id => '1']])->assertSessionHasNoErrors();
        $pickup = OnlineOrder::query()->latest('id')->firstOrFail();
        $this->get(route('commerce.pay.show', $pickup->pay_token))->assertOk()->assertDontSee('data-address-fix', false);
        $this->put(route('commerce.pay.address', $pickup->pay_token), ['ship_address' => 'House 5', 'ship_phone' => '01719460003'])
            ->assertSessionHasErrors('ship_address');
    }

    public function test_the_account_fixes_only_the_buyers_own_order(): void
    {
        $this->shop->forceFill(['buyer_address_edit' => true])->save();
        $mine = $this->order('01719460004');
        $theirs = $this->order('01719460005');

        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => '01719460004'])->assertSessionHasNoErrors();
        $body = (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m));
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => '01719460004', 'code' => $m[1]]);

        $this->get(route('commerce.account.show', $this->shop->public_id))->assertOk()->assertSee('data-address-fix', false);

        // ⓘ লগইন করা ক্রেতা ফোনও বদলাতে পারেন; পুরোনো নম্বরে খবর যায়
        $this->assertSame(1, substr_count((string) $this->get(route('commerce.account.show', $this->shop->public_id))->getContent(), 'name="ship_phone"'));
        $send = ['ship_address' => 'Flat 3B', 'ship_phone' => '01719460044'];
        $this->put(route('commerce.account.order.address', [$this->shop->public_id, $theirs->public_id]), $send)->assertNotFound();
        $this->put(route('commerce.account.order.address', [$this->shop->public_id, $mine->public_id]), $send)->assertSessionHasNoErrors();
        $this->assertSame('Flat 3B', $mine->fresh()->ship_address);
        $this->assertSame('01719460044', $mine->fresh()->ship_phone);
        $this->assertSame(1, SmsOutbox::query()->where('source', 'commerce_address_changed')->where('phone', '01719460004')->count());
        $this->assertSame('House 1', $theirs->fresh()->ship_address);
    }

    private function order(string $phone): OnlineOrder
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), ['name' => 'Address Buyer', 'phone' => $phone,
            'fulfilment' => 'delivery', 'ship_address' => 'House 1', 'ship_area' => 'Mymensingh', 'pay_mode' => 'cod', 'qty' => [$this->tea->id => '1']])
            ->assertSessionHasNoErrors();

        return OnlineOrder::query()->latest('id')->firstOrFail();
    }
}
