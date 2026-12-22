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
use App\Modules\Commerce\Services\GiftOptions;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ E7 (4 Jan 2028) — উপহার: টিক, বার্তা (শুধু লেখা, 250 অক্ষর), মোড়ক = দোকানের পণ্যের একটা লাইন দোকানের দামে;
 *    মোড়ক না বাছা দোকানে ঘর নেই; টিক ছাড়া বার্তা অর্ডারে যায় না; নিয়মিত অর্ডারে উপহার নয়;
 *    কর্মীর পাতা আর তালিকায় 🎁, দাম ছাড়া রসিদ (শাখার বাইরে বা উপহার নয় এমন অর্ডারে 404); ক্রেতার পাতায় শুধু বার্তা;
 *    দোকানের ফর্ম অপ্রকাশিত পণ্যকে মোড়ক হতে দেয় না।
 */
final class AGiftOrderCarriesAMessageAndAWrapTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Product $wrap;

    private User $owner;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($this->company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $this->wrap = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();
        // ⓘ web-only lists — the shop form refuses a general list, which would reprice the counter ([[ShopPriceLists]], CO 22 Dec 2026)
        $list = \App\Modules\Commerce\Support\ShopPriceLists::webOnly(PriceList::query()->create(['code' => 'TWEBT7', 'name_en' => 'Web', 'is_active' => true]));
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->wrap->id, 'price' => '30', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBT7', 'name_en' => 'Web Page', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $this->company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->wrap->id, 'published' => true]);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_a_shop_without_a_wrap_product_offers_the_message_but_no_wrap(): void
    {
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()
            ->assertSee('name="is_gift"', false)->assertSee('name="gift_message"', false)->assertDontSee('name="gift_wrap"', false);

        $this->checkout(['is_gift' => '1', 'gift_wrap' => '1'])->assertSessionHasErrors('gift_wrap');
        $this->assertSame(0, OnlineOrder::query()->count());
    }

    public function test_the_wrap_is_a_line_at_the_shop_price_and_the_message_is_plain_text(): void
    {
        $this->shop->forceFill(['gift_wrap_product_id' => $this->wrap->id])->save();
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('name="gift_wrap"', false)->assertSee('30.00');

        $this->checkout(['is_gift' => '1', 'gift_wrap' => '1', 'gift_message' => "<b>Happy</b> birthday\u{0007}\nRina"])->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->with('salesOrder.lines')->latest('id')->firstOrFail();
        $this->assertTrue($order->is_gift);
        $this->assertTrue($order->gift_wrap);
        $this->assertSame("Happy birthday\nRina", $order->gift_message);

        $wrapLine = $order->salesOrder->lines->firstWhere('product_id', $this->wrap->id);
        $this->assertNotNull($wrapLine);
        $this->assertSame(0, bccomp((string) $wrapLine->rate, '30', 4));
        $this->assertSame(0, bccomp((string) $wrapLine->ordered_qty, '1', 4));
        $this->assertSame(__('commerce::gift.wrap_note'), $wrapLine->narration);
    }

    public function test_without_the_tick_nothing_of_the_gift_reaches_the_order(): void
    {
        $this->shop->forceFill(['gift_wrap_product_id' => $this->wrap->id])->save();
        $this->checkout(['gift_message' => 'left over', 'gift_wrap' => '1'])->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->with('salesOrder.lines')->latest('id')->firstOrFail();
        $this->assertFalse($order->is_gift);
        $this->assertFalse($order->gift_wrap);
        $this->assertNull($order->gift_message);
        $this->assertNull($order->salesOrder->lines->firstWhere('product_id', $this->wrap->id));
    }

    public function test_a_message_over_250_characters_and_a_repeat_gift_are_refused(): void
    {
        $this->checkout(['is_gift' => '1', 'gift_message' => str_repeat('a', 251)])->assertSessionHasErrors('gift_message');

        $data = ['repeat_every' => 7];
        $this->expectException(ValidationException::class);
        app(GiftOptions::class)->lines(Request::create('/', 'POST', ['is_gift' => '1']), $this->shop, [], $data);
    }

    public function test_staff_see_the_mark_and_print_a_receipt_without_prices(): void
    {
        $this->shop->forceFill(['gift_wrap_product_id' => $this->wrap->id])->save();
        $this->checkout(['is_gift' => '1', 'gift_wrap' => '1', 'gift_message' => 'For Rina'])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->latest('id')->firstOrFail();

        $this->actingAs($this->owner);
        $this->get(route('commerce.order.show', $order))->assertOk()->assertSee('For Rina')->assertSee(route('commerce.order.gift_receipt', $order), false);
        $this->get(route('commerce.order.index'))->assertOk()->assertSee('🎁', false);

        $html = view('commerce::order.gift-receipt', ['order' => $order->load(['storefront', 'salesOrder.lines.product']), 'no' => 'X'])->render();
        $this->assertStringContainsString('For Rina', $html);
        $this->assertStringContainsString($this->tea->name(), $html);
        $this->assertStringNotContainsString($this->wrap->name(), $html);
        $this->assertStringNotContainsString('170', $html);

        $this->get(route('commerce.order.gift_receipt', $order))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('commerce.pay.show', $order->pay_token))->assertOk()->assertSee('For Rina');
    }

    public function test_the_receipt_is_404_for_a_plain_order_or_another_branch(): void
    {
        $this->checkout([])->assertSessionHasNoErrors();
        $plain = OnlineOrder::query()->latest('id')->firstOrFail();
        $this->actingAs($this->owner)->get(route('commerce.order.gift_receipt', $plain))->assertNotFound();

        $plain->forceFill(['is_gift' => true])->save();
        $other = Branch::query()->where('company_id', $this->company->id)->where('code', '!=', 'MMS')->firstOrFail();
        $this->owner->forceFill(['view_all_branches' => false, 'current_branch_id' => $other->id])->save();
        CompanyContext::set($this->company->id, $other->id);
        $this->actingAs($this->owner->fresh())->get(route('commerce.order.gift_receipt', $plain))->assertNotFound();
    }

    public function test_the_shop_form_takes_only_a_published_product_as_wrap(): void
    {
        $this->actingAs($this->owner);
        $base = ['code' => 'WEBT7', 'name_en' => 'Web Page', 'default_locale' => 'en', 'currency' => 'BDT'];
        StorefrontProduct::query()->where('product_id', $this->wrap->id)->update(['published' => false]);

        $this->put(route('commerce.shop.update', $this->shop), $base + ['gift_wrap_product_id' => $this->wrap->id])->assertSessionHasErrors('gift_wrap_product_id');
        $this->put(route('commerce.shop.update', $this->shop), $base + ['gift_wrap_product_id' => $this->tea->id])->assertSessionHasNoErrors();
        $this->assertSame($this->tea->id, (int) $this->shop->fresh()->gift_wrap_product_id);
    }

    /** @param  array<string, mixed>  $extra */
    private function checkout(array $extra): TestResponse
    {
        return $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Gift Buyer', 'phone' => '0171990007'.random_int(0, 9), 'fulfilment' => 'pickup', 'qty' => [$this->tea->id => '1'], ...$extra,
        ]);
    }
}
