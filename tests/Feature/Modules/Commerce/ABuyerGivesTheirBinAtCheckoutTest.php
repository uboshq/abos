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
use App\Modules\Commerce\Services\BuyerBin;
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
 * ⭐ Commerce-এর শেষ ঘাটতি — প্রাতিষ্ঠানিক ক্রেতার BIN চেকআউটে: দোকানের সুইচ বন্ধে ঘর নেই আর পাঠালেও নেওয়া হয় না; চালু হলে ঐচ্ছিক,
 *    ৯ বা ১৩ অঙ্ক (ফাঁকা/ড্যাশ/বাংলা অঙ্ক চলে), অর্ডারে জমা, কর্মীর পাতা আর প্যাকিং স্লিপে দেখায়; একই ক্রেতার পরের বার আগে থেকে ভরা।
 */
final class ABuyerGivesTheirBinAtCheckoutTest extends TestCase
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
        $list = PriceList::query()->create(['code' => 'TWEBBIN', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->wrap->id, 'price' => '30', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBBIN', 'name_en' => 'Web Page', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $this->company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->wrap->id, 'published' => true]);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_the_switch_is_off_by_default_and_a_sent_bin_is_ignored(): void
    {
        $this->assertFalse((bool) $this->shop->fresh()->ask_bin);
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertDontSee('name="buyer_bin"', false);
        $this->checkout(['buyer_bin' => '123456789'])->assertSessionHasNoErrors();
        $this->assertNull(OnlineOrder::query()->latest('id')->firstOrFail()->buyer_bin);
    }

    public function test_a_wrong_length_is_refused_and_a_good_bin_is_kept_and_shown(): void
    {
        $this->shop->forceFill(['ask_bin' => true])->save();
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('name="buyer_bin"', false);

        $this->checkout(['buyer_bin' => '12345'])->assertSessionHasErrors('buyer_bin');
        $this->assertSame(0, OnlineOrder::query()->count());

        $this->checkout(['buyer_bin' => '০০১২-৩৪৫৬ ৭৮৯০১'])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->latest('id')->firstOrFail();
        $this->assertSame('0012345678901', $order->buyer_bin);

        $this->actingAs($this->owner);
        $this->get(route('commerce.order.show', $order))->assertOk()->assertSee('data-order-bin', false)->assertSee('0012345678901');
        $slip = view('commerce::order.packing-slips', ['orders' => collect([$order->load(['storefront', 'salesOrder.lines.product', 'customer'])])])->render();
        $this->assertStringContainsString('BIN 0012345678901', $slip);
    }

    public function test_an_empty_bin_is_fine_and_the_rule_takes_nine_or_thirteen(): void
    {
        $this->shop->forceFill(['ask_bin' => true])->save();
        $this->checkout(['buyer_bin' => ''])->assertSessionHasNoErrors();
        $this->assertNull(OnlineOrder::query()->latest('id')->firstOrFail()->buyer_bin);

        $this->assertTrue(BuyerBin::valid(BuyerBin::normalize('123456789')));
        $this->assertTrue(BuyerBin::valid(BuyerBin::normalize('1234567890123')));
        $this->assertFalse(BuyerBin::valid(BuyerBin::normalize('12345678901')));
        $this->assertFalse(BuyerBin::valid(BuyerBin::normalize('12345678A')));
    }

    public function test_the_same_buyer_finds_their_last_bin_filled_in(): void
    {
        $this->shop->forceFill(['ask_bin' => true])->save();
        $this->checkout(['buyer_bin' => '123456789'])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->with('customer')->latest('id')->firstOrFail();
        $this->assertSame('123456789', app(BuyerBin::class)->prefill($this->shop->fresh(), $order->customer));
        $this->assertNull(app(BuyerBin::class)->prefill($this->shop->fresh(), null));
    }

    private function checkout(array $extra): TestResponse
    {
        return $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Gift Buyer', 'phone' => '0171990007'.random_int(0, 9), 'fulfilment' => 'pickup', 'qty' => [$this->tea->id => '1'], ...$extra,
        ]);
    }
}
