<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\RegistryGift;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Models\WishlistItem;
use App\Modules\Commerce\Models\WishlistShare;
use App\Modules\Commerce\Services\GiftRegistry;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ১৪ — উপহারের তালিকা: শেয়ার করা তালিকার "উপহার দিন" থেকে আসা অর্ডারে তালিকার পণ্য "দেওয়া হয়েছে"-তে জমে।
 * ⛔ তালিকার বাইরের পণ্য জমে না; কে দিলেন দেখায় না; বাতিল অর্ডার গোনা হয় না; ভুল টোকেন 404; লিংক ছাড়া কেনা জমে না।
 */
final class AGiftListCountsWhatWasGivenTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    public function test_a_gift_bought_through_the_list_counts_and_a_cancelled_one_does_not(): void
    {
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
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        // ⓘ তালিকার বাইরের পণ্য — মজুদ আছে এমন ডেমো পণ্য; নতুন বানানো পণ্যের মজুদ শূন্য, দোকান "বিক্রিতে নেই" বলে ফেরাত (rt22b)
        $other = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBREG', 'name_en' => 'Web', 'is_active' => true]);
        foreach ([$tea, $other] as $p) {
            PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $p->id, 'price' => '100', 'valid_from' => now()->subDay()->toDateString()]);
        }
        $shop = Storefront::query()->create(['code' => 'WEBREG', 'name_en' => 'Web Registry', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        foreach ([$tea, $other] as $p) {
            StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $p->id, 'published' => true]);
        }

        [$owner] = $this->branchCustomers((int) $branch->id, 1);
        $owner->forceFill(['name_en' => 'Registry Owner Name', 'phone' => '01719500001'])->save();
        WishlistItem::query()->create(['storefront_id' => $shop->id, 'customer_id' => $owner->id, 'product_id' => $tea->id]);
        $share = WishlistShare::query()->create(['storefront_id' => $shop->id, 'customer_id' => $owner->id, 'token' => Str::random(40)]);

        // ⛔ ভুল টোকেন
        $this->get(route('commerce.wishlist.give', [$shop->public_id, Str::random(40)]))->assertNotFound();

        // ⓘ লিংক ছাড়া কেনা — জমে না
        $this->checkout($shop, '01719500002', [$tea->id => '1'])->assertSessionHasNoErrors();
        $this->assertSame(0, RegistryGift::query()->count());

        // ⓘ "উপহার দিন" থেকে কেনা — তালিকার পণ্য জমে, বাইরেরটা নয়
        $this->get(route('commerce.wishlist.give', [$shop->public_id, $share->token]))->assertRedirect(route('commerce.storefront.show', $shop->public_id));
        $this->assertSame((int) $share->id, session(GiftRegistry::SESSION.$shop->id));
        $this->checkout($shop, '01719500003', [$tea->id => '2', $other->id => '1'])->assertSessionHasNoErrors();
        $this->assertNull(session(GiftRegistry::SESSION.$shop->id), 'অর্ডারের পরে সেশন থেকে সরে');
        $gift = RegistryGift::query()->sole();
        $this->assertSame((int) $tea->id, (int) $gift->product_id);
        $this->assertSame(0, bccomp((string) $gift->qty, '2', 4));

        $page = route('commerce.wishlist.shared', [$shop->public_id, $share->token]);
        $this->get($page)->assertOk()->assertSee(__('commerce::saved.given', ['n' => '2']))
            ->assertDontSee('01719500003')->assertDontSee('Registry Owner Name');

        // ⓘ বাতিল অর্ডার গোনা হয় না
        app(OnlineOrders::class)->cancel(OnlineOrder::query()->findOrFail($gift->online_order_id), 'Changed mind');
        $this->assertSame([], app(GiftRegistry::class)->given((int) $share->id));
        $this->get($page)->assertOk()->assertDontSee(__('commerce::saved.given', ['n' => '2']));
    }

    /** @param array<int, string> $qty */
    private function checkout(Storefront $shop, string $phone, array $qty): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('commerce.storefront.checkout', $shop->public_id), [
            'name' => 'Gift Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'qty' => $qty,
        ]);
    }
}
