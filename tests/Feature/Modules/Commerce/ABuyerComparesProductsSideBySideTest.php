<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Http\Controllers\StorefrontController;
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
 * ⭐ গ্যাপ ৯ — পণ্য পাশাপাশি তুলনা: ক্রেতার নিজের সেশনে, দোকানপ্রতি সর্বোচ্চ ৪টা, দোকানে দেখানো দামে।
 * ⛔ তাকে না থাকা (লুকানো) পণ্য যোগ হয় না (404); অন্য ক্রেতা (নতুন সেশন) তালিকা দেখেন না; তাক থেকে নামলে তুলনা থেকেও বাদ।
 */
final class ABuyerComparesProductsSideBySideTest extends TestCase
{
    use RefreshDatabase;

    public function test_compare_keeps_four_shelf_products_in_the_buyers_own_session(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBCMP', 'name_en' => 'Web', 'is_active' => true]);
        $shop = Storefront::query()->create(['code' => 'WEBCMP', 'name_en' => 'Web Compare', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'show_sold_out' => true]);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);

        $items = [];
        foreach (range(1, 5) as $i) {
            $items[$i] = Product::query()->create(['code' => 'CMP-'.$i, 'name_en' => 'Compare Item '.$i, 'name_bn' => 'Compare Item '.$i,
                'unit_id' => $tea->unit_id, 'is_active' => true, 'brand' => 'Brand '.$i, 'strength' => $i === 1 ? '500 mg' : null]);
            PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $items[$i]->id, 'price' => (string) (100 * $i), 'valid_from' => now()->subDay()->toDateString()]);
            StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $items[$i]->id, 'published' => true]);
        }
        $hidden = Product::query()->create(['code' => 'CMP-HID', 'name_en' => 'Hidden Item', 'name_bn' => 'Hidden Item', 'unit_id' => $tea->unit_id, 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $hidden->id, 'price' => '50', 'valid_from' => now()->subDay()->toDateString()]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $hidden->id, 'published' => false]);

        $toggle = fn (Product $p) => $this->from(route('commerce.storefront.show', $shop->public_id))
            ->post(route('commerce.storefront.compare.toggle', [$shop->public_id, $p->id]));
        $page = route('commerce.storefront.compare', $shop->public_id);

        $this->get($page)->assertOk()->assertSee(__('commerce::checkout.compare.empty'));

        // ⛔ লুকানো পণ্য তুলনায় যায় না
        $toggle($hidden)->assertNotFound();

        foreach (range(1, StorefrontController::COMPARE_MAX) as $i) {
            $toggle($items[$i])->assertRedirect()->assertSessionHasNoErrors();
        }
        // ⛔ পঞ্চমটা নয়
        $toggle($items[5])->assertSessionHasErrors('compare');

        $this->get($page)->assertOk()
            ->assertSee('Compare Item 1')->assertSee('Compare Item 4')->assertDontSee('Compare Item 5')
            ->assertSee('400.00')->assertSee('Brand 2')->assertSee('500 mg');
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()
            ->assertSee(__('commerce::checkout.compare.see', ['n' => 4]));

        // ⓘ আবার চাপলে বাদ
        $toggle($items[2])->assertSessionHasNoErrors();
        $this->get($page)->assertOk()->assertDontSee('Compare Item 2');

        // ⛔ তাক থেকে নামলে তুলনা থেকেও বাদ
        StorefrontProduct::query()->where('product_id', $items[3]->id)->update(['published' => false]);
        $this->get($page)->assertOk()->assertDontSee('Compare Item 3')->assertSee('Compare Item 1');

        // ⛔ অন্য ক্রেতা (নতুন সেশন) কিছু দেখেন না
        $this->flushSession();
        $this->get($page)->assertOk()->assertSee(__('commerce::checkout.compare.empty'))->assertDontSee('Compare Item 1');
    }
}
