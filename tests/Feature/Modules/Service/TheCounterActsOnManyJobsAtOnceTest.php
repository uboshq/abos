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
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৮২ — তালিকা থেকে অনেক কাজে একসাথে: টেকনিশিয়ান, ধাপ, ট্যাগ ([[JobBulkController]])।
 *
 * ⓘ যা ধরে: তালিকায় টিক-বাক্স আর ফর্ম; নিয়মে আটকানো কাজ বাদ যায় আর কারণসহ লেখা থাকে, বাকিগুলো হয়;
 *   ধাপ বদল প্রতিটার নিজের নিয়মে; ট্যাগ এক PDF-এ; টেকনিশিয়ান না বেছে "দিন" চাপলে ফর্মের ভুল।
 */
final class TheCounterActsOnManyJobsAtOnceTest extends TestCase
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
        $settings->set('service.sms.on_progress', false);
    }

    public function test_many_jobs_go_to_one_technician_and_a_closed_one_is_skipped(): void
    {
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $this->owner->id, 'is_active' => true]);
        $a = $this->job([]);
        $b = $this->job([]);
        $closed = $this->job(['status' => JobCard::DELIVERED, 'delivered_at' => now()]);

        $this->get(route('service.job.index'))->assertOk()->assertSee('data-job-bulk', false)->assertSee('form="job-bulk"', false);
        $this->post(route('service.job.bulk'), ['do' => 'assign', 'ids' => [$a->id]])->assertSessionHasErrors('technician_id');

        $this->from(route('service.job.index'))->post(route('service.job.bulk'), ['do' => 'assign', 'technician_id' => $tech->id, 'ids' => [$a->id, $b->id, $closed->id]])
            ->assertRedirect(route('service.job.index'))->assertSessionHas('bulk_skipped', fn (array $lines) => count($lines) === 1 && str_starts_with($lines[0], $closed->document_no));
        $this->assertSame($tech->id, (int) $a->fresh()->technician_id);
        $this->assertSame($tech->id, (int) $b->fresh()->technician_id);
        $this->assertNull($closed->fresh()->technician_id);
    }

    public function test_many_jobs_move_by_their_own_rules(): void
    {
        $a = $this->job([]);
        $b = $this->job([]);
        $to = collect(app(JobWorkflow::class)->nextFor($a))->reject(fn ($s) => in_array($s, [JobCard::READY, JobCard::DELIVERED, JobCard::CANCELLED], true))->first();
        $this->assertNotNull($to);

        $this->from(route('service.job.index'))->post(route('service.job.bulk'), ['do' => 'move', 'to' => $to, 'ids' => [$a->id, $b->id]])
            ->assertSessionHasNoErrors()->assertSessionMissing('bulk_skipped');
        $this->assertSame($to, $a->fresh()->status);
        $this->assertSame($to, $b->fresh()->status);
    }

    /** ⭐ abos-64 — অন্য শাখার টেকনিশিয়ান বাদ; বাতিলে কারণ লাগে */
    public function test_another_branch_technician_is_skipped_and_cancel_needs_a_note(): void
    {
        $other = \App\Models\Branch::query()->where('company_id', CompanyContext::id())->whereKeyNot(CompanyContext::branchId())->first()
            ?? \App\Models\Branch::query()->create(['company_id' => CompanyContext::id(), 'code' => 'B2X', 'name' => 'Second']);
        $tech = Technician::query()->create(['branch_id' => $other->id, 'user_id' => $this->owner->id, 'is_active' => true]);
        $a = $this->job([]);
        $this->from(route('service.job.index'))->post(route('service.job.bulk'), ['do' => 'assign', 'technician_id' => $tech->id, 'ids' => [$a->id]])
            ->assertSessionHas('bulk_skipped');
        $this->assertNull($a->fresh()->technician_id);

        $this->post(route('service.job.bulk'), ['do' => 'move', 'to' => JobCard::CANCELLED, 'ids' => [$a->id]])->assertSessionHasErrors('note');
    }

    public function test_the_tags_come_in_one_pdf(): void
    {
        $a = $this->job([]);
        $b = $this->job([]);
        $this->post(route('service.job.bulk'), ['do' => 'tags', 'ids' => [$a->id, $b->id]])->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    /** @param  array<string, mixed>  $with */
    private function job(array $with): JobCard
    {
        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-B-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Test', 'customer_phone' => '01700000003',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
