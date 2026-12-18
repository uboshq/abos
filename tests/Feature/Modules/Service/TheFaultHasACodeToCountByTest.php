<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\ServiceReports;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৮০ — রোগনির্ণয়ে ত্রুটির কোড আর কোড ধরে রিপোর্ট ([[JobCard::faultCodes()]], [[ServiceReports::faultCodes()]])।
 *
 * ⓘ যা ধরে: তালিকা থাকলে কোড ছাড়া বা তালিকার বাইরের কোডে প্রস্তাব নয়; ঠিক কোড কাজে বসে আর পাতায় দেখা যায়;
 *   তালিকা খালি হলে আগের মতো কোড ছাড়াই চলে; রিপোর্টে কোড ধরে কাজের সংখ্যা আর গড় ঘণ্টা; ভুল লাইন বাদ।
 */
final class TheFaultHasACodeToCountByTest extends TestCase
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

    public function test_the_list_reads_code_and_name_per_line_and_skips_bad_lines(): void
    {
        app(SettingsService::class)->set('service.fault_codes', "scr Broken screen\nBAT Battery, swollen\nbad! code here\nSCR again\nCHG");
        $this->assertSame(['SCR' => 'Broken screen', 'BAT' => 'Battery, swollen', 'CHG' => 'CHG'], JobCard::faultCodes());
    }

    public function test_the_quote_needs_a_code_from_the_list_when_there_is_one(): void
    {
        $job = $this->job(['status' => JobCard::DIAGNOSING]);
        $quote = ['diagnosis' => 'Screen cracked', 'diagnosis_fee' => '0'];
        $this->post(route('service.job.quote', ['job' => $job->id]), $quote)->assertSessionHasNoErrors();
        $this->assertNull($job->fresh()->fault_code, 'ⓘ তালিকা খালি — আগের মতো');

        app(SettingsService::class)->set('service.fault_codes', "SCR Broken screen\nBAT Battery");
        $job = $this->job(['status' => JobCard::DIAGNOSING]);
        $this->post(route('service.job.quote', ['job' => $job->id]), $quote)->assertSessionHasErrors('fault_code');
        $this->post(route('service.job.quote', ['job' => $job->id]), $quote + ['fault_code' => 'XYZ'])->assertSessionHasErrors('fault_code');
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-fault-code', false);
        $this->post(route('service.job.quote', ['job' => $job->id]), $quote + ['fault_code' => 'SCR'])->assertSessionHasNoErrors();
        $this->assertSame('SCR', $job->fresh()->fault_code);
        $this->assertSame('SCR · Broken screen', $job->fresh()->faultLabel());
    }

    public function test_the_report_counts_jobs_and_hours_by_code(): void
    {
        app(SettingsService::class)->set('service.fault_codes', "SCR Broken screen\nBAT Battery");
        $this->job(['status' => JobCard::DELIVERED, 'fault_code' => 'SCR', 'received_at' => now()->subHours(10), 'delivered_at' => now()->subHours(6)]);
        $this->job(['status' => JobCard::DELIVERED, 'fault_code' => 'SCR', 'received_at' => now()->subHours(8), 'delivered_at' => now()->subHours(2)]);
        $this->job(['status' => JobCard::DELIVERED, 'fault_code' => 'BAT', 'received_at' => now()->subHours(3), 'delivered_at' => now()->subHour()]);
        $this->job(['status' => JobCard::IN_REPAIR, 'fault_code' => 'BAT']);

        $rows = app(ServiceReports::class)->faultCodes(now()->subDay(), now()->addMinute());
        $this->assertSame(['SCR', 'BAT'], $rows->pluck('code')->all());
        $this->assertSame(2, $rows[0]['jobs']);
        $this->assertSame(5.0, $rows[0]['avg_hours']);
        $this->assertSame('Broken screen', $rows[0]['label']);
        $this->assertSame(1, $rows[1]['jobs'], 'ⓘ এখনো ফেরত না দেওয়া কাজ গোনা হয় না');
        $this->get(route('service.report.index'))->assertOk()->assertSee('data-fault-codes', false)->assertSee('Broken screen');
    }

    /** @param  array<string, mixed>  $extra */
    private function job(array $extra = []): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-F-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Test', 'customer_phone' => '01700000001',
            'device_type' => 'laptop', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            ...$extra,
        ])->fresh();
    }
}
