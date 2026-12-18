<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobEvent;
use App\Modules\Service\Models\Technician;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৩৮: কাজ অন্য শাখার ওয়ার্কশপে ([[JobWorkflow::transfer()]])।
 *
 * ⓘ যা ধরে: কারণ ছাড়া নয়; পাঠালে শাখা বদলায়, টেকনিশিয়ান আর খাতার গ্রাহক খোলে, ইতিহাসে লেখা; দাম বলার পরে নয়; অন্য কোম্পানির শাখায় নয়।
 */
final class AJobGoesToTheOtherWorkshopTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $away;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $owner->forceFill(['view_all_branches' => true])->save();
        $this->actingAs($owner);
        app(SettingsService::class)->set('service.enabled', true);
        app(SettingsService::class)->set('service.sms.on_progress', false);
        $this->away = (int) Branch::query()->create(['company_id' => $this->company->id, 'code' => 'SV-WSHOP', 'name_en' => 'Big workshop', 'is_active' => true])->id;
    }

    public function test_the_job_moves_with_a_reason_and_lets_go_of_branch_ties(): void
    {
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(),
            'user_id' => User::factory()->create(['current_company_id' => $this->company->id])->id, 'is_active' => true]);
        $job = $this->job(JobCard::DIAGNOSING, $tech->id);

        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-job-transfer', false);
        $this->post(route('service.job.transfer', ['job' => $job->id]), ['branch_id' => $this->away])->assertSessionHasErrors('transfer_reason');

        $this->post(route('service.job.transfer', ['job' => $job->id]), ['branch_id' => $this->away, 'transfer_reason' => 'Board repair needs the big bench'])
            ->assertSessionHasNoErrors()->assertRedirect(route('service.job.index'));

        $moved = JobCard::query()->withoutGlobalScopes()->findOrFail($job->id);
        $this->assertSame($this->away, (int) $moved->branch_id);
        $this->assertNull($moved->technician_id);
        $this->assertNull($moved->customer_id);
        $this->assertTrue(JobEvent::query()->where('job_card_id', $job->id)->where('note', 'like', '%Big workshop%')->exists());
    }

    /** ⭐ abos-64 — গ্রাহক SMS-এ আর অবস্থার পাতায় জানেন কোন শাখা থেকে নেবেন; লোনার খোলা থাকলে পাঠানো নয় */
    public function test_the_customer_hears_where_to_collect_and_an_open_loaner_holds_it(): void
    {
        app(SettingsService::class)->set('service.sms.on_progress', true);
        \App\Models\SmsGatewayPhone::query()->create(['company_id' => $this->company->id, 'name' => 'Office phone', 'token_hash' => hash('sha256', 'svc-transfer'),
            'daily_limit' => 500, 'is_active' => true]);
        $before = (int) \App\Models\SmsOutbox::query()->max('id');
        $job = $this->job(JobCard::RECEIVED);

        app(\App\Modules\Service\Services\JobWorkflow::class)->transfer($job, $this->away, 'big bench');
        $this->assertStringContainsString('Big workshop', (string) \App\Models\SmsOutbox::query()->where('id', '>', $before)->latest('id')->value('body'));
        $this->get(JobCard::query()->withoutGlobalScopes()->findOrFail($job->id)->trackUrl())->assertOk()->assertSee('data-track-branch', false)->assertSee('Big workshop');

        $held = $this->job(JobCard::RECEIVED);
        $home = (int) $held->branch_id; // ⓘ অবস্থার পাতা খোলায় চলতি শাখা বদলায় (sv22) — কাজের নিজের শাখা ধরে তুলনা
        $loaner = \App\Modules\Service\Models\Loaner::query()->create(['branch_id' => CompanyContext::branchId(), 'name' => 'Spare phone', 'status' => 'out']);
        \App\Modules\Service\Models\LoanerIssue::query()->create(['loaner_id' => $loaner->id, 'job_card_id' => $held->id, 'issued_at' => now()]);
        $this->post(route('service.job.transfer', ['job' => $held->id]), ['branch_id' => $this->away, 'transfer_reason' => 'big bench'])
            ->assertSessionHasErrors('branch_id');
        $this->assertSame($home, (int) JobCard::query()->withoutGlobalScopes()->findOrFail($held->id)->branch_id);
    }

    public function test_not_after_pricing_and_not_to_a_strange_branch(): void
    {
        $priced = $this->job(JobCard::AWAITING_CONSENT);
        $this->post(route('service.job.transfer', ['job' => $priced->id]), ['branch_id' => $this->away, 'transfer_reason' => 'late idea'])
            ->assertSessionHasErrors('branch_id');

        $other = Company::query()->whereKeyNot($this->company->id)->value('id');
        $strange = Branch::query()->create(['company_id' => $other ?? $this->company->id, 'code' => 'SV-ELSE', 'name_en' => 'Else', 'is_active' => $other !== null]);
        $job = $this->job(JobCard::RECEIVED);
        $this->post(route('service.job.transfer', ['job' => $job->id]), ['branch_id' => $strange->id, 'transfer_reason' => 'wrong place'])
            ->assertSessionHasErrors('branch_id');
        $this->assertSame((int) CompanyContext::branchId(), (int) $job->fresh()->branch_id);
    }

    private function job(string $status, ?int $technicianId = null): JobCard
    {
        $customerId = \App\Modules\Customer\Models\Customer::query()->value('id');

        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-W-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01711333111',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'board', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'technician_id' => $technicianId, 'customer_id' => $customerId,
        ])->fresh();
    }
}
