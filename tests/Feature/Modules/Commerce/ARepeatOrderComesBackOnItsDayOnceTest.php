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
use App\Modules\Commerce\Models\Subscription;
use App\Modules\Commerce\Services\Subscriptions;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ D5ঙ (24 Dec 2026) — সাবস্ক্রিপশন:
 *    লগইন করা ক্রেতা চেকআউটে "নিয়মিত" বাছেন → প্রথম অর্ডার এখনই, পরেরটা দিন এলে একবারই (দুবার চালালেও), সেদিনের দামে, SMS-এ লিংক;
 *    টানা তিনবার না বসলে থামে; থামানো/বাদ/বন্ধ কেবল নিজের; অতিথি নিয়মিত বাছতে পারেন না।
 */
final class ARepeatOrderComesBackOnItsDayOnceTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private PriceListItem $price;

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
        $list = PriceList::query()->create(['code' => 'TWEBS', 'name_en' => 'Web', 'is_active' => true]);
        $this->price = PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBS', 'name_en' => 'Web Sub', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        [$a, $b] = $this->branchCustomers((int) $branch->id, 2);
        // ⓘ সীমা ক্রেতা বানানোর পরে — নতুন ক্রেতা সীমা নিয়ে জন্মান না (শূন্য মানে শূন্য), আগে বসালে তাঁর সীমা ০ থাকত (ch1, 20 Dec 2026)
        Customer::query()->update(['credit_limit' => '1000000000']);
        $a->forceFill(['phone' => '01719200001'])->save();
        $b->forceFill(['phone' => '01719200002'])->save();
    }

    public function test_the_first_order_now_and_the_next_on_its_day_once_at_that_days_price(): void
    {
        $this->logInAs('01719200001');
        $this->checkout(['repeat_every' => 7, 'qty' => [$this->tea->id => 2]])->assertSessionHasNoErrors();

        $sub = Subscription::query()->with('lines')->sole();
        $this->assertSame(1, OnlineOrder::query()->count(), 'প্রথম অর্ডার এখনই');
        $this->assertTrue($sub->next_on->isSameDay(today()->addDays(7)));
        $this->assertSame(0, bccomp('2', (string) $sub->lines->sole()->qty, 4));

        // ⓘ দিন আসার আগে কিছু নয়
        app(Subscriptions::class)->runDue();
        $this->assertSame(1, OnlineOrder::query()->count());

        $this->price->forceFill(['price' => '180'])->save();
        $this->travel(7)->days();
        app(Subscriptions::class)->runDue();
        app(Subscriptions::class)->runDue();
        $this->artisan('commerce:subscriptions')->assertSuccessful();

        $this->assertSame(2, OnlineOrder::query()->count(), 'দিনে একবারই — দুবার/তিনবার চালালেও');
        $second = OnlineOrder::query()->with('salesOrder.lines')->latest('id')->firstOrFail();
        $this->assertSame(0, bccomp('180', (string) $second->salesOrder->lines->first()->rate, 4), 'সেদিনের দাম');
        $this->assertTrue($sub->fresh()->next_on->isSameDay(today()->addDays(7)));
        $this->assertSame(1, SmsOutbox::query()->where('source', 'commerce_subscription')->count());
        $this->assertStringContainsString((string) $second->pay_token, (string) SmsOutbox::query()->where('source', 'commerce_subscription')->value('body'));
    }

    public function test_three_misses_in_a_row_pause_it_and_tell_the_buyer(): void
    {
        $this->logInAs('01719200001');
        $this->checkout(['repeat_every' => 7, 'qty' => [$this->tea->id => 1]])->assertSessionHasNoErrors();
        $sub = Subscription::query()->sole();

        // ⓘ পণ্য আর বিক্রিতে নেই — বসবে না
        StorefrontProduct::query()->update(['published' => false]);
        $this->travel(7)->days();

        foreach ([1, 2, 3] as $n) {
            app(Subscriptions::class)->runDue();
            $this->assertSame($n, $sub->fresh()->fails);
            $this->travel(1)->days();
        }

        $this->assertSame(Subscription::PAUSED, $sub->fresh()->status);
        $this->assertSame(1, OnlineOrder::query()->count());
        $this->assertSame(1, SmsOutbox::query()->where('source', 'commerce_subscription')->count(), 'থামার SMS একবার');
    }

    public function test_the_buyer_controls_only_their_own_and_a_guest_cannot_repeat(): void
    {
        $this->checkout(['repeat_every' => 7, 'qty' => [$this->tea->id => 1]])->assertSessionHasErrors('repeat_every');
        $this->assertSame(0, Subscription::query()->count());

        $this->logInAs('01719200001');
        $this->checkout(['repeat_every' => 14, 'qty' => [$this->tea->id => 1]])->assertSessionHasNoErrors();
        $sub = Subscription::query()->sole();
        $next = $sub->next_on->copy();

        $this->post(route('commerce.account.subscription', [$this->shop->public_id, $sub->id, 'skip']))->assertSessionHasNoErrors();
        $this->assertTrue($sub->fresh()->next_on->isSameDay($next->addDays(14)));
        $this->post(route('commerce.account.subscription', [$this->shop->public_id, $sub->id, 'pause']))->assertSessionHasNoErrors();
        $this->assertSame(Subscription::PAUSED, $sub->fresh()->status);

        // ⛔ অন্য ক্রেতা ছুঁতে পারেন না
        $this->post(route('commerce.account.logout', $this->shop->public_id));
        $this->logInAs('01719200002');
        $this->post(route('commerce.account.subscription', [$this->shop->public_id, $sub->id, 'cancel']))->assertNotFound();
        $this->assertSame(Subscription::PAUSED, $sub->fresh()->status);
    }

    /** @param array<string, mixed> $extra */
    private function checkout(array $extra): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Buyer', 'phone' => '01719200009', 'fulfilment' => 'pickup', ...$extra,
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
