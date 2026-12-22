<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobWorkflow;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৫১: গ্রাহকের জন্য কোটেশনের ছাপা পাতা ([[JobCardController::quote()]]).
 *
 * ⓘ যা ধরে: কোটেশন না থাকলে 404; থাকলে PDF; পাতায় সারি, মোট আর মেয়াদ।
 */
final class TheCustomerTakesTheQuoteOnPaperTest extends TestCase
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
        $settings->set('service.quote_valid_days', 7);
    }

    public function test_no_quote_no_paper_then_the_paper_carries_the_lines_total_and_days(): void
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-QP-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => '01711222666',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
        $this->get(route('service.job.quote.print', ['job' => $job->id]))->assertNotFound();

        $job = app(JobWorkflow::class)->quote($job, 'Screen broken', '200', [
            ['kind' => 'labour', 'description' => 'Screen fitting', 'qty' => '1', 'unit_price' => '800'],
        ])->fresh();
        $this->get(route('service.job.quote.print', ['job' => $job->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee(route('service.job.quote.print', ['job' => $job->id]), false);

        $html = view('service::print.quote', [
            'job' => $job->load(['branch', 'lines']), 'company' => Company::query()->find(CompanyContext::id()),
            'paper' => (object) ['isThermal' => true], 'validUntil' => app(JobWorkflow::class)->quoteValidUntil($job),
        ])->render();
        $this->assertStringContainsString('Screen fitting', $html);
        $this->assertStringContainsString('1,000.00', $html);
        $this->assertStringContainsString(now()->addDays(7)->format('d/m/Y'), $html);

        // ⛔ বাতিল কাজের কোটেশন চালু প্রস্তাবের মতো ছাপা হয় না, পাতায় ছাপার পথও থাকে না (ACancelledPaperLooksValidTest)
        $job->forceFill(['status' => JobCard::CANCELLED])->save();
        $this->get(route('service.job.quote.print', ['job' => $job->id]))->assertNotFound();
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertDontSee(route('service.job.quote.print', ['job' => $job->id]), false);
    }
}
