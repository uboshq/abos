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
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ১৮ — "নেওয়া হয়েছে" অর্ডারগুলোর পণ্য একসাথে তোলার তালিকায়, আর প্রতি অর্ডারে প্যাকিং স্লিপ (PDF)।
 * ⛔ তৈরি হয়ে যাওয়া অর্ডার তালিকায় নয়; পাঠানোর ধরন দিয়ে ছাঁকা যায়; চাবি ছাড়া নয়।
 */
final class OpenOrdersArePickedTogetherAndPackedWithSlipsTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    public function test_placed_orders_add_up_on_the_pick_list_and_print(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');

        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBPK', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBPK', 'name_en' => 'Web Pick', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        [$a, $b, $c] = $this->branchCustomers((int) $branch->id, 3);
        $this->place($a, 'delivery', 2);
        $this->place($b, 'pickup', 3);
        app(OnlineOrders::class)->markReady($this->place($c, 'pickup', 7));

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $page = route('commerce.order.pick_list');

        // ⓘ দুটো "নেওয়া হয়েছে" অর্ডার: চা 2 + 3 = 5, দুই অর্ডারে; তৈরি হয়ে যাওয়াটা (7) নয়
        $this->get($page)->assertOk()->assertSee(__('commerce::pick_list.count', ['n' => 2]))
            ->assertSee($this->tea->code)->assertSeeInOrder([$this->tea->code, '5', '2']);
        $this->get(route('commerce.order.pick_list', ['fulfilment' => 'pickup']))->assertOk()
            ->assertSee(__('commerce::pick_list.count', ['n' => 1]));

        foreach (['pick', 'slips'] as $kind) {
            $this->get(route('commerce.order.pick_list.print', ['kind' => $kind]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }

        // ⛔ চাবি ছাড়া নয়
        $this->actingAs(User::factory()->create())->get($page)->assertForbidden();
    }

    private function place(Customer $buyer, string $how, int $qty): OnlineOrder
    {
        return app(OnlineOrders::class)->place($this->shop, array_filter([
            'customer_id' => (int) $buyer->id, 'fulfilment' => $how, 'pay_mode' => 'cod',
            'ship_name' => 'Rahima', 'ship_phone' => '01719800099', 'ship_address' => 'House 1', 'ship_area' => 'Kachari',
            'pickup_branch_id' => $how === 'pickup' ? (int) $this->shop->branch_id : null,
        ], fn ($v) => $v !== null), [['product_id' => $this->tea->id, 'qty' => (string) $qty]]);
    }
}
