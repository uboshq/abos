<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\SalesInvoiceService;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\JobBilling;
use App\Modules\Service\Services\ServiceReports;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সার্ভিস S4/S5 — জব কার্ড থেকে কাউন্টারের বিল আর হাতে দেওয়া ([[JobBilling]])।
 *
 * ⓘ যা ধরে: বিলের লাইন (যন্ত্রাংশ মাল, মজুরি সেবা পণ্য), মেরামত হলে ফি মাফ, টাকা না নিয়ে হাতে দেওয়া নয়, একবারই বিল,
 *   ওয়ারেন্টির কাজে বিল নেই, আর বিলে মজুদ কমে কেবল যন্ত্রাংশের।
 */
final class AJobIsBilledAtTheCounterTest extends TestCase
{
    use RefreshDatabase;

    private Product $part;

    private Product $labour;

    private Product $fee;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->part = Product::query()->firstOrFail();
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        app(StockService::class)->move(product: $this->part, warehouse: $this->warehouse, sourceType: 'test_opening', sourceId: $this->part->id, floor: '20');

        $this->labour = $this->serviceProduct('SVC-LAB-T');
        $this->fee = $this->serviceProduct('SVC-DIAG-T');

        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.labour_code', 'SVC-LAB-T');
        $settings->set('service.diagnosis_code', 'SVC-DIAG-T');
        $settings->set('service.sms.on_progress', false);
        $settings->set('service.sms.feedback', false);
    }

    public function test_a_repaired_paid_job_bills_parts_as_goods_and_labour_as_service_and_waives_the_fee(): void
    {
        $job = $this->job(JobCard::OWN_PAID, JobCard::REPAIRED);
        $lines = app(JobBilling::class)->linesFor($job);

        $this->assertCount(2, $lines, 'যন্ত্রাংশ + মজুরি; মেরামত হলে রোগনির্ণয়ের ফি মাফ।');
        $this->assertSame($this->part->id, $lines[0]['product_id']);
        $this->assertSame($this->labour->id, $lines[1]['product_id']);
        $this->assertSame('1500.0000', app(JobBilling::class)->total($job));
    }

    public function test_a_declined_job_bills_only_the_diagnosis_fee(): void
    {
        $job = $this->job(JobCard::OWN_PAID, JobCard::DECLINED);
        $lines = app(JobBilling::class)->linesFor($job);

        $this->assertCount(1, $lines);
        $this->assertSame($this->fee->id, $lines[0]['product_id']);
    }

    public function test_the_device_waits_until_the_counter_has_the_money(): void
    {
        $job = $this->job(JobCard::OWN_PAID, JobCard::REPAIRED);
        $billing = app(JobBilling::class);

        $invoice = $billing->bill($job, $this->warehouse->id);
        $this->assertSame($invoice->id, $job->fresh()->sales_invoice_id);

        try {
            $billing->bill($job->fresh(), $this->warehouse->id);
            $this->fail('⛔ একই কাজের দ্বিতীয় বিল হয়ে গেল।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('bill', $e->errors());
        }

        try {
            $billing->deliver($job->fresh(), 'Rahim', null);
            $this->fail('⛔ টাকা না নিয়েই যন্ত্র হাতে দেওয়া গেল।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('deliver', $e->errors());
        }

        $floor = app(StockService::class)->floorQty($this->part, $this->warehouse);
        $paid = app(SalesInvoiceService::class)->confirm(app(PosService::class)->resume($invoice)->fresh(['lines.product']), '1500');
        $this->assertContains($paid->status, DocumentStatus::POSTED);
        $this->assertSame(0, bccomp(bcsub($floor, app(StockService::class)->floorQty($this->part, $this->warehouse), 4), '1', 4), 'যন্ত্রাংশ ১টা কমার কথা।');
        $this->assertSame(0, StockMovement::query()->where('product_id', $this->labour->id)->count(), '⛔ মজুরিতে মজুদ নড়েছে।');

        $done = $billing->deliver($job->fresh(), 'Rahim', null);
        $this->assertSame(JobCard::DELIVERED, $done->status);
        $this->assertNotNull($done->closed_at);
        $this->assertNotNull($done->repair_warranty_to, 'মেরামতের ওয়ারেন্টির দিন বসার কথা।');
    }

    /** ⭐ ফাঁক ৩৩ — প্রণোদনা: হাতে দেওয়া, বিল নিশ্চিত কাজের মজুরির সারি × % ; বিল না হলে মজুরি গোনা হয় না */
    public function test_the_incentive_counts_the_labour_of_paid_delivered_jobs(): void
    {
        app(SettingsService::class)->set('service.incentive_percent', 10);
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => auth()->id(), 'skills' => ['phone'], 'is_active' => true]);
        $job = $this->job(JobCard::OWN_PAID, JobCard::REPAIRED);
        $job->forceFill(['technician_id' => $tech->id])->save();
        $reports = app(ServiceReports::class);

        $row = $reports->technicians(now()->subDays(29), now()->endOfDay()->addDay())->first();
        $this->assertSame(0, bccomp((string) $row['labour'], '0', 2), '⛔ বিলের আগেই মজুরি গোনা হলো।');

        $billing = app(JobBilling::class);
        $invoice = $billing->bill($job->fresh(), $this->warehouse->id);
        app(SalesInvoiceService::class)->confirm(app(PosService::class)->resume($invoice)->fresh(['lines.product']), '1500');
        $billing->deliver($job->fresh(), 'Rahim', null);

        $row = $reports->technicians(now()->subDays(29), now()->endOfDay()->addDay())->first();
        $this->assertSame(0, bccomp((string) $row['labour'], '500', 2));
        $this->assertSame(0, bccomp((string) $row['incentive'], '50', 2));
    }

    public function test_a_warranty_job_has_no_bill(): void
    {
        $job = $this->job(JobCard::OWN_REPAIR, JobCard::REPAIRED);

        $this->assertSame([], app(JobBilling::class)->linesFor($job));
        $this->assertFalse(app(JobBilling::class)->needsBill($job));

        try {
            app(JobBilling::class)->bill($job, $this->warehouse->id);
            $this->fail('⛔ ওয়ারেন্টির কাজে গ্রাহকের বিল হলো।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('bill', $e->errors());
        }
    }

    public function test_a_warranty_job_with_parts_waits_for_them_to_be_booked(): void
    {
        $job = $this->job(JobCard::OWN_REPAIR, JobCard::REPAIRED);

        $this->expectException(ValidationException::class);
        app(JobBilling::class)->deliver($job, null, null);
    }

    private function job(string $kind, string $outcome): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(),
            'document_no' => 'JOB-T-'.uniqid(),
            'received_at' => now()->subDay(),
            'intake_kind' => $kind,
            'status' => JobCard::READY,
            'outcome' => $outcome,
            'customer_name' => 'Test',
            'customer_phone' => '01700000000',
            'device_type' => 'phone',
            'brand' => 'Test',
            'model' => 'T1',
            'problem' => 'screen',
            'diagnosis_fee' => '200',
            'stage_since' => now(),
        ]);

        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::PART, 'product_id' => $this->part->id,
            'description' => 'Display', 'qty' => '1', 'unit_price' => '1000', 'amount' => '1000', 'line_no' => 1]);
        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::LABOUR,
            'description' => 'Fitting', 'qty' => '1', 'unit_price' => '500', 'amount' => '500', 'line_no' => 2]);

        return $job->fresh();
    }

    private function serviceProduct(string $code): Product
    {
        $p = $this->part->replicate();
        $p->forceFill(['public_id' => null, 'code' => $code, 'barcode' => null, 'is_service' => true,
            'track_batch' => false, 'track_serial' => false, 'qc_required' => false])->save();

        return $p->fresh();
    }
}
