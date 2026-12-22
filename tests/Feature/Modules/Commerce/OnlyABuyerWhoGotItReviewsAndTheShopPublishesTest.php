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
use App\Modules\Commerce\Models\Review;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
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
 * ⭐ D6ক (26 Dec 2026) — রিভিউ:
 *    কেবল লগইন করা আর হাতে পাওয়া ক্রেতা, পণ্যপ্রতি একটা; বসে অপেক্ষায়, দোকানে দেখা যায় কেবল কর্মী প্রকাশ করলে;
 *    চাবি ছাড়া কর্মী প্রকাশ করতে পারেন না; দোকানের পাতায় পুরো নাম বা ফোন নয়।
 */
final class OnlyABuyerWhoGotItReviewsAndTheShopPublishesTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Customer $buyer;

    private User $owner;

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
        $list = PriceList::query()->create(['code' => 'TWEBV', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBV', 'name_en' => 'Web Review', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $this->buyer = $this->branchCustomers((int) $branch->id, 1)[0];
        $this->buyer->forceFill(['phone' => '01719600001', 'name_en' => 'Rahima Sultana Khan'])->save();
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_only_what_was_received_can_be_reviewed_once_and_it_waits_for_the_shop(): void
    {
        $order = $this->order();
        $this->logIn();

        // ⛔ হাতে পাওয়ার আগে নয়
        $this->post(route('commerce.account.review', [$this->shop->public_id, $this->tea->id]), ['rating' => 5])->assertSessionHasErrors('rating');
        $this->assertSame(0, Review::query()->count());

        $this->actingAs($this->owner);
        $orders = app(OnlineOrders::class);
        $orders->handOver($orders->markReady($order->fresh()));
        auth()->logout();

        $this->post(route('commerce.account.review', [$this->shop->public_id, $this->tea->id]), ['rating' => 4, 'body' => 'Good tea'])->assertSessionHasNoErrors();
        $this->post(route('commerce.account.review', [$this->shop->public_id, $this->tea->id]), ['rating' => 5, 'body' => 'Even better'])->assertSessionHasNoErrors();
        $review = Review::query()->sole();
        $this->assertSame(5, $review->rating, 'একটাই, বদলানো');
        $this->assertSame(Review::PENDING, $review->status);

        // ⓘ অপেক্ষায় — দোকানে দেখা যায় না
        $this->get(route('commerce.storefront.reviews', [$this->shop->public_id, $this->tea->id]))->assertOk()->assertDontSee('Even better');
    }

    public function test_the_shop_publishes_and_the_page_shows_no_full_name_or_phone(): void
    {
        $order = $this->order();
        $this->actingAs($this->owner);
        $orders = app(OnlineOrders::class);
        $orders->handOver($orders->markReady($order->fresh()));

        $review = Review::query()->create(['company_id' => CompanyContext::id(), 'storefront_id' => $this->shop->id, 'product_id' => $this->tea->id,
            'customer_id' => $this->buyer->id, 'online_order_id' => $order->id, 'rating' => 2, 'body' => 'Too strong', 'status' => Review::PENDING]);

        // ⛔ চাবি ছাড়া কর্মী — না
        $stranger = User::factory()->create();
        $stranger->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $this->actingAs($stranger)->post(route('commerce.review.decide', $review), ['status' => 'published'])->assertForbidden();
        $this->assertSame(Review::PENDING, $review->fresh()->status);

        $this->actingAs($this->owner)->get(route('commerce.review.index'))->assertOk()->assertSee('Too strong');
        $this->post(route('commerce.review.decide', $review), ['status' => 'published', 'reply' => 'Try one spoon less'])->assertSessionHasNoErrors();
        $this->assertSame(Review::PUBLISHED, $review->fresh()->status);

        $page = $this->get(route('commerce.storefront.reviews', [$this->shop->public_id, $this->tea->id]))->assertOk();
        $page->assertSee('Too strong')->assertSee('Try one spoon less')->assertSee('Rahima K.')
            ->assertDontSee('Rahima Sultana Khan')->assertDontSee('01719600001');
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('★ 2.0 (1)', false);

        // Gap 77: search engines get the star average and the published review — name shortened, never the phone
        preg_match('/<script type="application\/ld\+json" data-reviews-ld[^>]*>(.*?)<\/script>/s', (string) $page->getContent(), $m);
        $ld = json_decode($m[1] ?? 'null', true);
        $this->assertSame('AggregateRating', $ld['aggregateRating']['@type'] ?? null);
        $this->assertSame('2.0', $ld['aggregateRating']['ratingValue']);
        $this->assertSame(1, $ld['aggregateRating']['reviewCount']);
        $this->assertSame('Rahima K.', $ld['review'][0]['author']['name']);
        $this->assertSame(2, $ld['review'][0]['reviewRating']['ratingValue']);
        $this->assertStringNotContainsString('01719600001', $m[1]);

        // a hidden review leaves the average and the data at once
        $this->post(route('commerce.review.decide', $review), ['status' => 'hidden'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('AggregateRating', (string) $this->get(route('commerce.storefront.reviews', [$this->shop->public_id, $this->tea->id]))->getContent());

        // ⓘ দোকানে নেই এমন পণ্যের পাতা — 404
        $other = Product::query()->whereKeyNot($this->tea->id)->orderBy('id')->firstOrFail();
        $this->get(route('commerce.storefront.reviews', [$this->shop->public_id, $other->id]))->assertNotFound();
    }

    private function order(): OnlineOrder
    {
        return app(OnlineOrders::class)->place($this->shop, [
            'customer_id' => (int) $this->buyer->id, 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'pickup_branch_id' => (int) $this->shop->branch_id,
        ], [['product_id' => $this->tea->id, 'qty' => '1']]);
    }

    private function logIn(): void
    {
        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => '01719600001'])->assertSessionHasNoErrors();
        $body = (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m));
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => '01719600001', 'code' => $m[1]])->assertRedirect();
    }
}
