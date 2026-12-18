<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১১৪ — বদলি যন্ত্র: কেবল খোলা ওয়ারেন্টির কাজে ফর্ম দেখায়; টাকার কাজে, অচেনা কোডে, সিরিয়ালের পণ্যে
 *    সিরিয়াল ছাড়া, আর ওয়ারেন্টির কারণ-কোড না থাকলে ফেরায় — কিছুই মজুদ থেকে বেরোয় না।
 */
final class AGoodUnitGoesHomeWhileTheBadOneWaitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
    }

    public function test_the_exchange_is_only_for_an_open_warranty_job_and_refuses_bad_input(): void
    {
        $warehouse = (int) Warehouse::query()->value('id');
        $product = Product::query()->get()->first(fn (Product $p) => ! $p->isService());
        $this->assertNotNull($product);
        $paid = $this->job(JobCard::OWN_PAID);
        $warranty = $this->job(JobCard::OWN_REPAIR);

        $this->get(route('service.job.show', ['job' => $warranty->id]))->assertOk()->assertSee('data-exchange-form', false);
        $this->get(route('service.job.show', ['job' => $paid->id]))->assertOk()->assertDontSee('data-exchange-form', false);

        $form = ['exchange_product' => $product->code, 'warehouse_id' => $warehouse];
        // ⓘ sv23: টাকার কাজে দরজাই বন্ধ — নীতি ([[JobCardPolicy::exchange()]]) ৪০৩ দেয়, ফর্মের ভুল নয়
        $this->post(route('service.job.exchange', ['job' => $paid->id]), $form)->assertForbidden();
        $this->post(route('service.job.exchange', ['job' => $warranty->id]), ['exchange_product' => 'NO-SUCH-CODE', 'warehouse_id' => $warehouse])
            ->assertSessionHasErrors('exchange_product');

        $product->forceFill(['track_serial' => true])->save();
        $this->post(route('service.job.exchange', ['job' => $warranty->id]), $form)->assertSessionHasErrors('exchange_serial');

        app(SettingsService::class)->set('service.warranty_reason', '');
        $this->post(route('service.job.exchange', ['job' => $warranty->id]), $form + ['exchange_serial' => 'X1'])->assertSessionHasErrors('exchange_product');
        $this->assertNull($warranty->fresh()->exchange_at);
    }

    /** ⓘ CO/abos-64 — আসল বের হওয়া: খরচসহ মজুদ (৩ × ১,২০০) আর ওয়ারেন্টির কারণ-কোড; খরচ কাজে, সিরিয়াল কাজের নামে */
    public function test_the_unit_leaves_stock_at_its_cost_and_the_serial_goes_out_against_the_job(): void
    {
        $warehouse = Warehouse::query()->firstOrFail();
        $product = Product::query()->create(['code' => 'EXU-'.mb_substr(md5(microtime()), 0, 6), 'name_en' => 'Exchange phone',
            'name_bn' => 'বদলি ফোন', 'unit_id' => \App\Modules\MasterData\Models\Unit::query()->where('code', 'PCS')->firstOrFail()->id,
            'is_active' => true, 'track_serial' => true]);
        app(\App\Modules\Inventory\Services\StockService::class)->move(product: $product, warehouse: $warehouse, sourceType: 'test_receipt', sourceId: 1, floor: '3');
        app(\App\Modules\Inventory\Services\CostLayerService::class)->receive(product: $product, qty: '3', unitCost: '1200', sourceType: 'test_receipt', sourceId: 1, date: now()->subDay());
        app(\App\Modules\Inventory\Services\SerialNumberService::class)->receive($product, ['EXU-SN-1', 'EXU-SN-2'], ['warehouse_id' => $warehouse->id]);
        \App\Modules\MasterData\Models\ReasonCode::query()->create(['code' => 'WRN-EX', 'name_en' => 'Warranty', 'name_bn' => 'ওয়ারেন্টি',
            'context' => \App\Modules\MasterData\Models\ReasonCode::STOCK_ISSUE, 'returns_to_stock' => false, 'is_active' => true]);
        app(SettingsService::class)->set('service.warranty_reason', 'WRN-EX');

        $job = $this->job(JobCard::OWN_REPAIR);
        $job->forceFill(['warranty_to' => now()->addMonths(5)->toDateString()])->save();
        $this->post(route('service.job.exchange', ['job' => $job->id]), ['exchange_product' => $product->code, 'exchange_serial' => 'EXU-SN-2', 'warehouse_id' => $warehouse->id])
            ->assertSessionHasNoErrors();

        $job->refresh();
        $this->assertNotNull($job->exchange_at);
        $this->assertSame('EXU-SN-2', $job->exchange_serial);
        $this->assertSame(0, bccomp((string) $job->parts_issue_cost, '1200', 2));
        $this->assertSame(0, bccomp(app(\App\Modules\Inventory\Services\StockService::class)->floorQty($product, $warehouse), '2', 4));
        $piece = \App\Modules\Inventory\Models\SerialNumber::query()->numbered('EXU-SN-2')->firstOrFail();
        $this->assertSame(\App\Modules\Inventory\Models\SerialNumber::SOLD, $piece->status);
        $this->assertSame((int) $job->id, (int) $piece->out_source_id);
        $this->assertSame($job->warranty_to->toDateString(), $piece->warranty_to?->toDateString());

        // ⓘ একবারই
        $this->post(route('service.job.exchange', ['job' => $job->id]), ['exchange_product' => $product->code, 'exchange_serial' => 'EXU-SN-1', 'warehouse_id' => $warehouse->id])
            ->assertSessionHasErrors('exchange_product');
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-exchanged', false);
    }

    private function job(string $kind): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-X-'.uniqid(), 'received_at' => now(),
            'intake_kind' => $kind, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => '01700000001',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'dead', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
