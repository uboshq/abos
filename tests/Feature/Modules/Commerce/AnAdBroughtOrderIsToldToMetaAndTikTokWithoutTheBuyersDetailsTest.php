<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\SocialChannel;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\SocialEvents;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ⭐ D6গ (27 Dec 2026) — Facebook/Instagram/TikTok:
 *    লিংকের utm/fbclid অর্ডারে "কোথা থেকে"; চালু সংযোগে অর্ডারের খবর যায় — ফোন কেবল hash, নাম/ঠিকানা নয়, চাবি ঠিকানায় নয়;
 *    বন্ধ সংযোগে কিছুই নয়; চাবি পাতায় বা JSON-এ ফেরত নয়; চাবি ছাড়া কর্মী সংযোগ বদলাতে পারেন না।
 */
final class AnAdBroughtOrderIsToldToMetaAndTikTokWithoutTheBuyersDetailsTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        config(['queue.default' => 'sync']);
        Http::fake([
            'graph.facebook.com/*' => Http::response(['events_received' => 1], 200),
            'business-api.tiktok.com/*' => Http::response(['code' => 0, 'message' => 'OK'], 200),
            'www.google-analytics.com/*' => Http::response('', 204),
        ]);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBS', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        // ⓘ দোকান জিজ্ঞেস না করার পথ বেছেছে (ডিফল্ট জিজ্ঞেস করা — TheBuyerSaysYesOrNoToOffersAndAdMeasurementTest)
        $this->shop = Storefront::query()->create(['code' => 'WEBS', 'name_en' => 'Web Social', 'ads_consent' => false, 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
    }

    public function test_an_order_from_an_ad_is_told_with_a_hashed_phone_only(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner)->post(route('commerce.shop.social', [$this->shop, 'meta']), [
            'pixel_id' => '1234567890', 'access_token' => 'SECRET-META-KEY', 'is_active' => '1',
        ])->assertSessionHasNoErrors();
        $this->post(route('commerce.shop.social', [$this->shop, 'tiktok']), [
            'pixel_id' => 'CTTK123', 'access_token' => 'SECRET-TT-KEY', 'is_active' => '1',
        ])->assertSessionHasNoErrors();
        $this->get(route('commerce.shop.edit', $this->shop))->assertOk()->assertDontSee('SECRET-META-KEY')->assertDontSee('SECRET-TT-KEY');
        $this->assertStringNotContainsString('SECRET', json_encode(SocialChannel::query()->get()->toArray()));
        auth()->logout();

        $this->get(route('commerce.storefront.show', [$this->shop->public_id, 'utm_source' => 'ig', 'fbclid' => 'ABC123']))->assertOk();
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Ad Buyer', 'phone' => '01719700001', 'fulfilment' => 'pickup', 'ship_address' => 'House 9, Road 4', 'qty' => [$this->tea->id => 1],
        ])->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->sole();
        $this->assertSame('instagram', $order->source);
        $this->assertStringStartsWith('fb.1.', (string) ($order->click_ids['fbc'] ?? ''));

        $hash = hash('sha256', '8801719700001');
        Http::assertSent(function (SentRequest $r) use ($hash, $order) {
            if (! str_contains($r->url(), 'graph.facebook.com')) {
                return false;
            }
            $body = $r->body();

            return ! str_contains($r->url(), 'SECRET') && str_contains($body, $hash) && str_contains($body, (string) $order->public_id)
                && ! str_contains($body, '01719700001') && ! str_contains($body, 'Ad Buyer') && ! str_contains($body, 'House 9');
        });
        Http::assertSent(fn (SentRequest $r) => str_contains($r->url(), 'business-api.tiktok.com') && $r->hasHeader('Access-Token', 'SECRET-TT-KEY')
            && str_contains($r->body(), 'PlaceAnOrder') && ! str_contains($r->body(), '01719700001'));
        $this->assertNotNull(SocialChannel::query()->where('kind', 'meta')->value('last_sent_at'));
    }

    /** Gap 85: GA4 gets the purchase server to server (no script on the page, CSP unchanged), only with the buyer's yes, never their details */
    public function test_ga4_gets_the_purchase_from_the_server_only_after_the_buyers_yes(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner)->post(route('commerce.shop.social', [$this->shop, 'ga4']), ['pixel_id' => 'UA-12345', 'access_token' => 'SECRET-GA4', 'is_active' => '1'])
            ->assertSessionHasErrors('pixel_id');
        $this->post(route('commerce.shop.social', [$this->shop, 'ga4']), ['pixel_id' => 'G-ABC1234', 'access_token' => 'SECRET-GA4', 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $this->get(route('commerce.shop.edit', $this->shop))->assertOk()->assertSee('Google Analytics 4')->assertDontSee('SECRET-GA4');
        auth()->logout();

        $ga = fn () => collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), 'google-analytics.com'))->count();

        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'GA Buyer', 'phone' => '01719700002', 'fulfilment' => 'pickup', 'ship_address' => 'House 7, Road 2', 'qty' => [$this->tea->id => 1],
        ])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->latest('id')->firstOrFail();

        Http::assertSent(function (SentRequest $r) use ($order) {
            if (! str_contains($r->url(), 'www.google-analytics.com/mp/collect') || ! str_contains($r->url(), 'measurement_id=G-ABC1234')) {
                return false;
            }
            $body = $r->body();

            return str_contains($body, '"purchase"') && str_contains($body, (string) $order->public_id) && str_contains($body, '"currency":"BDT"')
                && ! str_contains($body, '01719700002') && ! str_contains($body, 'GA Buyer') && ! str_contains($body, 'House 7') && ! str_contains($body, 'SECRET');
        });
        $this->assertSame(1, $ga());
        $this->assertNotNull(SocialChannel::query()->where('kind', 'ga4')->value('last_sent_at'));

        // the shop asks for consent and this buyer has not said yes — nothing goes to Google
        $this->shop->forceFill(['ads_consent' => true])->save();
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'No Yes', 'phone' => '01719700003', 'fulfilment' => 'pickup', 'ship_address' => 'House 8, Road 2', 'qty' => [$this->tea->id => 1],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, $ga());
    }

    public function test_a_switched_off_connection_sends_nothing_and_staff_without_the_key_cannot_change_it(): void
    {
        SocialChannel::query()->create(['company_id' => CompanyContext::id(), 'storefront_id' => $this->shop->id, 'kind' => 'meta',
            'pixel_id' => '1', 'access_token' => 'K', 'is_active' => false]);

        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Plain Buyer', 'phone' => '01719700002', 'fulfilment' => 'pickup', 'qty' => [$this->tea->id => 1],
        ])->assertSessionHasNoErrors();
        Http::assertNothingSent();
        $this->assertNull(OnlineOrder::query()->sole()->source, 'সরাসরি এলে উৎস নেই');

        $stranger = User::factory()->create();
        $stranger->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $this->actingAs($stranger)->post(route('commerce.shop.social', [$this->shop, 'meta']), ['pixel_id' => '9', 'is_active' => '1'])->assertForbidden();
        $this->assertFalse((bool) SocialChannel::query()->sole()->is_active);
        $this->assertSame(false, app(SocialEvents::class)->send(SocialChannel::query()->sole(), OnlineOrder::query()->sole()));
    }
}
