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
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ ১৮ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৪: মেরামতের পরের পরীক্ষা ছাড়া "প্রস্তুত (মেরামত হয়েছে)" নয়।
 *
 * ⓘ যা ধরে: তালিকা না দিলে আটকায়; কোনো ঘরে সমস্যা থাকলে আটকায়; সব ঠিক থাকলে যায় আর কে-কখন লেখা থাকে;
 *   "মেরামত সম্ভব নয়"-তে পরীক্ষা লাগে না; সেটিং বন্ধে আটকায় না; পাতায় পরীক্ষার ঘর আসে।
 */
final class TheRepairIsTestedBeforeItGoesBackTest extends TestCase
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
        $settings->set('service.sms.stages', '');

    }

    public function test_no_test_no_ready(): void
    {
        $this->expectException(ValidationException::class);
        app(JobWorkflow::class)->move($this->job(), JobCard::READY, null, JobCard::REPAIRED);
    }

    public function test_a_fault_keeps_it_on_the_bench(): void
    {
        $job = $this->job();
        try {
            app(JobWorkflow::class)->move($job, JobCard::READY, null, JobCard::REPAIRED, $this->checks(['camera' => 'fault']));
            $this->fail('⛔ ক্যামেরায় সমস্যা, অথচ "মেরামত হয়েছে" বলে প্রস্তুত হলো।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('qc_checks', $e->errors());
        }
        $this->assertSame(JobCard::QC, $job->fresh()->status);
    }

    public function test_a_passed_test_is_kept_with_who_and_when(): void
    {
        $job = app(JobWorkflow::class)->move($this->job(), JobCard::READY, null, JobCard::REPAIRED, $this->checks(['network' => 'untested']));

        $this->assertSame(JobCard::READY, $job->status);
        $this->assertSame('ok', $job->fresh()->qc_checks['power']);
        $this->assertSame('untested', $job->fresh()->qc_checks['network']);
        $this->assertNotNull($job->fresh()->qc_at);
        $this->assertSame(auth()->id(), (int) $job->fresh()->qc_by);

        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-qc-done', false);
    }

    public function test_unrepairable_and_setting_off_need_no_test(): void
    {
        $job = app(JobWorkflow::class)->move($this->job(), JobCard::READY, null, JobCard::UNREPAIRABLE);
        $this->assertSame(JobCard::READY, $job->status);

        app(SettingsService::class)->set('service.qc.checklist', false);
        $job = app(JobWorkflow::class)->move($this->job(), JobCard::READY, null, JobCard::REPAIRED);
        $this->assertSame(JobCard::READY, $job->status);
    }

    public function test_the_job_page_asks_for_the_test(): void
    {
        $this->get(route('service.job.show', ['job' => $this->job()->id]))->assertOk()->assertSee('data-qc-checks', false);
    }

    /**
     * @param  array<string, string>  $over
     * @return array<string, string>
     */
    private function checks(array $over = []): array
    {
        return array_merge(array_fill_keys(JobCard::PRE_CHECKS, 'ok'), $over);
    }

    /** ⭐ ফাঁক ৪৪ — ঘড়ির পরীক্ষায় ক্যামেরা-নেটওয়ার্ক লাগে না; সেটিং দিয়ে ধরন ধরে তালিকা বদলায় */
    public function test_the_list_follows_the_kind_of_device(): void
    {
        $watch = $this->job('watch');
        $this->assertSame(['power', 'display', 'touch', 'charging', 'buttons'], $watch->checksFor());
        $done = app(JobWorkflow::class)->move($watch, JobCard::READY, null, JobCard::REPAIRED,
            array_fill_keys(['power', 'display', 'touch', 'charging', 'buttons'], 'ok'));
        $this->assertSame(JobCard::READY, $done->status);
        $this->assertArrayNotHasKey('camera', (array) $done->qc_checks);

        app(SettingsService::class)->set('service.qc.checks.phone', 'power, display, nonsense');
        $this->assertSame(['power', 'display'], $this->job()->checksFor());
        app(SettingsService::class)->set('service.qc.checks.phone', 'nonsense');
        $this->assertSame(JobCard::PRE_CHECKS, $this->job()->checksFor(), '⛔ খালি তালিকায় পরীক্ষা ছাড়াই পাস হয়ে যেত।');
    }

    private function job(string $type = 'phone'): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-Q-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::QC, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => $type, 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'quote_version' => 1, 'consent_state' => 'approved', 'consent_version' => 1,
        ])->fresh();
    }
}
