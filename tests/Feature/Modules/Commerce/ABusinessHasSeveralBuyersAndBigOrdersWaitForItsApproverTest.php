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
use App\Modules\Commerce\Models\TradeMember;
use App\Modules\Commerce\Models\TradeRequest;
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
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৫ — B2B প্রতিষ্ঠানের কয়েকজন ক্রেতা (Shopify Plus B2B-র মতো):
 *    লোকেরা নিজের ফোনে লগইন করে প্রতিষ্ঠানের নামে অর্ডার দেন; সীমার ভেতরে সরাসরি, সীমার বেশি হলে অনুমোদনকারীর হ্যাঁ-র অপেক্ষায়;
 *    হ্যাঁ হলে ঠিক সেই অর্ডার বসে (কে দিলেন লেখা থাকে), না হলে কিছুই না।
 * ⛔ নিজের চাওয়ায় নিজে হ্যাঁ নয়; একবারের বেশি নয়; অন্য প্রতিষ্ঠানের চাওয়া 404; বন্ধ লোকের লগইন শেষ;
 *    সাধারণ (B2C) গ্রাহকের লোক যোগ হয় না; প্রতিষ্ঠানের নিজের ফোন কারো লোকের ফোন হয় না।
 */
final class ABusinessHasSeveralBuyersAndBigOrdersWaitForItsApproverTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Customer $trader;

    private Customer $retail;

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

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $shelf = PriceList::query()->create(['code' => 'TWEBTM', 'name_en' => 'Web', 'is_active' => true]);
        $trade = PriceList::query()->create(['code' => 'TTRADETM', 'name_en' => 'Trade', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $shelf->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        PriceListItem::query()->create(['price_list_id' => $trade->id, 'product_id' => $this->tea->id, 'price' => '150', 'valid_from' => now()->subDay()->toDateString()]);

        $this->shop = Storefront::query()->create(['code' => 'WEBTM', 'name_en' => 'Web Team', 'branch_id' => $branch->id, 'price_list_id' => $shelf->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT',
            'trade_open' => true, 'trade_price_list_id' => $trade->id]);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $b2b = PartyType::query()->create(['code' => 'TWBTM', 'name_en' => 'Test Wholesale', 'name_bn' => 'পরীক্ষার পাইকারি', 'applies_to' => 'customer',
            'segment' => PartyKinds::B2B, 'is_active' => true]);
        $b2c = PartyType::query()->create(['code' => 'TRTTM', 'name_en' => 'Test Retail', 'name_bn' => 'পরীক্ষার সাধারণ', 'applies_to' => 'customer',
            'segment' => PartyKinds::B2C, 'is_active' => true]);

        [$this->trader, $this->retail] = $this->branchCustomers((int) $branch->id, 2);
        $this->trader->forceFill(['phone' => '01719300001', 'party_type_id' => $b2b->id, 'credit_limit' => '1000000000'])->save();
        $this->retail->forceFill(['phone' => '01719300002', 'party_type_id' => $b2c->id, 'credit_limit' => '1000000000'])->save();

        // ⓘ কর্মী প্রতিষ্ঠানের দুজন লোক যোগ করেন: ক্রেতা (এক অর্ডারে ১০০০ পর্যন্ত) আর অনুমোদনকারী
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('commerce.trade.index'))->assertOk();
        $person = ['customer_code' => $this->trader->code, 'role' => 'buyer', 'order_limit' => '1000', 'is_active' => '1'];
        $this->post(route('commerce.trade.save'), [...$person, 'name' => 'Rina', 'phone' => '01719300011'])->assertSessionHasNoErrors();
        $this->post(route('commerce.trade.save'), [...$person, 'name' => 'Karim', 'phone' => '01719300012', 'role' => 'approver'])->assertSessionHasNoErrors();
        auth()->logout();
    }

    public function test_staff_adds_people_only_to_a_business_customer_with_a_phone_of_their_own(): void
    {
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $form = ['role' => 'buyer', 'name' => 'Someone', 'is_active' => '1'];

        // ⛔ সাধারণ (B2C) গ্রাহক
        $this->post(route('commerce.trade.save'), [...$form, 'customer_code' => $this->retail->code, 'phone' => '01719300021'])->assertSessionHasErrors('customer_code');
        // ⛔ আগে থেকে কারো লোকের ফোন, বা কোনো গ্রাহকের নিজের ফোন
        $this->post(route('commerce.trade.save'), [...$form, 'customer_code' => $this->trader->code, 'phone' => '01719300011'])->assertSessionHasErrors('phone');
        $this->post(route('commerce.trade.save'), [...$form, 'customer_code' => $this->trader->code, 'phone' => '01719300002'])->assertSessionHasErrors('phone');

        $this->assertSame(2, TradeMember::query()->count());
        $karim = TradeMember::query()->where('name', 'Karim')->sole();
        $this->assertNull($karim->order_limit, 'অনুমোদনকারীর নিজের সীমা নেই');
        $this->get(route('commerce.trade.index'))->assertOk()->assertSee('Rina')->assertSee('Karim');
    }

    public function test_within_the_limit_the_order_goes_straight_and_says_who_placed_it(): void
    {
        $this->logInAs('01719300011');

        // ⓘ 150 × 6 = 900 ≤ 1000
        $this->checkout([$this->tea->id => 6])->assertSessionHasNoErrors()->assertRedirectContains('/pay/');

        $order = OnlineOrder::query()->sole();
        $this->assertSame((int) $this->trader->id, (int) $order->customer_id, 'অর্ডার প্রতিষ্ঠানের নামে');
        $this->assertSame((int) TradeMember::query()->where('name', 'Rina')->value('id'), (int) $order->trade_member_id);
        $this->assertSame(0, TradeRequest::query()->count());
    }

    public function test_over_the_limit_it_waits_and_only_the_approver_places_it_once(): void
    {
        $this->logInAs('01719300011');
        // ⓘ 150 × 10 = 1500 > 1000
        $this->checkout([$this->tea->id => 10])->assertRedirect(route('commerce.account.show', $this->shop->public_id));

        $this->assertSame(0, OnlineOrder::query()->count(), 'সীমার বেশি — অর্ডার বসেনি');
        $ask = TradeRequest::query()->sole();
        $this->assertSame(TradeRequest::WAITING, $ask->status);
        $this->assertSame(0, bccomp('1500', (string) $ask->total, 2));
        $karim = TradeMember::query()->where('name', 'Karim')->sole();
        $this->assertSame(1, SmsOutbox::query()->where('source', 'commerce_trade_ask')->where('phone', $karim->phone)->count(), 'অনুমোদনকারী খবর পান');

        // ⛔ ক্রেতা নিজে হ্যাঁ বলতে পারেন না
        $this->post(route('commerce.account.trade', [$this->shop->public_id, $ask->id, 'approve']))->assertForbidden();
        $this->assertSame(0, OnlineOrder::query()->count());

        $this->post(route('commerce.account.logout', $this->shop->public_id));
        $this->logInAs('01719300012');
        $this->get(route('commerce.account.show', $this->shop->public_id))->assertOk()->assertSee('Rina')->assertSee(__('commerce::trade.approve'));
        $this->post(route('commerce.account.trade', [$this->shop->public_id, $ask->id, 'approve']), ['note' => 'ok for March'])->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->with('salesOrder.lines')->sole();
        $this->assertSame((int) $this->trader->id, (int) $order->customer_id);
        $this->assertSame((int) $ask->member_id, (int) $order->trade_member_id, 'চাওয়া লোকের নামেই');
        $this->assertSame(0, bccomp('10', (string) $order->salesOrder->lines->sum('ordered_qty'), 4));
        $this->assertSame(0, bccomp('150', (string) $order->salesOrder->lines->first()->rate, 4), 'পাইকারি দাম — কোনো ছাড় নয়');
        $ask->refresh();
        $this->assertSame(TradeRequest::APPROVED, $ask->status);
        $this->assertSame((int) $karim->id, (int) $ask->decided_by);
        $this->assertSame((int) $order->id, (int) $ask->online_order_id);

        // ⛔ দ্বিতীয়বার হ্যাঁ — দ্বিতীয় অর্ডার নয়
        $this->post(route('commerce.account.trade', [$this->shop->public_id, $ask->id, 'approve']))->assertSessionHasErrors('trade');
        $this->assertSame(1, OnlineOrder::query()->count());
    }

    public function test_a_refused_ask_places_nothing_and_another_business_cannot_touch_it(): void
    {
        $this->logInAs('01719300011');
        $this->checkout([$this->tea->id => 20])->assertSessionHasNoErrors();
        $ask = TradeRequest::query()->sole();
        $this->post(route('commerce.account.logout', $this->shop->public_id));

        // ⛔ অন্য গ্রাহক (নিজের ফোনে) — এই চাওয়া তাঁর কাছে নেই
        $this->logInAs('01719300002');
        $this->post(route('commerce.account.trade', [$this->shop->public_id, $ask->id, 'approve']))->assertNotFound();
        $this->post(route('commerce.account.logout', $this->shop->public_id));

        // ⓘ প্রতিষ্ঠান নিজের ফোনে = প্রতিষ্ঠান নিজে, না বলতে পারে
        $this->logInAs('01719300001');
        $this->post(route('commerce.account.trade', [$this->shop->public_id, $ask->id, 'refuse']), ['note' => 'too much'])->assertSessionHasNoErrors();

        $this->assertSame(TradeRequest::REFUSED, $ask->fresh()?->status);
        $this->assertSame(0, OnlineOrder::query()->count());
        $this->assertSame(1, SmsOutbox::query()->where('source', 'commerce_trade_decided')->count(), 'চাওয়া লোক খবর পান');
    }

    public function test_a_stopped_person_is_logged_out_and_cannot_log_in_again(): void
    {
        $this->logInAs('01719300011');
        $rina = TradeMember::query()->where('name', 'Rina')->sole();

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->delete(route('commerce.trade.destroy', $rina))->assertSessionHasNoErrors();
        auth()->logout();
        $this->assertFalse($rina->fresh()?->is_active);

        // ⛔ বন্ধ লোক "প্রতিষ্ঠান নিজে" হয়ে যান না — লগইনই শেষ
        $this->get(route('commerce.account.show', $this->shop->public_id))->assertRedirect(route('commerce.account.login', $this->shop->public_id));

        $sent = SmsOutbox::query()->where('source', 'commerce_login')->count();
        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => '01719300011'])->assertSessionHasNoErrors();
        $this->assertSame($sent, SmsOutbox::query()->where('source', 'commerce_login')->count(), 'বন্ধ লোকের ফোনে কোড যায় না');
    }

    /** @param array<int, int> $qty */
    private function checkout(array $qty): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Buyer', 'phone' => '01719300099', 'fulfilment' => 'pickup', 'pay_mode' => OnlineOrder::ON_ACCOUNT, 'qty' => $qty,
        ]);
    }

    private function logInAs(string $phone): void
    {
        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => $phone])->assertSessionHasNoErrors();
        $body = (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m));
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => $phone, 'code' => $m[1]])
            ->assertRedirect(route('commerce.account.show', $this->shop->public_id));
    }
}
