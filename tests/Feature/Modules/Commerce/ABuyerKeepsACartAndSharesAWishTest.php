<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Commerce\Models\SavedCart;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Models\WishlistItem;
use App\Modules\Commerce\Models\WishlistShare;
use App\Modules\Commerce\Services\SavedCarts;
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
 * ⭐ E5 (2 Jan 2028) — সংরক্ষিত কার্ট আর পছন্দের তালিকার শেয়ার-লিংক:
 *    কেবল লগইন করা ক্রেতা, নিজের সারি, এই দোকানের প্রকাশিত পণ্য; খুললে দোকানের পাতায় পরিমাণ বসে (দাম তখনকার);
 *    শেয়ার-পাতায় কেবল পণ্যের নাম, দাম, অবস্থা — ক্রেতার নাম বা ফোন নয়, noindex; নতুন লিংকে পুরনোটা মরে, বন্ধে 404।
 */
final class ABuyerKeepsACartAndSharesAWishTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Customer $buyer;

    private Customer $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBS', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBS', 'name_en' => 'Web Saved', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'show_sold_out' => true]);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        [$this->buyer, $this->other] = $this->branchCustomers((int) $branch->id, 2);
        $this->buyer->forceFill(['phone' => '01719500011', 'name_en' => 'Rahima Saved'])->save();
    }

    public function test_a_logged_in_buyer_keeps_opens_renames_and_deletes_only_their_own_carts(): void
    {
        $outside = Product::query()->whereKeyNot($this->tea->id)->orderBy('id')->firstOrFail();

        // ⛔ লগইন ছাড়া — 403, কিছুই বসে না
        $this->post(route('commerce.saved.store', $this->shop->public_id), ['cart_name' => 'Monthly', 'qty' => [$this->tea->id => '2']])->assertForbidden();
        $this->assertSame(0, SavedCart::query()->count());

        $this->logIn();
        $this->post(route('commerce.saved.store', $this->shop->public_id), ['cart_name' => 'Monthly', 'qty' => [$this->tea->id => '2', $outside->id => '5']])
            ->assertRedirect(route('commerce.account.show', $this->shop->public_id))->assertSessionHasNoErrors();
        $cart = SavedCart::query()->sole();
        // ⓘ assertEquals — a MySQL JSON column hands keys back in its own order (qty before product_id); the values are what count
        $this->assertEquals([['product_id' => $this->tea->id, 'qty' => '2']], $cart->lines, '⛔ দোকানে প্রকাশিত নয় এমন পণ্য কার্টে বসে না');

        // ⓘ একই নাম (বড়-ছোট হাত যাই হোক) = সেই কার্টই বদলায়
        $this->post(route('commerce.saved.store', $this->shop->public_id), ['cart_name' => 'monthly', 'qty' => [$this->tea->id => '3.50']])->assertSessionHasNoErrors();
        $this->assertSame(1, SavedCart::query()->count());
        $this->assertSame('3.5', SavedCart::query()->sole()->lines[0]['qty']);

        // ⛔ কিছু না থাকলে রাখা নয়
        $this->post(route('commerce.saved.store', $this->shop->public_id), ['cart_name' => 'Empty', 'qty' => [$this->tea->id => '0']])->assertSessionHasErrors('cart_name');

        // ⓘ খোলা = দোকানের পাতার ঘরে পরিমাণ (আগের লেখা হয়ে); দাম তখনকার, কিছু কেনা হয় না
        $this->get(route('commerce.saved.open', [$this->shop->public_id, $cart->id]))
            ->assertRedirect(route('commerce.storefront.show', $this->shop->public_id))->assertSessionHasInput('qty.'.$this->tea->id, '3.5');
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('value="3.5"', false);

        // ⓘ নাম বদল; অন্য কার্টের নাম নেওয়া যায় না
        $this->post(route('commerce.saved.store', $this->shop->public_id), ['cart_name' => 'Eid', 'qty' => [$this->tea->id => '1']])->assertSessionHasNoErrors();
        $this->post(route('commerce.saved.rename', [$this->shop->public_id, $cart->id]), ['name' => 'EID'])->assertSessionHasErrors('name');
        $this->post(route('commerce.saved.rename', [$this->shop->public_id, $cart->id]), ['name' => 'Every month'])->assertSessionHasNoErrors();
        $this->assertSame('Every month', $cart->fresh()->name);
        $this->get(route('commerce.account.show', $this->shop->public_id))->assertOk()->assertSee('Every month')->assertSee('Eid');

        // ⛔ অন্যের কার্ট — খোলা, বদল, মোছা সবই 404
        $theirs = SavedCart::query()->create(['company_id' => CompanyContext::id(), 'storefront_id' => $this->shop->id, 'customer_id' => $this->other->id,
            'name' => 'Theirs', 'lines' => [['product_id' => $this->tea->id, 'qty' => '9']]]);
        $this->get(route('commerce.saved.open', [$this->shop->public_id, $theirs->id]))->assertNotFound();
        $this->post(route('commerce.saved.rename', [$this->shop->public_id, $theirs->id]), ['name' => 'Mine now'])->assertNotFound();
        $this->delete(route('commerce.saved.destroy', [$this->shop->public_id, $theirs->id]))->assertNotFound();
        $this->assertSame('Theirs', $theirs->fresh()->name);

        $this->delete(route('commerce.saved.destroy', [$this->shop->public_id, $cart->id]))->assertSessionHasNoErrors();
        $this->assertNull($cart->fresh());
    }

    public function test_a_buyer_keeps_at_most_ten_carts_in_a_shop(): void
    {
        $this->logIn();

        for ($i = 1; $i <= SavedCarts::MAX_CARTS; $i++) {
            $this->post(route('commerce.saved.store', $this->shop->public_id), ['cart_name' => 'Cart '.$i, 'qty' => [$this->tea->id => '1']])->assertSessionHasNoErrors();
        }

        $this->post(route('commerce.saved.store', $this->shop->public_id), ['cart_name' => 'One more', 'qty' => [$this->tea->id => '1']])->assertSessionHasErrors('cart_name');
        $this->post(route('commerce.saved.store', $this->shop->public_id), ['cart_name' => 'Cart 3', 'qty' => [$this->tea->id => '4']])->assertSessionHasNoErrors();
        $this->assertSame(SavedCarts::MAX_CARTS, SavedCart::query()->count());
    }

    public function test_a_shared_wishlist_shows_only_products_and_dies_when_renewed_or_stopped(): void
    {
        WishlistItem::query()->create(['company_id' => CompanyContext::id(), 'storefront_id' => $this->shop->id, 'customer_id' => $this->buyer->id,
            'product_id' => $this->tea->id]);

        // ⛔ লগইন ছাড়া লিংক বানানো যায় না
        $this->post(route('commerce.wishlist.share', $this->shop->public_id))->assertForbidden();

        $this->logIn();
        $this->post(route('commerce.wishlist.share', $this->shop->public_id))->assertSessionHasNoErrors();
        $first = (string) WishlistShare::query()->sole()->token;
        $this->assertSame(40, strlen($first));
        $this->get(route('commerce.account.show', $this->shop->public_id))->assertOk()->assertSee($first);

        // ⓘ লগইন ছাড়া পড়া যায়: পণ্য, দাম — ক্রেতার নাম বা ফোন নয়; noindex
        $this->flushSession();
        $this->get(route('commerce.wishlist.shared', [$this->shop->public_id, $first]))->assertOk()
            ->assertSee($this->tea->name_en)->assertSee('170.00')
            ->assertDontSee('Rahima Saved')->assertDontSee('01719500011')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        // ⓘ নতুন লিংক — পুরনোটা তখনই 404
        $this->logIn();
        $this->post(route('commerce.wishlist.share', $this->shop->public_id), ['fresh' => '1'])->assertSessionHasNoErrors();
        $second = (string) WishlistShare::query()->sole()->token;
        $this->assertNotSame($first, $second);
        $this->get(route('commerce.wishlist.shared', [$this->shop->public_id, $first]))->assertNotFound();
        $this->get(route('commerce.wishlist.shared', [$this->shop->public_id, $second]))->assertOk();

        // ⛔ অন্য দোকানের ঠিকানায় একই টোকেন — 404
        $elsewhere = Storefront::query()->create(['code' => 'WEBS2', 'name_en' => 'Other Shop', 'branch_id' => $this->shop->branch_id,
            'price_list_id' => $this->shop->price_list_id, 'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->get(route('commerce.wishlist.shared', [$elsewhere->public_id, $second]))->assertNotFound();

        // ⓘ বন্ধ — 404
        $this->post(route('commerce.wishlist.unshare', $this->shop->public_id))->assertSessionHasNoErrors();
        $this->assertSame(0, WishlistShare::query()->count());
        $this->get(route('commerce.wishlist.shared', [$this->shop->public_id, $second]))->assertNotFound();
    }

    private function logIn(): void
    {
        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => '01719500011'])->assertSessionHasNoErrors();
        $body = (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m));
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => '01719500011', 'code' => $m[1]])->assertRedirect();
    }
}
