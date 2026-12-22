<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Purchase;

use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সরাসরি ক্রয়ের "নিশ্চিত করুন" সারাংশে আমদানির শুল্ক আর সিএন্ডএফ/খালাস (পর্যালোচনা, ২২ ডিসেম্বর ২০২৬; [[DirectPurchaseOverview]])।
 *
 * ⓘ ভাড়া আর অন্যান্য খরচ সারাংশে আগে থেকেই দেখাত; নতুন দুই ঘর (522ee14a9) মালের দামে বসে আর ২১১৯-এ দেনা লেখে, অথচ নিশ্চিত করার
 *   আগের পাতায় চোখে পড়ত না। শূন্য হলে সারিটাই আসে না।
 */
final class TheDirectPurchaseSummaryShowsDutyAndClearingTest extends TestCase
{
    use RefreshDatabase;

    private Product $item;

    private Supplier $supplier;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->supplier = Supplier::query()->orderBy('id')->firstOrFail();
        $this->item = Product::query()->whereNull('tax_id')->where('track_batch', false)->where('qc_required', false)->orderBy('id')->firstOrFail();
        $this->item->forceFill(['track_serial' => false, 'sale_price' => '40'])->save();
    }

    /** @return array<string, mixed> */
    private function form(array $extra = []): array
    {
        return [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'supplier_bill_no' => 'IMP-1',
            'unload_mode' => 'supplier',
            'lines' => [['product_id' => $this->item->id, 'unit_id' => $this->item->unit_id, 'qty' => '2', 'rate' => '30', 'sales_price' => '40']],
        ] + $extra;
    }

    public function test_the_summary_names_duty_and_clearing_before_the_purchase_is_confirmed(): void
    {
        $this->post(route('purchase.direct.overview'), $this->form(['import_duty' => '1234.50', 'clearing_cost' => '678']))->assertOk()
            ->assertSee(__('purchase::overview_confirm.import_duty'))->assertSee(Money::format('1234.50'))
            ->assertSee(__('purchase::overview_confirm.clearing_cost'))->assertSee(Money::format('678'));

        $this->post(route('purchase.direct.overview'), $this->form())->assertOk()
            ->assertDontSee(__('purchase::overview_confirm.import_duty'))
            ->assertDontSee(__('purchase::overview_confirm.clearing_cost'));
    }
}
