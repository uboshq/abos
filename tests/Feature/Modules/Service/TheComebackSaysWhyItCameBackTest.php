<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobWorkflow;
use App\Modules\Service\Services\ServiceReports;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৭৪ — আমাদের মেরামতের পরে ফেরত আসা কাজের কারণ ([[JobCard::COMEBACK_REASONS]], [[ServiceReports::comebackReasons()]])।
 *
 * ⓘ যা ধরে: কারণ না লিখে "প্রস্তুত" নয়; কাজের পাতা থেকে কারণ রাখা যায় (অচেনা কারণ ফেরত); সাধারণ কাজে কারণ লাগে না;
 *   রিপোর্টে কারণ ধরে আর আগের মেরামতের টেকনিশিয়ান ধরে গোনা।
 */
final class TheComebackSaysWhyItCameBackTest extends TestCase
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

    public function test_a_comeback_needs_its_reason_before_ready(): void
    {
        $first = $this->job(['status' => JobCard::DELIVERED, 'outcome' => JobCard::REPAIRED, 'delivered_at' => now()->subDays(5)]);
        $back = $this->job(['rework_of_id' => $first->id, 'intake_kind' => JobCard::OWN_REPAIR]);

        try {
            app(JobWorkflow::class)->move($back, JobCard::READY, 'cannot fix', JobCard::UNREPAIRABLE);
            $this->fail('⛔ কারণ ছাড়াই ফেরত আসা কাজ "প্রস্তুত" হলো।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('comeback_reason', $e->errors());
        }

        $this->get(route('service.job.show', ['job' => $back->id]))->assertOk()->assertSee('data-comeback-reason', false);
        $this->post(route('service.job.comeback_reason', ['job' => $back->id]), ['comeback_reason' => 'bad'])->assertSessionHasErrors('comeback_reason');
        $this->post(route('service.job.comeback_reason', ['job' => $back->id]), ['comeback_reason' => 'same_part'])->assertSessionHasNoErrors();
        $this->assertSame('same_part', $back->fresh()->comeback_reason);

        app(JobWorkflow::class)->move($back->fresh(), JobCard::READY, 'cannot fix', JobCard::UNREPAIRABLE);
        $this->assertSame(JobCard::READY, $back->fresh()->status);
    }

    /** ⭐ CRM রিভিউ — গ্রাহকের "না"-তেও (READY-তে যায়) কারণ ছাড়া নয় */
    public function test_a_comeback_declined_by_the_customer_still_needs_its_reason(): void
    {
        $first = $this->job(['status' => JobCard::DELIVERED, 'outcome' => JobCard::REPAIRED, 'delivered_at' => now()->subDays(5)]);
        $back = $this->job(['rework_of_id' => $first->id, 'status' => JobCard::AWAITING_CONSENT]);
        try {
            app(JobWorkflow::class)->consent($back, false, 'phone', null);
            $this->fail('⛔ কারণ ছাড়াই "না"-তে ফেরত আসা কাজ প্রস্তুত হলো।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('comeback_reason', $e->errors());
        }
        $this->assertSame(JobCard::AWAITING_CONSENT, $back->fresh()->status);

        $back->forceFill(['comeback_reason' => 'new_fault'])->save();
        app(JobWorkflow::class)->consent($back->fresh(), false, 'phone', null);
        $this->assertSame(JobCard::READY, $back->fresh()->status);
    }

    public function test_an_ordinary_job_needs_no_reason(): void
    {
        $job = $this->job([]);
        app(JobWorkflow::class)->move($job, JobCard::READY, 'cannot fix', JobCard::UNREPAIRABLE);
        $this->assertSame(JobCard::READY, $job->fresh()->status);
    }

    public function test_the_report_counts_reasons(): void
    {
        $first = $this->job(['status' => JobCard::DELIVERED, 'outcome' => JobCard::REPAIRED, 'delivered_at' => now()->subDays(5)]);
        $this->job(['rework_of_id' => $first->id, 'comeback_reason' => 'workmanship']);
        $this->job(['rework_of_id' => $first->id, 'comeback_reason' => 'workmanship']);
        $this->job(['rework_of_id' => $first->id]);

        $out = app(ServiceReports::class)->comebackReasons(now()->subDay(), now()->addDay());
        $this->assertSame(['reason' => 'workmanship', 'total' => 2], $out['reasons']->first());
        $this->assertSame(3, $out['technicians']->sum('total'));
        $this->get(route('service.report.index'))->assertOk()->assertSee('data-comeback-reasons', false);
    }

    /** @param array<string, mixed> $with */
    private function job(array $with): JobCard
    {
        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-C-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01700000003',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
