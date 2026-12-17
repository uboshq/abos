<?php

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Pos\Models\BusinessKind;
use App\Modules\Pos\Models\KindSetting;
use App\Modules\Sales\Services\CounterFeatures;
use App\Modules\Sales\Services\CounterRx;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ ওষুধের কাউন্টার — ব্যাচ/মেয়াদ FEFO ক্রমে, মেয়াদ পেরোনো বাদ, নিয়ন্ত্রিত ওষুধে প্রেসক্রিপশন
 *   (Abos CO, ১৮ ডিসেম্বর ২০২৬ — মালিকের অ্যাপোলো তালিকার ১৪; [[CounterBatchController]], [[CounterRx]])।
 * ⓘ সব কেবল ফার্মেসি-ধরনে আর `batch_guard` চালু থাকলে — বন্ধ থাকলে অন্য দোকানের আচরণ হুবহু আগের মতো।
 */
class ThePharmacyCounterGuardsBatchesAndPrescriptionsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Product $product;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->firstOrFail();
        $this->product->forceFill(['track_batch' => true, 'rx_required' => true, 'pack_size' => 10])->save();
    }

    private function pharmacy(bool $guard = true): void
    {
        $kind = BusinessKind::query()->whereNull('company_id')->where('key', CounterFeatures::PHARMACY_KIND)->firstOrFail();
        KindSetting::query()->create(['company_id' => $this->company->id, 'branch_id' => null, 'cash_till_id' => null, 'business_kind_id' => $kind->id, 'enabled' => true]);
        app(SettingsService::class)->set(CounterFeatures::key('batch_guard'), $guard);
    }

    private function lot(string $no, ?string $expiry, string $qty): Batch
    {
        $lot = Batch::query()->create(['company_id' => $this->company->id, 'product_id' => $this->product->id, 'batch_no' => $no, 'expiry_date' => $expiry]);
        app(StockService::class)->move(
            product: $this->product, warehouse: $this->warehouse, sourceType: 'opening', sourceId: $lot->id,
            floor: $qty, date: now()->subMonths(6)->toDateString(), documentNo: 'TEST-'.$no, batch: $lot,
        );

        return $lot;
    }

    private function batches(): array
    {
        return $this->getJson(route('sales.pos.batches', ['product_id' => $this->product->id, 'warehouse_id' => $this->warehouse->id]))->assertOk()->json();
    }

    public function test_batches_come_first_to_expire_first_and_an_expired_one_is_only_counted(): void
    {
        $this->pharmacy();
        $this->lot('LATE', now()->addYear()->toDateString(), '40');
        $this->lot('NOEXP', null, '5');
        $this->lot('SOON', now()->addDays(30)->toDateString(), '7');
        $this->lot('GONE', now()->subDay()->toDateString(), '12');

        $got = $this->batches();

        $this->assertSame(['SOON', 'LATE', 'NOEXP'], array_column($got['list'], 'no'), '⛔ FEFO ক্রম নয়, বা মেয়াদ পেরোনো ব্যাচ তালিকায়।');
        $this->assertSame('7', $got['list'][0]['qty']);
        $this->assertSame(now()->addDays(30)->format('m/Y'), $got['list'][0]['expiry']);
        $this->assertSame(30, $got['list'][0]['days']);
        $this->assertSame('12', $got['expired'], '⛔ তাকে থাকা মেয়াদ পেরোনো মাল গোনা হয়নি।');
    }

    public function test_without_the_pharmacy_kind_or_the_switch_the_counter_gets_nothing(): void
    {
        $this->lot('LATE', now()->addYear()->toDateString(), '40');
        $this->assertSame([], $this->batches()['list'], '⛔ ফার্মেসি-ধরন ছাড়াই ব্যাচ দেখাল।');

        $this->pharmacy(false);
        $this->assertSame([], $this->batches()['list'], '⛔ সুইচ বন্ধেও ব্যাচ দেখাল।');
    }

    public function test_a_scheduled_drug_needs_a_doctor_or_a_photo(): void
    {
        $this->pharmacy();
        $lines = [['product_id' => $this->product->id, 'qty' => '1', 'rate' => '10']];
        $rx = app(CounterRx::class);

        try {
            $rx->assertPrescribed($lines, Request::create('/', 'POST'));
            $this->fail('⛔ প্রেসক্রিপশন ছাড়া নিয়ন্ত্রিত ওষুধ গেল।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('rx', $e->errors());
            $this->assertStringContainsString($this->product->name(), $e->errors()['rx'][0]);
        }

        $rx->assertPrescribed($lines, Request::create('/', 'POST', ['rx' => ['doctor' => 'Dr. Karim']]));
        $rx->assertPrescribed($lines, Request::create('/', 'POST', [], [], ['rx_photo' => UploadedFile::fake()->image('rx.jpg')]));

        $this->product->forceFill(['rx_required' => false])->save();
        $rx->assertPrescribed($lines, Request::create('/', 'POST'));
        $this->addToAssertionCount(3);
    }

    public function test_the_rx_wall_sleeps_where_the_pharmacy_kind_is_off(): void
    {
        app(SettingsService::class)->set(CounterFeatures::key('batch_guard'), true);
        app(CounterRx::class)->assertPrescribed([['product_id' => $this->product->id]], Request::create('/', 'POST'));
        $this->addToAssertionCount(1);
    }
}
