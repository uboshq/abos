<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Services\JobParts;
use App\Modules\Service\Services\JobWorkflow;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১২৮ — অলস কাজের ধরা মাল তাকে ফেরে ([[JobParts::releaseIdle()]])।
 *
 * ⓘ যা ধরে: সেটিং ০ হলে কিছুই নয়; ৭ দিনে — ১০ দিন আটকে থাকা কাজের মাল ফেরে (খালি মজুদ বাড়ে, চিহ্ন বসে, দ্বিতীয়বার কিছু নয়),
 *   ২ দিন আটকে থাকা কাজের নয়; আটক ছাড়লে মাল আবার ধরা হয়, চিহ্ন মোছে; কনসোলের কমান্ড চলে।
 */
final class IdlePartsGoBackOnTheShelfTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.stages', '');
        $settings->set('service.sms.on_progress', false);
        $settings->set('service.quote_signature', false);
        $settings->set('service.parts.reserve', true);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->where('track_batch', false)->where('track_serial', false)->where('is_service', false)->where('is_active', true)->orderBy('id')->firstOrFail();
        app(StockService::class)->move(product: $this->product, warehouse: $this->warehouse, sourceType: StockService::ADJUSTMENT,
            sourceId: (int) $this->product->id, floor: '5');
    }

    private function approved(): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => $this->warehouse->branch_id ?? CompanyContext::branchId(), 'document_no' => 'JOB-IDL-'.uniqid(), 'received_at' => now()->subDays(12),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::AWAITING_CONSENT, 'customer_name' => 'Test', 'customer_phone' => '01700000128',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'quote_version' => 1, 'quote_total' => '1500', 'diagnosis' => 'Broken screen',
        ]);
        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::PART, 'product_id' => $this->product->id, 'description' => 'Part',
            'qty' => '1', 'unit_price' => '1500', 'amount' => '1500', 'line_no' => 1]);
        app(JobWorkflow::class)->consent($job->fresh(), true, 'phone', null);
        app(JobWorkflow::class)->hold($job->fresh(), 'Customer away');

        return $job->fresh();
    }

    private function held(JobCard $job): string
    {
        return (string) (app(JobParts::class)->held($job)[(int) $this->product->id] ?? '0');
    }

    public function test_parts_of_a_job_that_sat_too_long_go_back_and_come_again(): void
    {
        $old = $this->approved();
        $new = $this->approved();
        $this->assertSame(0, bccomp($this->held($old), '1', 4), 'দৃশ্যটাই বানানো যায়নি — মাল ধরা হয়নি।');
        $old->forceFill(['hold_since' => now()->subDays(10)])->save();
        $new->forceFill(['hold_since' => now()->subDays(2)])->save();
        $parts = app(JobParts::class);

        $this->assertSame(0, $parts->releaseIdle(), 'ⓘ ০ = বন্ধ');

        app(SettingsService::class)->set('service.parts.reserve_days', 7);
        $free = app(StockService::class)->availableQty($this->product->fresh(), $this->warehouse);
        $this->assertSame(1, $parts->releaseIdle());
        $this->assertSame(0, bccomp($this->held($old), '0', 4));
        $this->assertSame(0, bccomp($this->held($new), '1', 4));
        $this->assertNotNull($old->fresh()->parts_released_at);
        $this->assertSame(0, bccomp(app(StockService::class)->availableQty($this->product->fresh(), $this->warehouse), bcadd($free, '1', 4), 4));
        $this->assertSame(0, $parts->releaseIdle(), 'ⓘ দ্বিতীয়বার কিছু নয়');
        $this->get(route('service.job.show', ['job' => $old->id]))->assertOk()->assertSee('data-parts-released', false);

        app(JobWorkflow::class)->hold($old->fresh(), null);
        $this->assertSame(0, bccomp($this->held($old), '1', 4));
        $this->assertNull($old->fresh()->parts_released_at);

        $this->artisan('service:parts-idle')->assertSuccessful();
    }
}
