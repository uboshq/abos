<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\JobWorkflow;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪৬ — চার-চোখের QC ([[JobWorkflow::repairers()]])।
 *
 * ⓘ যা ধরে: সেটিং বন্ধে মেরামতকারী নিজে পাস দেন; চালু হলে তিনি পারেন না (qc_checks-এ কারণ), অন্য কেউ পারেন, আর qc_by তিনিই।
 */
final class ASecondPairOfEyesPassesTheRepairTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.stages', '');
        $settings->set('service.sms.on_progress', false);
    }

    private function job(int $technicianId): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-4E-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::QC, 'customer_name' => 'Test', 'customer_phone' => '01700000146',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'quote_version' => 1, 'consent_state' => 'approved', 'consent_version' => 1, 'technician_id' => $technicianId,
        ])->fresh();
    }

    /** @return array<string, string> */
    private function ok(JobCard $job): array
    {
        return array_fill_keys($job->checksFor(), 'ok');
    }

    public function test_the_one_who_repaired_cannot_pass_their_own_qc(): void
    {
        $tech = Technician::query()->create(['user_id' => $this->owner->id, 'skills' => [], 'is_active' => true]);
        $other = User::query()->whereKeyNot($this->owner->id)->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->firstOrFail();

        $free = $this->job($tech->id);
        $this->assertSame(JobCard::READY, app(JobWorkflow::class)->move($free, JobCard::READY, null, JobCard::REPAIRED, $this->ok($free))->status);

        app(SettingsService::class)->set('service.qc.second_person', true);
        $job = $this->job($tech->id);
        $this->assertSame([$this->owner->id], JobWorkflow::repairers($job));
        try {
            app(JobWorkflow::class)->move($job, JobCard::READY, null, JobCard::REPAIRED, $this->ok($job));
            $this->fail('⛔ মেরামতকারী নিজেই QC পাস দিলেন।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('qc_checks', $e->errors());
        }
        $this->assertSame(JobCard::QC, $job->fresh()->status);

        $this->actingAs($other);
        $done = app(JobWorkflow::class)->move($job->fresh(), JobCard::READY, null, JobCard::REPAIRED, $this->ok($job));
        $this->assertSame(JobCard::READY, $done->status);
        $this->assertSame($other->id, (int) $done->fresh()->qc_by);
    }
}
