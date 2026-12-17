<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Http\Controllers\OrderExportController;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Support\StorefrontStatus;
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
 * ⭐ গ্যাপ ১৯ — অনলাইন অর্ডার CSV-তে: হেডারের শাখার, তারিখ আর অবস্থা ধরে; সূত্রের মতো লেখা ঘর `'` দিয়ে শুরু।
 * ⛔ সীমার বাইরের তারিখের অর্ডার নয়; চাবি ছাড়া নয়।
 */
final class OnlineOrdersComeOutAsACsvTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    public function test_orders_of_the_period_come_out_with_their_totals(): void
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
        $list = PriceList::query()->create(['code' => 'TWEBEX', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBEX', 'name_en' => 'Web Export', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        [$a, $b] = $this->branchCustomers((int) $branch->id, 2);
        $place = fn ($buyer, string $area) => app(OnlineOrders::class)->place($shop, [
            'customer_id' => (int) $buyer->id, 'fulfilment' => 'delivery', 'pay_mode' => 'cod',
            'ship_name' => 'Rahima', 'ship_phone' => '01719800099', 'ship_address' => 'House 1', 'ship_area' => $area,
        ], [['product_id' => $tea->id, 'qty' => '2']]);
        $now = $place($a, '=HYPERLINK("x")');
        $old = $place($b, 'Old Area');
        $old->forceFill(['created_at' => now()->subDays(60)])->save();

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('commerce.order.export'))->assertOk();

        $csv = $this->get(route('commerce.order.export.csv', ['from' => now()->subDays(7)->toDateString(), 'to' => now()->toDateString()]))
            ->assertOk()->streamedContent();
        $rows = array_map('str_getcsv', array_values(array_filter(explode("\n", ltrim($csv, "\u{FEFF}")))));

        $this->assertSame(OrderExportController::COLUMNS, $rows[0]);
        $this->assertCount(2, $rows, 'কেবল সময়ের ভেতরের অর্ডার');
        $row = array_combine(OrderExportController::COLUMNS, $rows[1]);
        $this->assertSame($now->salesOrder?->document_no, $row['order_no']);
        $this->assertSame('WEBEX', $row['shop']);
        $this->assertStringStartsWith("'=", $row['ship_area'], 'সূত্র নয়');
        $this->assertSame('1', $row['lines']);
        $this->assertSame(number_format((float) $now->salesOrder?->total, 2, '.', ''), $row['total']);

        // ⛔ চাবি ছাড়া নয়
        $this->actingAs(User::factory()->create())->get(route('commerce.order.export.csv'))->assertForbidden();
    }
}
