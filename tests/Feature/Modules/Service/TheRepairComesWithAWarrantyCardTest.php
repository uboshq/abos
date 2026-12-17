<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteLine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১২৬ — মেরামতের ওয়ারেন্টি কার্ড ([[JobCardController::warrantyCard()]])।
 *
 * ⓘ যা ধরে: ফেরত না দেওয়া কাজে কার্ড নেই (404); ফেরত দেওয়া কাজে PDF আসে, বিলের অংশে কার্ডের লিংক; ট্র্যাক পাতা বলে
 *   ওয়ারেন্টি আছে, শেষ দিন পেরোলে বলে শেষ।
 */
final class TheRepairComesWithAWarrantyCardTest extends TestCase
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

    public function test_a_delivered_repair_prints_its_card_and_the_track_page_checks_it(): void
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-WRC-'.uniqid(), 'received_at' => now()->subDays(3),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::READY, 'customer_name' => 'Test', 'customer_phone' => '01700000126',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::LABOUR, 'description' => 'Screen fitting', 'qty' => '1',
            'unit_price' => '500', 'amount' => '500', 'line_no' => 1]);

        $this->get(route('service.job.warranty.print', ['job' => $job->id]))->assertNotFound();

        $job->forceFill(['status' => JobCard::DELIVERED, 'delivered_at' => now(), 'repair_warranty_to' => now()->addDays(30)])->save();
        $pdf = $this->get(route('service.job.warranty.print', ['job' => $job->id]))->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-warranty-print', false);

        $this->get($job->fresh()->trackUrl())->assertOk()->assertSee('data-track-warranty="on"', false);
        $job->forceFill(['repair_warranty_to' => now()->subDay()])->save();
        $this->get($job->fresh()->trackUrl())->assertOk()->assertSee('data-track-warranty="over"', false);
    }
}
