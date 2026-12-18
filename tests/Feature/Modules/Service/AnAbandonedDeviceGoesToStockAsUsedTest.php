<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\CostLayer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Services\AbandonedToStock;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৬৯ — পরিত্যক্ত যন্ত্র পুরনো মাল হিসেবে মজুদে: নিয়মিত পথ (পুরনো-জোড়া পণ্য, `in_qc` পিস, মজুদে এক),
 *   খরচ = বসানো যন্ত্রাংশের খরচ (মজুদের মোট মূল্য একই, খাতায় ভাউচার নেই), একবারই, বিল হলে নয়, চাবি ছাড়া নয়।
 */
final class AnAbandonedDeviceGoesToStockAsUsedTest extends TestCase
{
    use RefreshDatabase;

    private const IMEI = '356938035643809'; // ⓘ sv22: শেষ অঙ্ক Luhn মেলানো

    private Product $model;

    private Product $part;

    private Warehouse $here;

    private int $grade;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);

        $this->model = Product::query()->firstOrFail();
        $this->model->forceFill(['track_serial' => true])->save();
        $this->here = Warehouse::query()->where('is_default', true)->firstOrFail();
        // ⓘ sv23/sv24: ডেমোর আগের মজুদ আর খরচের স্তর থাকলে FIFO সেখান থেকে কাটত (1640, 500 নয়), আর খালি পণ্য ডেমোতে নাও থাকতে পারে —
        //   তাই টেস্ট নিজের যন্ত্রাংশ নিজে বানায়: আগে কোনো মজুদ বা খরচের স্তর নেই
        $this->part = Product::query()->create(['code' => 'ABP-'.mb_substr(md5(microtime()), 0, 6), 'name_en' => 'Test spare part',
            'name_bn' => 'টেস্টের যন্ত্রাংশ', 'unit_id' => \App\Modules\MasterData\Models\Unit::query()->where('code', 'PCS')->firstOrFail()->id,
            'is_active' => true, 'track_serial' => false]);
        UsedGrade::ensureFor();
        $this->grade = (int) UsedGrade::query()->where('code', 'B')->value('id');

        // ⓘ যন্ত্রাংশ মজুদে — ৩টা, প্রতিটা ২৫০ টাকা খরচে
        app(StockService::class)->move(product: $this->part, warehouse: $this->here, sourceType: 'test_opening', sourceId: 1, floor: '3', date: now());
        app(CostLayerService::class)->receive($this->part, '3', '250', 'test_opening', 1, 'OPEN-1', now());
    }

    private function job(array $extra = []): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => $this->here->branch_id ?? CompanyContext::branchId(), 'document_no' => 'JOB-AB-'.uniqid(), 'received_at' => now()->subMonths(5),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::READY, 'customer_name' => 'Gone', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0',
            'stage_since' => now()->subMonths(4), 'abandoned_at' => now()->subDay(), 'imei1' => self::IMEI, ...$extra,
        ])->fresh();
        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::PART, 'product_id' => $this->part->id,
            'description' => 'Display', 'qty' => '2', 'unit_price' => '900', 'amount' => '1800', 'line_no' => 1]);

        return $job;
    }

    private function valueOfStock(): string
    {
        return bcadd((string) CostLayer::query()->sum(DB::raw('qty_remaining * unit_cost')), '0', 2);
    }

    /** ⭐ ফাঁক ১৪৭ — গ্রেড ধরে বিক্রির দামের ইঙ্গিত: খরচ × (১ + %), দশে ওপরে গোল; % না থাকলে ইঙ্গিত নেই */
    public function test_each_grade_gets_a_price_hint(): void
    {
        $this->part->forceFill(['purchase_price' => '253'])->save();
        app(\App\Core\Services\SettingsService::class)->set('service.refurb_markup', "B:40\nzz bad line");
        $job = $this->job();
        $hints = app(AbandonedToStock::class)->priceHints($job);
        $partsCost = bcmul('253', (string) collect(app(\App\Modules\Service\Services\JobParts::class)->partsOf($job))->sum(), 2);
        $this->assertSame(0, bccomp($partsCost, $hints['cost'], 2));
        $expected = bcmul((string) ceil((float) $partsCost * 1.4 / 10), '10', 2);
        $this->assertSame($expected, $hints['hints'][$this->grade]);
        $other = (int) UsedGrade::query()->where('code', '!=', 'B')->where('is_active', true)->value('id');
        $this->assertNull($hints['hints'][$other] ?? null);
    }

    public function test_the_device_comes_in_as_a_used_piece_costed_at_the_parts_fitted(): void
    {
        $job = $this->job();
        $before = $this->valueOfStock();
        $journals = DB::table('posted_documents')->count();

        $done = app(AbandonedToStock::class)->take($job, (int) $this->model->id, $this->grade, (int) $this->here->id);

        $piece = SerialNumber::query()->numbered(self::IMEI)->firstOrFail();
        $used = Product::query()->findOrFail($piece->product_id);
        $this->assertSame([(int) $this->model->id, SerialNumber::USED, SerialNumber::IN_QC, $this->grade],
            [(int) $used->used_twin_of, $piece->item_condition, $piece->status, (int) $piece->grade_id]);

        $this->assertSame('500.0000', bcadd((string) $done->stocked_cost, '0', 4), 'cost = 2 parts × 250');
        $this->assertSame((int) $piece->id, (int) $done->stocked_serial_id);
        $this->assertSame(JobCard::CANCELLED, $done->status);
        $this->assertSame('1.0000', bcadd(app(StockService::class)->floorQty($used, $this->here), '0', 4));
        $this->assertSame('1.0000', bcadd(app(StockService::class)->floorQty($this->part, $this->here), '0', 4), '2 of 3 parts left the parts stock');
        $this->assertSame($before, $this->valueOfStock(), 'the stock is worth the same: parts became the device');
        $this->assertSame($journals, DB::table('posted_documents')->count(), 'stock to stock — no voucher');

        $this->expectException(ValidationException::class);
        app(AbandonedToStock::class)->take($job->fresh(), (int) $this->model->id, $this->grade, (int) $this->here->id);
    }

    public function test_a_billed_unmarked_or_numberless_device_does_not_go_in(): void
    {
        foreach ([
            ['sales_invoice_id' => DB::table('sal_invoices')->value('id')],
            ['abandoned_at' => null],
            ['imei1' => null, 'serial_no' => null],
        ] as $i => $extra) {
            if (array_key_exists('sales_invoice_id', $extra) && $extra['sales_invoice_id'] === null) {
                continue;
            }
            $job = $this->job($extra);
            try {
                app(AbandonedToStock::class)->take($job, (int) $this->model->id, $this->grade, (int) $this->here->id);
                $this->fail("case {$i} went into stock");
            } catch (ValidationException) {
                $this->assertNull($job->fresh()->stocked_at);
            }
        }
        $this->assertSame(0, SerialNumber::query()->where('item_condition', SerialNumber::USED)->count());
    }

    public function test_the_screen_needs_its_own_key(): void
    {
        $job = $this->job();
        $desk = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()]);
        $desk->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        foreach (['service.view', 'service.job.view', 'service.job.bill'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $desk->givePermissionTo(['service.view', 'service.job.view', 'service.job.bill']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($desk->fresh())->get(route('service.abandoned.stock_form', ['job' => $job->id]))->assertForbidden();

        $this->actingAs($this->owner)->get(route('service.abandoned.stock_form', ['job' => $job->id]))->assertOk()
            ->assertSee(__('service::field.abandoned_to_stock'));
        $this->post(route('service.abandoned.stock', ['job' => $job->id]),
            ['product_id' => $this->model->id, 'grade_id' => $this->grade, 'warehouse_id' => $this->here->id])
            ->assertRedirect(route('service.abandoned.index'))->assertSessionHasNoErrors();
        $this->assertNotNull($job->fresh()->stocked_at);
    }
}
