<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৮ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৮: কাজের পাতায় এই যন্ত্রের আগের আসা-যাওয়া (একই IMEI বা সিরিয়াল)।
 *
 * ⓘ যা ধরে: একই IMEI-র (প্রথম বা দ্বিতীয় ঘরে) বা একই সিরিয়ালের আগের কাজ দেখায়, নতুন আগে; অন্য যন্ত্রের কাজ বা নিজেকে নয়;
 *   কোনো কোড না থাকলে তালিকা খালি আর ঘরটাই আসে না।
 */
final class TheDeviceShowsItsEarlierVisitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('service.enabled', true);
    }

    public function test_the_same_imei_or_serial_brings_the_earlier_jobs_newest_first(): void
    {
        $first = $this->job(['imei1' => '356938035643809', 'received_at' => now()->subMonths(3), 'problem' => 'charging port loose']);
        $second = $this->job(['imei2' => '356938035643809', 'received_at' => now()->subMonth()]);
        $bySerial = $this->job(['serial_no' => 'SN-HIST-1', 'received_at' => now()->subWeeks(2)]);
        $other = $this->job(['imei1' => '490154203237518', 'received_at' => now()->subDays(5), 'customer_phone' => '01799555666']);
        $now = $this->job(['imei1' => '356938035643809', 'serial_no' => 'SN-HIST-1']);

        $this->assertSame([$bySerial->id, $second->id, $first->id], $now->earlierJobs()->pluck('id')->all(),
            '⛔ একই যন্ত্রের আগের কাজ (নতুন আগে) আসেনি, বা অন্য যন্ত্রের/নিজের কাজ ঢুকেছে।');
        $this->assertNotContains($other->id, $now->earlierJobs()->pluck('id')->all());

        $this->get(route('service.job.show', ['job' => $now->id]))->assertOk()
            ->assertSee('data-device-history', false)
            ->assertSee($first->document_no)->assertSee('charging port loose')
            ->assertDontSee($other->document_no);
    }

    public function test_the_repair_report_prints_only_for_a_ready_or_delivered_job(): void
    {
        $open = $this->job([]);
        $this->get(route('service.job.report', ['job' => $open->id]))->assertNotFound();
        $this->get(route('service.job.show', ['job' => $open->id]))->assertOk()->assertDontSee(__('service::field.print_report'));

        $ready = $this->job(['status' => JobCard::READY, 'outcome' => JobCard::REPAIRED, 'diagnosis' => 'charging IC replaced',
            'qc_checks' => ['charging' => 'ok'], 'repair_warranty_to' => now()->addMonths(3)]);
        $this->get(route('service.job.show', ['job' => $ready->id]))->assertOk()->assertSee(__('service::field.print_report'));
        $this->get(route('service.job.report', ['job' => $ready->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    /** ⭐ ফাঁক ৫৬ — কাজের ইতিহাসের ছাপা, যেকোনো ধাপে */
    public function test_the_job_history_prints(): void
    {
        $job = $this->job([]);
        app(\App\Modules\Service\Services\JobWorkflow::class)->move($job, JobCard::DIAGNOSING, 'inside note');
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee(__('service::field.print_history'));
        $this->get(route('service.job.history', ['job' => $job->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    /** ⭐ ফাঁক ২১ — একই ফোনের গ্রাহকের অন্য কাজ, অন্যের নয় */
    public function test_the_customer_s_other_jobs_by_phone(): void
    {
        $older = $this->job(['customer_phone' => '01799111222', 'model' => 'Old tablet', 'received_at' => now()->subMonths(2)]);
        $stranger = $this->job(['customer_phone' => '01799333444']);
        $now = $this->job(['customer_phone' => '01799111222']);

        $this->assertSame([$older->id], $now->customerJobs()->pluck('id')->all());
        $this->get(route('service.job.show', ['job' => $now->id]))->assertOk()
            ->assertSee('data-customer-job="'.$older->id.'"', false)->assertDontSee('data-customer-job="'.$stranger->id.'"', false);

        // ⭐ abos-64 (১৯ ডিসেম্বর) — একই ফোন অন্যভাবে লেখা (+880…) হলেও ধরে
        $written = $this->job(['customer_phone' => '+8801799111222']);
        $this->assertContains($written->id, $now->customerJobs()->pluck('id')->all());
    }

    /** ⛔ abos-64 (১৯ ডিসেম্বর) — খাতার গ্রাহকের ফোন খালি হলে সব ফোনহীন কাজ "এই গ্রাহকের" হয়ে যেত */
    public function test_a_ledger_customer_without_a_phone_does_not_pull_in_every_phoneless_job(): void
    {
        $customerId = (int) \App\Modules\Customer\Models\Customer::query()->value('id');
        $this->assertGreaterThan(0, $customerId);
        $phoneless = $this->job(['customer_phone' => '']);
        $mine = $this->job(['customer_phone' => '', 'customer_id' => $customerId]);
        $now = $this->job(['customer_phone' => '', 'customer_id' => $customerId]);

        $this->assertSame([$mine->id], $now->customerJobs()->pluck('id')->all());
        $this->assertNotContains($phoneless->id, $now->customerJobs()->pluck('id')->all());
    }

    public function test_a_device_without_codes_has_no_history(): void
    {
        $this->job([]);
        $now = $this->job([]);

        $this->assertTrue($now->earlierJobs()->isEmpty(), '⛔ IMEI/সিরিয়াল ছাড়া যন্ত্রে অন্য কাজ জুড়ে গেছে।');
        $this->get(route('service.job.show', ['job' => $now->id]))->assertOk()->assertDontSee('data-device-history', false);
    }

    /** @param array<string, mixed> $with */
    private function job(array $with): JobCard
    {
        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-H-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
