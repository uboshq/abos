<?php

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\ProductCategory;
use App\Modules\MasterData\Models\Tax;
use App\Modules\Sales\Services\BillSplit;
use App\Modules\Sales\Services\CounterFeatures;
use App\Modules\Sales\Services\SalesInvoiceService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বিলের ভাগ — পণ্যের ভাগ ধরে যোগফল, করযোগ্য মূল্য, ভ্যাট, ভ্যাট-মুক্ত (অ্যাপোলো তালিকার ১১; [[BillSplit]])।
 * ⛔ কাউন্টারের আগাম হিসাব আর বিলের রাখা অঙ্ক এক — দুই জায়গায় দুই অঙ্ক হলেই বিপদ।
 */
class TheBillSplitsByCategoryWithTheBillsOwnVatTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    /** @var list<array<string, string|int>> */
    private array $lines;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();

        $settings = app(SettingsService::class);
        $settings->set('sales.vat_enabled', true);
        $settings->set(CounterFeatures::key('category_split'), true);
        // ⓘ কাউন্টারের রুট (`sales.pos.*`) পর্দার সুইচের পেছনে — বন্ধে ৪০৪ (ম্যাক রান tg18a); কাউন্টারের অন্য পরীক্ষার মতো চালু
        $settings->set('sales.screen_pos', true);

        $vat = Tax::query()->create(['company_id' => $this->company->id, 'code' => 'SPLIT-VAT15', 'name_en' => 'VAT 15%',
            'name_bn' => 'ভ্যাট ১৫%', 'rate' => '15', 'kind' => 'vat', 'is_inclusive' => false, 'is_active' => true]);
        $pharma = ProductCategory::query()->create(['company_id' => $this->company->id, 'code' => 'SPL-PH', 'name_en' => 'Pharma', 'name_bn' => 'Pharma', 'is_active' => true]);
        $fmcg = ProductCategory::query()->create(['company_id' => $this->company->id, 'code' => 'SPL-FM', 'name_en' => 'FMCG', 'name_bn' => 'FMCG', 'is_active' => true]);

        [$a, $b, $c] = Product::query()->orderBy('id')->limit(3)->get()->all();
        $a->forceFill(['category_id' => $pharma->id, 'tax_id' => null])->save();
        $b->forceFill(['category_id' => $fmcg->id, 'tax_id' => $vat->id])->save();
        $c->forceFill(['category_id' => null, 'tax_id' => $vat->id])->save();

        $this->lines = [
            ['product_id' => $a->id, 'qty' => '2', 'rate' => '100', 'discount' => '10'],
            ['product_id' => $b->id, 'qty' => '1', 'rate' => '200'],
            ['product_id' => $c->id, 'qty' => '3', 'rate' => '10'],
        ];
    }

    public function test_the_counter_preview_splits_by_category_and_reads_vat_the_way_the_bill_does(): void
    {
        $split = app(BillSplit::class)->preview($this->lines);

        $this->assertSame([['name' => 'FMCG', 'amount' => '230.00'], ['name' => 'Pharma', 'amount' => '190.00'], ['name' => __('sales::counter.split_other'), 'amount' => '34.50']], $split['groups']);
        $this->assertSame(['230.00', '34.50', '190.00', true], [$split['taxable'], $split['vat'], $split['exempt'], $split['vat_on']]);
    }

    public function test_the_receipt_reads_the_bills_kept_figures_and_they_match_the_counter(): void
    {
        $bill = app(SalesInvoiceService::class)->create([
            'customer_id' => Customer::query()->orderBy('id')->value('id'),
            'warehouse_id' => Warehouse::query()->where('is_default', true)->value('id'),
            'trx_date' => now()->toDateString(),
        ], $this->lines);

        $this->assertSame(app(BillSplit::class)->preview($this->lines), app(BillSplit::class)->forInvoice($bill), '⛔ পর্দা আর রসিদের অঙ্ক আলাদা।');
    }

    public function test_the_switch_off_shows_nothing_and_the_counter_answers_null(): void
    {
        app(SettingsService::class)->set(CounterFeatures::key('category_split'), false);

        $this->assertNull(app(BillSplit::class)->preview($this->lines));
        // ⓘ ভাগ ফাঁকা (ভাগের ঘর দেখা যায় না), তবে করযোগ্য মূল্য আর ভ্যাট আসে — নমুনা v2 s1-এর ডানের ঘর
        $this->getJson(route('sales.pos.split', ['lines' => $this->lines]))->assertOk()
            ->assertJsonPath('groups', [])->assertJsonPath('vat', '34.50');
    }

    public function test_the_counter_route_answers_the_split(): void
    {
        $this->getJson(route('sales.pos.split', ['lines' => $this->lines]))->assertOk()
            ->assertJsonPath('vat', '34.50')->assertJsonPath('groups.0.name', 'FMCG');
    }
}
