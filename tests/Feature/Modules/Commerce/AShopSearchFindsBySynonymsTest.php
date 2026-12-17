<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\SearchWord;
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
 * ⭐ গ্যাপ ১৫ — খোঁজের সমার্থক শব্দ: "phone" লিখে খুঁজলে "Mobile" নামের পণ্যও মেলে, দলটা থাকলে তবেই।
 * ⛔ একটা শব্দের দল নয়; অন্য দোকানের দল এই দোকানে খাটে না; সরানো দল আর খাটে না; চাবি ছাড়া বদল নয়।
 */
final class AShopSearchFindsBySynonymsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_synonym_group_widens_the_shop_search(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBSYN', 'name_en' => 'Web', 'is_active' => true]);
        $shops = [];
        foreach (['WEBSYN', 'WEBSYN2'] as $code) {
            $shops[$code] = Storefront::query()->create(['code' => $code, 'name_en' => 'Web '.$code, 'branch_id' => $branch->id, 'price_list_id' => $list->id,
                'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'show_sold_out' => true]);
            $shops[$code]->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        }
        $mobile = Product::query()->create(['code' => 'SYN-1', 'name_en' => 'Galaxy Mobile Set', 'name_bn' => 'Galaxy Mobile Set', 'unit_id' => $tea->unit_id, 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $mobile->id, 'price' => '100', 'valid_from' => now()->subDay()->toDateString()]);
        foreach ($shops as $shop) {
            StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $mobile->id, 'published' => true]);
        }
        $shop = $shops['WEBSYN'];
        $search = fn (Storefront $s) => $this->get(route('commerce.storefront.show', [$s->public_id, 'q' => 'Phone']));

        $search($shop)->assertOk()->assertDontSee('Galaxy Mobile Set');

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        $this->get(route('commerce.search_word.index'))->assertOk();
        // ⛔ একটা শব্দে দল হয় না
        $this->post(route('commerce.search_word.store'), ['storefront_id' => $shop->id, 'words' => 'phone'])->assertSessionHasErrors('words');
        $this->post(route('commerce.search_word.store'), ['storefront_id' => $shop->id, 'words' => 'Mobile, Phone, ফোন'])->assertSessionHasNoErrors();
        $group = SearchWord::query()->sole();
        $this->assertSame('mobile, phone, ফোন', $group->words);
        auth()->logout();

        $search($shop)->assertOk()->assertSee('Galaxy Mobile Set');
        $this->get(route('commerce.storefront.show', [$shop->public_id, 'q' => 'ফোন']))->assertOk()->assertSee('Galaxy Mobile Set');
        // ⛔ অন্য দোকানে দলটা নেই
        $search($shops['WEBSYN2'])->assertOk()->assertDontSee('Galaxy Mobile Set');

        // ⛔ চাবি ছাড়া নয়
        $this->actingAs(User::factory()->create())->delete(route('commerce.search_word.destroy', $group))->assertForbidden();

        $this->actingAs($owner)->delete(route('commerce.search_word.destroy', $group))->assertRedirect();
        $this->assertFalse((bool) $group->fresh()->is_active);
        auth()->logout();
        $search($shop)->assertOk()->assertDontSee('Galaxy Mobile Set');
    }
}
