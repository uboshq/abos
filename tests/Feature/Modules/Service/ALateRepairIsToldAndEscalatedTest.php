<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\Notification;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\JobWorkflow;
use App\Modules\Service\Services\SlaWatch;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * ⭐ ১৮ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৫: SLA-র আগে সতর্ক, পরে দেরির খবর, অনেক পরে ম্যানেজারকে।
 *
 * ⓘ যা ধরে: সময়ের আগে কিছু নয়; শেষের কাছে টেকনিশিয়ান সতর্ক; পেরোলে দেরির খবর; অনেক পরে ওপরে; প্রতিটা একবারই
 *   (দুইবার চালালেও); ধাপ বদলালে আবার শূন্য থেকে; সার্ভিস বন্ধে কিছুই নয়; কাজের পাতায় কী গেছে দেখা যায়।
 */
final class ALateRepairIsToldAndEscalatedTest extends TestCase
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

        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.stages', '');
        $settings->set('service.sla.in_repair', 24);
        $settings->set('service.sla.warn_minutes', 60);
        $settings->set('service.sla.escalate_after', 4);

        $this->mock(SmsOutboxService::class, function (MockInterface $m): void {
            $m->shouldReceive('hasPhone')->andReturn(true);
            $m->shouldReceive('queue')->andReturn(new SmsOutbox);
        });
    }

    public function test_warn_then_breach_then_escalate_each_once(): void
    {
        $job = $this->job();
        $start = $job->stage_since->copy();
        $watch = app(SlaWatch::class);

        $this->assertSame(['warned' => 0, 'breached' => 0, 'escalated' => 0], $watch->run($start->copy()->addHours(10)), 'সময়ের অনেক আগে কোনো খবর নয়।');

        $this->assertSame(1, $watch->run($start->copy()->addHours(23)->addMinutes(30))['warned']);
        $this->assertSame(0, $watch->run($start->copy()->addHours(23)->addMinutes(40))['warned'], '⛔ আগাম সতর্ক দুইবার গেল।');
        $this->assertSame(1, $this->sent('service.sla_warned'));
        $this->assertSame(SlaWatch::WARNED, (int) $job->fresh()->sla_alert);

        $this->assertSame(1, $watch->run($start->copy()->addHours(25))['breached']);
        $this->assertSame(0, $watch->run($start->copy()->addHours(26))['breached'], '⛔ দেরির খবর দুইবার গেল।');
        $this->assertSame(1, $this->sent('service.sla_breached'));

        $this->assertSame(1, $watch->run($start->copy()->addHours(28)->addMinute())['escalated']);
        $this->assertSame(0, $watch->run($start->copy()->addHours(40))['escalated'], '⛔ ম্যানেজারকে দুইবার জানানো হলো।');
        $this->assertSame(1, $this->sent('service.sla_escalated'));
        $this->assertSame(SlaWatch::ESCALATED, (int) $job->fresh()->sla_alert);
    }

    public function test_a_new_stage_starts_the_alerts_again(): void
    {
        $job = $this->job();
        app(SlaWatch::class)->run($job->stage_since->copy()->addHours(25));
        $this->assertSame(SlaWatch::BREACHED, (int) $job->fresh()->sla_alert);

        $this->actingAs($this->owner);
        app(JobWorkflow::class)->move($job->fresh(), JobCard::QC);
        $this->assertSame(0, (int) $job->fresh()->sla_alert, '⛔ নতুন ধাপে পুরনো ধাপের দেরির চিহ্ন রয়ে গেল।');
    }

    public function test_nothing_when_service_is_off(): void
    {
        $job = $this->job();
        app(SettingsService::class)->set('service.enabled', false);

        $this->assertSame(['warned' => 0, 'breached' => 0, 'escalated' => 0], app(SlaWatch::class)->run($job->stage_since->copy()->addHours(40)));
    }

    public function test_the_job_page_says_what_was_told(): void
    {
        $job = $this->job();
        app(SlaWatch::class)->run($job->stage_since->copy()->addHours(25));

        $this->actingAs($this->owner)->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-sla-alert', false);
    }

    public function test_the_command_runs(): void
    {
        $this->artisan('service:sla-due')->assertSuccessful();
    }

    private function sent(string $type): int
    {
        return Notification::query()->where('type', $type)->where('user_id', $this->owner->id)->count();
    }

    private function job(): JobCard
    {
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $this->owner->id, 'is_active' => true]);

        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-S-'.uniqid(), 'received_at' => now()->subDays(2),
            'intake_kind' => JobCard::OWN_REPAIR, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0',
            'stage_since' => Carbon::parse('2027-01-10 09:00'), 'technician_id' => $tech->id,
        ])->fresh();
    }
}
