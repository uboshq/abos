<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\ProductPage;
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
 * ⭐ গ্যাপ ৪৮ — পণ্যের পাতায় "আপনার এলাকায় ডেলিভারি": জোনের এলাকায় চার্জ আর দিন, "কেবল জোনে" দোকানে অচেনা এলাকায় "পাঠাই না",
 *    অন্য দোকানে "দোকান জানাবে"; লেখা ছাড়া কেবল ফর্ম; লেখা থেকে HTML বাদ।
 */
final class AProductPageTellsIfTheShopDeliversToAnAreaTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_area_check_follows_the_checkout_rules(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBDC', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBDC', 'name_en' => 'Web Areas', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);
        ProductPage::query()->create(['company_id' => $company->id, 'product_id' => $tea->id, 'slug' => 'area-tea', 'title_en' => 'Area Tea']);
        DeliveryZone::query()->create(['name' => 'Mymensingh city', 'areas' => 'Mymensingh, Ganginarpar', 'charge' => '60', 'days' => 3, 'is_active' => true]);

        $page = fn (array $q = []) => $this->get(route('commerce.storefront.product', [$shop->public_id, 'area-tea', ...$q]))->assertOk();

        $page()->assertSee('data-delivery-check', false)->assertDontSee('data-delivery-state', false)
            ->assertSee('<option value="Ganginarpar">', false);

        $page(['area' => ' ganginarpar '])->assertSee('data-delivery-state="zone"', false)
            ->assertSee(__('commerce::delivery_check.zone', ['area' => 'ganginarpar', 'charge' => 'BDT 60.00']))
            ->assertSee(__('commerce::delivery_check.by', ['day' => now()->addDays(3)->translatedFormat('D, d M Y')]));

        $page(['area' => 'Sylhet'])->assertSee('data-delivery-state="ask"', false);

        $shop->forceFill(['zones_only' => true])->save();
        $page(['area' => 'Sylhet'])->assertSee('data-delivery-state="none"', false)
            ->assertSee(__('commerce::delivery_check.none', ['area' => 'Sylhet']));

        $page(['area' => '<b>Sylhet</b>'])->assertDontSee('<b>Sylhet</b>', false)->assertSee('data-delivery-state="none"', false);
        $page(['area' => ['x']])->assertDontSee('data-delivery-state', false);
    }
}
