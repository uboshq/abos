<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সাম্প্রতিক দেখা: কেবল ক্রেতার নিজের সেশনে, দোকানপ্রতি আলাদা; ⛔ অন্য ক্রেতা (নতুন সেশন) দেখে না;
 *    তাক থেকে নামানো পণ্য তালিকায় আসে না; এখন যে পাতা খোলা সেটা নিজের তালিকায় নয়।
 */
final class RecentlyViewedProductsStayInTheBuyersOwnSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_viewed_products_follow_the_buyer_and_no_one_else(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $biscuit = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBRV', 'name_en' => 'Web', 'is_active' => true]);
        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->value('id');
        $shop = $this->shop('WEBRV', $branch, $list, $warehouse);
        $other = $this->shop('WEBRV2', $branch, $list, $warehouse);

        foreach ([$tea, $biscuit] as $p) {
            PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $p->id, 'price' => '50', 'valid_from' => now()->subDay()->toDateString()]);
            foreach ([$shop, $other] as $s) {
                StorefrontProduct::query()->create(['storefront_id' => $s->id, 'product_id' => $p->id, 'published' => true]);
            }
        }

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner)->put(route('commerce.listing.page.update', $tea), ['slug' => 'premium-tea', 'title_en' => 'Premium Tea'])->assertSessionHasNoErrors();
        $this->put(route('commerce.listing.page.update', $biscuit), ['slug' => 'cosmos-biscuit', 'title_en' => 'Cosmos Biscuit'])->assertSessionHasNoErrors();
        auth()->logout();

        $teaPage = route('commerce.storefront.product', [$shop->public_id, 'premium-tea']);
        $biscuitPage = route('commerce.storefront.product', [$shop->public_id, 'cosmos-biscuit']);
        $viewed = __('commerce::checkout.viewed', [], 'en'); // ⓘ the shop is 'en' and speaks its own language

        // ⓘ প্রথম পাতায় নিজের ছাড়া দেখা কিছু নেই
        $this->get($teaPage)->assertOk()->assertDontSee($viewed);
        $this->get($biscuitPage)->assertOk()->assertSee($viewed)->assertSee('Premium Tea 250gm');
        $this->assertSame([(int) $biscuit->id, (int) $tea->id], session('commerce.viewed.'.$shop->id));
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertSee($viewed);

        // ⛔ অন্য দোকানে এই দোকানের দেখা তালিকা যায় না
        $this->get(route('commerce.storefront.show', $other->public_id))->assertOk()->assertDontSee($viewed);

        // ⛔ তাক থেকে নামানো পণ্য সাম্প্রতিক দেখায় আসে না
        StorefrontProduct::query()->where('storefront_id', $shop->id)->where('product_id', $tea->id)->update(['published' => false]);
        $this->get($biscuitPage)->assertOk()->assertDontSee($viewed)->assertDontSee('Premium Tea 250gm');

        // ⛔ অন্য ক্রেতা (নতুন সেশন) আগের জনের দেখা তালিকা পায় না
        $this->flushSession();
        $this->get($biscuitPage)->assertOk()->assertDontSee($viewed);
    }

    private function shop(string $code, Branch $branch, PriceList $list, mixed $warehouse): Storefront
    {
        $shop = Storefront::query()->create(['code' => $code, 'name_en' => 'Web '.$code, 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $branch->company_id, 'warehouse_id' => $warehouse]);

        return $shop;
    }
}
