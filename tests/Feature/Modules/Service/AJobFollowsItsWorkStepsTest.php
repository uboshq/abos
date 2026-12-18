<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobStep;
use App\Modules\Service\Models\JobSublet;
use App\Modules\Service\Services\JobWorkflow;
use App\Modules\Service\Services\ServiceInsights;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১৭১–১৭৩ — কাজের ধাপ ([[JobSteps]]), ধাপের ছাঁচ, বাইরের মেরামতকারীর রিপোর্ট ([[ServiceInsights::sublets()]])।
 *
 * ⓘ যা ধরে: ধাপ যোগ আর টিক, একই নাম দুবার নয়; খোলা ধাপে "মেরামত হয়েছে" নয়; ছাঁচ থেকে কেবল নতুনগুলো;
 *   অন্য জবের ধাপ এই জবের ঠিকানায় টিক হয় না; মেরামতকারী নাম বড়-ছোট হাতের অক্ষর মিলিয়ে এক সারিতে, খরচ আর দেরি ঠিক।
 */
final class AJobFollowsItsWorkStepsTest extends TestCase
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

    private function job(string $status = JobCard::IN_REPAIR): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-ST-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01700000171',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'S1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    public function test_steps_are_added_ticked_and_hold_back_a_repaired_job(): void
    {
        $job = $this->job();
        $this->post(route('service.job.step', ['job' => $job->id]), ['title' => 'Replace screen'])->assertSessionHasNoErrors();
        $this->post(route('service.job.step', ['job' => $job->id]), ['title' => 'replace SCREEN'])->assertSessionHasErrors('title');
        $step = JobStep::query()->where('job_card_id', $job->id)->firstOrFail();
        $this->assertNull($step->done_at);

        try {
            app(JobWorkflow::class)->move($job, JobCard::READY);
            $this->fail('⛔ খোলা ধাপ রেখে কাজ "মেরামত হয়েছে" হলো।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('to', $e->errors());
        }

        $this->post(route('service.job.step.toggle', ['job' => $job->id, 'step' => $step->id]))->assertSessionHasNoErrors();
        $this->assertNotNull($step->fresh()->done_at);
        $this->assertSame(0, \App\Modules\Service\Services\JobSteps::openCount((int) $job->id));

        $other = $this->job();
        $this->post(route('service.job.step.toggle', ['job' => $other->id, 'step' => $step->id]))->assertNotFound();

        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('Replace screen');
    }

    public function test_the_template_adds_only_the_steps_not_there_yet(): void
    {
        app(SettingsService::class)->set('service.steps.phone', "Open the back\nReplace screen\nOpen the back\nSeal and test");
        $job = $this->job();
        $this->post(route('service.job.step', ['job' => $job->id]), ['title' => 'Replace screen'])->assertSessionHasNoErrors();
        $this->post(route('service.job.step.template', ['job' => $job->id]))->assertSessionHasNoErrors();

        $this->assertSame(['Replace screen', 'Open the back', 'Seal and test'],
            JobStep::query()->where('job_card_id', $job->id)->orderBy('position')->pluck('title')->all());

        $ready = $this->job(JobCard::READY);
        $this->post(route('service.job.step', ['job' => $ready->id]), ['title' => 'Late step'])->assertSessionHasErrors('title');
    }

    public function test_outside_repairers_are_measured_by_name(): void
    {
        $job = $this->job();
        $rows = [
            ['ABC Board Lab', '1000', now()->subDays(10), now()->subDays(6), now()->subDays(4)],   // late: back after the promised day
            ['abc board lab', '500', now()->subDays(5), now()->addDays(2), null],                  // still out, not late
            ['Xyz Repair', '300', now()->subDays(8), now()->subDays(3), null],                    // still out and late
        ];
        foreach ($rows as [$name, $cost, $sent, $expected, $back]) {
            JobSublet::query()->create(['job_card_id' => $job->id, 'vendor_name' => $name, 'work' => 'board', 'cost' => $cost,
                'expected_on' => $expected->toDateString(), 'sent_at' => $sent, 'returned_at' => $back]);
        }

        $report = app(ServiceInsights::class)->sublets(now()->subDays(30), now())->keyBy(fn ($r) => mb_strtolower($r['vendor']));
        $this->assertSame(2, $report['abc board lab']['sent'], '⛔ একই মেরামতকারী দুই সারিতে।');
        $this->assertSame(0, bccomp('1500', $report['abc board lab']['cost'], 4));
        $this->assertSame(1, $report['abc board lab']['late']);
        $this->assertSame(1, $report['abc board lab']['out']);
        $this->assertSame(1, $report['xyz repair']['late']);

        $this->get(route('service.report.insights'))->assertOk()->assertSee('Xyz Repair');
    }
}
