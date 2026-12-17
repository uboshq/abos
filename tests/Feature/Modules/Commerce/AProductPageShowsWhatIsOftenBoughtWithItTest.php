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
use Tests\TestCase;

/**
 * ⭐ "একসাথে প্রায়ই কেনা হয়": এই দোকানের অর্ডার থেকে; ⛔ অন্তত দুই আলাদা অর্ডারে একসাথে এলে তবেই (একজনের ঝুড়ি ফাঁস নয়);
 *    বাতিল অর্ডার গোনা হয় না।
 */
final class AProductPageShowsWhatIsOftenBoughtWithItTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_pairs_from_two_or_more_live_orders_show(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $biscuit = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();
        $third = Product::query()->whereNotIn('id', [$tea->id, $biscuit->id])->where('is_active', true)->orderBy('id')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBBT', 'name_en' => 'Web', 'is_active' => true]);
        $shop = Storefront::query()->create(['code' => 'WEBBT', 'name_en' => 'Web Together', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);

        foreach ([$tea, $biscuit, $third] as $p) {
            PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $p->id, 'price' => '50', 'valid_from' => now()->subDay()->toDateString()]);
            StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $p->id, 'published' => true]);
        }

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner)->put(route('commerce.listing.page.update', $tea), ['slug' => 'premium-tea', 'title_en' => 'Premium Tea'])->assertSessionHasNoErrors();
        auth()->logout();

        $orders = app(OnlineOrders::class);
        $customer = (int) Customer::query()->orderBy('id')->value('id');
        $place = fn (array $ids) => $orders->place($shop, ['customer_id' => $customer, 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'pickup_branch_id' => (int) $branch->id],
            array_map(fn (Product $p) => ['product_id' => $p->id, 'qty' => '1'], $ids));

        $place([$tea, $biscuit]);
        $place([$tea, $third]);
        $page = route('commerce.storefront.product', [$shop->public_id, 'premium-tea']);
        $this->get($page)->assertOk()->assertDontSee(__('commerce::checkout.together'));

        $place([$tea, $biscuit]);
        // ⓘ বাতিল অর্ডার গোনা হয় না — তৃতীয়টার দ্বিতীয় অর্ডার বাতিল
        $orders->cancel($place([$tea, $third]), 'buyer changed mind');

        $this->get($page)->assertOk()->assertSee(__('commerce::checkout.together'))->assertSee('Cosmos Biscuit 40gm')->assertDontSee($third->name_en);
    }
}
