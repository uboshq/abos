<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Commerce\Models\Cart;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\CartReminders;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ D5জ (25 Dec 2026) — ফেলে যাওয়া কার্ট:
 *    ক্রেতার নিজের টিক ছাড়া কিছুই যায় না; টিক থাকলে দিনে একবার, সব মিলিয়ে দুবার, কোম্পানির SMS সারিতে;
 *    সেই ফোনে অর্ডার হলে থামে; লিংকের পাতায় আগের বাছাই বসানো আর "আর মনে করাবেন না" (POST) থামায়।
 */
final class ALeftCartIsRemindedOnlyWithConsentAndStopsOnOrderTest extends TestCase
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
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBC', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBC', 'name_en' => 'Web Cart', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->forceFill(['cart_reminders' => true])->save();
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
    }

    public function test_with_consent_a_left_cart_is_reminded_once_a_day_and_twice_at_most(): void
    {
        $cart = app(CartReminders::class)->capture($this->shop, '01719400001', 'Left Cart', [['product_id' => $this->tea->id, 'qty' => '2']], true, null);
        $this->assertNotNull($cart);

        $this->artisan('commerce:cart-reminders')->assertSuccessful();
        $this->assertSame(0, $this->sent(), 'এক ঘণ্টা হয়নি — এখনই নয়');

        $this->travel(2)->hours();
        $this->artisan('commerce:cart-reminders')->assertSuccessful();
        $this->artisan('commerce:cart-reminders')->assertSuccessful();
        $this->assertSame(1, $this->sent(), 'দিনে একবার');
        $this->assertStringContainsString($cart->token, (string) SmsOutbox::query()->where('source', 'commerce_cart')->value('body'), 'লিংকে কার্ট');
        $this->assertSame('01719400001', (string) SmsOutbox::query()->where('source', 'commerce_cart')->value('phone'), '⛔ যেমন লেখা সেই ফোনে — মেলানোর ৯ অঙ্কে নয়');

        $this->travel(1)->days();
        $this->artisan('commerce:cart-reminders')->assertSuccessful();
        $this->travel(1)->days();
        $this->artisan('commerce:cart-reminders')->assertSuccessful();
        $this->assertSame(Cart::MAX_REMINDERS, $this->sent(), 'সব মিলিয়ে দুবার');

        $this->travel(Cart::KEEP_DAYS)->days();
        $this->artisan('commerce:cart-reminders')->assertSuccessful();
        $this->assertSame(Cart::EXPIRED, $cart->fresh()->status);
    }

    /** Gap 76: the shop switch is off by default — a ticked cart gets nothing, and the tick is not shown */
    public function test_a_shop_with_reminders_off_sends_nothing_even_with_the_tick(): void
    {
        $this->shop->forceFill(['cart_reminders' => false])->save();
        $this->assertFalse((bool) Storefront::query()->create(['code' => 'WEBCOFF', 'name_en' => 'Fresh', 'branch_id' => $this->shop->branch_id,
            'price_list_id' => $this->shop->price_list_id, 'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT'])->fresh()->cart_reminders, 'default off');

        app(CartReminders::class)->capture($this->shop, '01719400009', 'Ticked', [['product_id' => $this->tea->id, 'qty' => '1']], true, null);
        $this->travel(2)->hours();
        $this->artisan('commerce:cart-reminders')->assertSuccessful();
        $this->assertSame(0, $this->sent());
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertDontSee('name="remind"', false);

        $this->shop->forceFill(['cart_reminders' => true])->save();
        $this->artisan('commerce:cart-reminders')->assertSuccessful();
        $this->assertSame(1, $this->sent());
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('name="remind"', false);
    }

    public function test_no_tick_sends_nothing_and_an_order_stops_the_reminders(): void
    {
        // ⓘ টিক ছাড়া চেকআউট — অর্ডার বসে, কার্ট শেষ
        $this->checkout('01719400002', [])->assertSessionHasNoErrors();
        $this->assertSame(Cart::CONVERTED, Cart::query()->sole()->status);

        // ⓘ টিক না দেওয়া ফেলে যাওয়া কার্ট — কিছুই নয়
        app(CartReminders::class)->capture($this->shop, '01719400003', 'No Tick', [['product_id' => $this->tea->id, 'qty' => '1']], false, null);

        // ⓘ টিক দেওয়া, পরে অন্য পথে (একই ফোনে) অর্ডার — পাঠানোর আগে ধরা পড়ে
        $later = app(CartReminders::class)->capture($this->shop, '01719400004', 'Later', [['product_id' => $this->tea->id, 'qty' => '1']], true, null);
        $this->travel(2)->hours();
        $this->checkout('01719400004', ['remind' => '1'])->assertSessionHasNoErrors();

        $this->artisan('commerce:cart-reminders')->assertSuccessful();
        $this->assertSame(0, $this->sent());
        $this->assertSame(Cart::CONVERTED, $later->fresh()->status);
    }

    public function test_the_link_fills_the_cart_and_stop_ends_it(): void
    {
        $cart = app(CartReminders::class)->capture($this->shop, '01719400005', 'Link', [['product_id' => $this->tea->id, 'qty' => '3']], true, null);

        $this->get(route('commerce.storefront.show', [$this->shop->public_id, 'cart' => $cart->token]))
            ->assertOk()->assertSee('value="3"', false)->assertSee(__('commerce::cart.stop'));

        $this->post(route('commerce.cart.stop', [$this->shop->public_id, $cart->token]))->assertRedirect();
        $this->assertSame(Cart::STOPPED, $cart->fresh()->status);

        $this->travel(2)->hours();
        $this->artisan('commerce:cart-reminders')->assertSuccessful();
        $this->assertSame(0, $this->sent());
    }

    /** ⛔ অতিথির পাতার অডিট (২৪ ডিসেম্বর ২০২৬): দোকানের পাতায় `?cart[]=x` আগে `(string)` অ্যারে থেকে ৫০০ — এখন কার্ট নেই, সাধারণ পাতা */
    public function test_a_list_where_the_cart_link_belongs_opens_the_plain_shop_not_a_500(): void
    {
        $cart = app(CartReminders::class)->capture($this->shop, '01719400006', 'Link', [['product_id' => $this->tea->id, 'qty' => '3']], true, null);

        $this->get(route('commerce.storefront.show', $this->shop->public_id).'?cart[]='.$cart->token)
            ->assertOk()->assertDontSee(__('commerce::cart.stop'));
    }

    private function sent(): int
    {
        return SmsOutbox::query()->where('source', 'commerce_cart')->count();
    }

    /** @param  array<string, string>  $extra */
    private function checkout(string $phone, array $extra): TestResponse
    {
        return $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Cart Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'qty' => [$this->tea->id => 1], ...$extra,
        ]);
    }
}
