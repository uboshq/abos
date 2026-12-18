<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Models\WishlistItem;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ "মাল এলে জানান" (Shopify/BigCommerce-এর back-in-stock): শেষ হওয়া পণ্যে অতিথি দেখেন "জানতে লগইন করুন";
 *    লগইন করা ক্রেতা এক চাপে পণ্যটা পছন্দের তালিকায় রাখেন — মাল তাকে ফিরলে তালিকার পুরনো পথে একবার SMS ([[Wishlists::runBackInStock()]])।
 */
final class ASoldOutProductOffersToTellTheBuyerWhenItIsBackTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    public function test_a_guest_is_asked_to_sign_in_and_a_buyer_is_put_on_the_list_in_one_press(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBBS', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        // ⓘ কোনো গুদাম যোগ করা নেই — বিক্রয়যোগ্য শূন্য, "শেষ" দেখানো চালু
        $shop = Storefront::query()->create(['code' => 'WEBBS', 'name_en' => 'Web Back', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'show_sold_out' => true]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()
            ->assertSee(__('commerce::checkout.sold_out'))->assertSee(__('commerce::wishlist.notify_login'));

        $buyer = $this->branchCustomers((int) $branch->id, 1)[0];
        $buyer->forceFill(['phone' => '01719922001'])->save();
        $this->post(route('commerce.account.code', $shop->public_id), ['phone' => '01719922001'])->assertSessionHasNoErrors();
        $body = (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m));
        $this->post(route('commerce.account.enter', $shop->public_id), ['phone' => '01719922001', 'code' => $m[1]])->assertRedirect();

        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertSee(__('commerce::wishlist.notify_me'))
            ->assertSee('form="wish-'.$tea->id.'"', false);
        $this->post(route('commerce.account.wish', [$shop->public_id, $tea->id]))->assertRedirect();
        $this->assertTrue(WishlistItem::query()->where('product_id', $tea->id)->where('customer_id', $buyer->id)->exists());
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertSee(__('commerce::wishlist.notify_on'));
    }
}
