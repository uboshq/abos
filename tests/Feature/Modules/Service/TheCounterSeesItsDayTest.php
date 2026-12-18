<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobEvent;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Models\WorkSession;
use App\Modules\Service\Services\JobWorkflow;
use App\Modules\Service\Services\ServiceInsights;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ষষ্ঠ তালিকা — কাজের পর্দা: ফাঁক ১৮৬ কাউন্টারের "আজ" পর্দা, ১৮৭ হাতবদলের টীকা, ১৮৮ ঘড়ি থামানোর কারণ।
 */
final class TheCounterSeesItsDayTest extends TestCase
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

    private function job(string $status = JobCard::IN_REPAIR, array $with = []): JobCard
    {
        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-TD-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Today '.uniqid(), 'customer_phone' => '01700000186',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    private function tech(User $user): Technician
    {
        return Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $user->id, 'is_active' => true]);
    }

    public function test_the_today_screen_shows_late_due_and_ready_jobs(): void
    {
        $late = $this->job(JobCard::IN_REPAIR, ['promised_on' => now()->subDays(2)->toDateString()]);
        $due = $this->job(JobCard::DIAGNOSING, ['promised_on' => now()->toDateString()]);
        $ready = $this->job(JobCard::READY);
        $later = $this->job(JobCard::IN_REPAIR, ['promised_on' => now()->addDays(3)->toDateString()]);

        $page = $this->get(route('service.today'))->assertOk();
        $page->assertSee('data-today-job="'.$late->id.'"', false)->assertSee('data-today-job="'.$due->id.'"', false)
            ->assertSee('data-today-job="'.$ready->id.'"', false)->assertDontSee('data-today-job="'.$later->id.'"', false);
    }

    public function test_a_handoff_note_goes_with_the_job_and_can_be_required(): void
    {
        $first = $this->tech($this->owner);
        $otherUser = User::query()->whereKeyNot($this->owner->id)->firstOrFail();
        $second = $this->tech($otherUser);
        $job = $this->job(JobCard::IN_REPAIR, ['technician_id' => $first->id]);

        app(SettingsService::class)->set('service.handoff_note_required', true);
        $this->post(route('service.job.assign', ['job' => $job->id]), ['technician_id' => $second->id])->assertSessionHasErrors('handoff_note');
        $this->assertSame((int) $first->id, (int) $job->fresh()->technician_id);

        $this->post(route('service.job.assign', ['job' => $job->id]), ['technician_id' => $second->id, 'handoff_note' => 'Screen fitted, test the touch'])
            ->assertSessionHasNoErrors();
        $this->assertSame((int) $second->id, (int) $job->fresh()->technician_id);
        $this->assertTrue(JobEvent::query()->where('job_card_id', $job->id)->where('note', 'like', '%Screen fitted, test the touch%')->exists());
    }

    public function test_a_stopped_clock_keeps_its_reason(): void
    {
        $tech = $this->tech($this->owner);
        $job = $this->job(JobCard::IN_REPAIR, ['technician_id' => $tech->id]);
        $this->post(route('service.job.clock', ['job' => $job->id]), ['run' => 'start'])->assertSessionHasNoErrors();
        $this->post(route('service.job.clock', ['job' => $job->id]), ['run' => 'stop', 'stop_reason' => 'nap'])->assertSessionHasErrors('stop_reason');
        $this->post(route('service.job.clock', ['job' => $job->id]), ['run' => 'stop', 'stop_reason' => 'waiting_parts'])->assertSessionHasNoErrors();

        $this->assertSame('waiting_parts', WorkSession::query()->where('job_card_id', $job->id)->latest('id')->value('stop_reason'));
        $row = app(ServiceInsights::class)->clockStops(now()->subDay(), now()->addMinute())->firstWhere('reason', 'waiting_parts');
        $this->assertSame(1, $row['count']);
        $this->get(route('service.report.insights'))->assertOk()->assertSee('data-stop-reason="waiting_parts"', false);

        // ⓘ ধাপ বদলে থামা ঘড়িতে কারণ খালি — আগের মতো
        app(JobWorkflow::class)->clock($job->fresh(), true);
        app(JobWorkflow::class)->move($job->fresh(), JobCard::AWAITING_PARTS);
        $this->assertNull(WorkSession::query()->where('job_card_id', $job->id)->latest('id')->value('stop_reason'));
    }

    /** ⭐ ফাঁক ১৮৯ — নজরে রাখা জবের ধাপ বদলালে নজরদার খবর পান, যিনি বদলালেন তিনি নন */
    public function test_a_watcher_hears_when_the_job_moves(): void
    {
        $job = $this->job(JobCard::IN_REPAIR);
        $other = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()]);
        $other->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        foreach (['service.view', 'service.job.view'] as $key) {
            \Spatie\Permission\Models\Permission::findOrCreate($key, 'web');
        }
        $other->givePermissionTo(['service.view', 'service.job.view']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($other)->post(route('service.job.watch', ['job' => $job->id]))->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('service.job.watch', ['job' => $job->id]))->assertSessionHasNoErrors();
        $this->assertSame(2, \App\Modules\Service\Models\JobWatcher::query()->where('job_card_id', $job->id)->count());

        app(JobWorkflow::class)->move($job->fresh(), JobCard::AWAITING_PARTS);
        $this->assertTrue(\App\Models\Notification::query()->where('type', 'service.job_watched')->where('user_id', $other->id)->exists(), '⛔ নজরদার খবর পেলেন না।');
        $this->assertFalse(\App\Models\Notification::query()->where('type', 'service.job_watched')->where('user_id', $this->owner->id)->exists(), '⛔ নিজের বদলের খবর নিজে পেলেন।');

        $this->post(route('service.job.watch', ['job' => $job->id]))->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Modules\Service\Models\JobWatcher::query()->where('job_card_id', $job->id)->count(), '⛔ দ্বিতীয় চাপে নজর ছাড়া হলো না।');
    }

    /** ⭐ ফাঁক ১৯০, ১৯১ — এই যন্ত্রের নতুন কাজের ফর্ম ভরা আসে; যন্ত্রাংশ তোলার তালিকা খোলে */
    public function test_a_new_job_for_the_same_device_and_the_pick_list(): void
    {
        $old = $this->job(JobCard::DELIVERED, ['brand' => 'Samsung', 'model' => 'A55', 'serial_no' => 'SN190190']);
        $this->assertSame(['name' => $old->customer_name, 'phone' => '01700000186', 'device_type' => 'phone', 'brand' => 'Samsung', 'model' => 'A55', 'code' => 'SN190190'],
            $old->againQuery());
        $this->get(route('service.job.show', ['job' => $old->id]))->assertOk()->assertSee('data-job-again', false);
        $this->get(route('service.job.create', $old->againQuery()))->assertOk()->assertSee($old->customer_name)->assertSee('A55');

        $this->get(route('service.picklist'))->assertOk()->assertSee('data-picklist', false);
    }
}
