<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\JobWorkflow;
use App\Modules\Service\Services\SlaWatch;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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

    /** ⭐ ফাঁক ৫৩ — আটকে থাকলে ঘড়ি থামে: কোনো খবর যায় না, সময় বাকিও দেখায় না */
    public function test_a_held_job_does_not_run_late(): void
    {
        $job = $this->job();
        $start = $job->stage_since->copy();
        $this->actingAs($this->owner);
        Carbon::setTestNow($start->copy()->addHours(2));
        app(JobWorkflow::class)->hold($job, 'গ্রাহকের পাসকোড আসেনি');
        Carbon::setTestNow();

        $this->assertNull($job->fresh()->slaDue(), '⛔ আটকে থাকা কাজেও SLA-র শেষ সময় দেখাচ্ছে।');
        $this->assertSame(['warned' => 0, 'breached' => 0, 'escalated' => 0], app(SlaWatch::class)->run($start->copy()->addHours(40)),
            '⛔ গ্রাহকের অপেক্ষায় আটকে থাকা কাজে দেরির খবর গেল।');
    }

    /** ⭐ ফাঁক ৫৩ — ছাড়া পেলে আটকে থাকার সময়টুকু বাদ: ঘড়ি যেখানে থেমেছিল সেখান থেকে চলে */
    public function test_the_held_time_is_left_out_when_the_hold_ends(): void
    {
        $job = $this->job();
        $start = $job->stage_since->copy();
        $this->actingAs($this->owner);
        Carbon::setTestNow($start->copy()->addHours(2));
        app(JobWorkflow::class)->hold($job, 'যন্ত্রাংশ আসছে');
        Carbon::setTestNow($start->copy()->addHours(32));
        app(JobWorkflow::class)->hold($job->fresh(), null);
        Carbon::setTestNow();

        $fresh = $job->fresh();
        $this->assertNull($fresh->hold_since);
        $this->assertTrue($fresh->slaDue()->equalTo($start->copy()->addHours(30 + 24)),
            '⛔ আটকে থাকার ৩০ ঘণ্টা SLA-র ঘড়িতে গোনা হলো: '.$fresh->slaDue());
        $this->assertSame(0, app(SlaWatch::class)->run($start->copy()->addHours(40))['breached'], '⛔ ছাড়ার পরেই দেরি বলে দিল।');
    }

    /** ⭐ ফাঁক ৫৩ (abos-64) — আটকে থাকা কাজের ধাপ বদলালে আটকে থাকা শেষ, নতুন ধাপের ঘড়ি চলে */
    public function test_moving_a_held_job_on_starts_the_clock_again(): void
    {
        $job = $this->job();
        $this->actingAs($this->owner);
        app(JobWorkflow::class)->hold($job, 'যন্ত্রাংশ আসছে');
        app(JobWorkflow::class)->move($job->fresh(), JobCard::QC);

        $fresh = $job->fresh();
        $this->assertNull($fresh->hold_since, '⛔ ধাপ বদলের পরেও "আটকে আছে" থেকে গেল — SLA চিরকাল থেমে থাকত।');
        $this->assertNull($fresh->hold_reason);
    }

    /** ⭐ ফাঁক ৭৩ — চুক্তির কাজে চুক্তির ঘণ্টা: জমায় সাড়া দেওয়ার, পরে সারানোর; চুক্তিতে ঘণ্টা না থাকলে দোকানের ধাপের */
    public function test_a_contract_job_runs_on_the_contracts_hours(): void
    {
        $job = $this->job();
        $job->forceFill(['received_at' => Carbon::parse('2027-01-10 08:00')]);
        $job->contract_id = 999;
        $job->setRelation('contract', new \App\Modules\Service\Models\Contract(['sla_respond_hours' => 2, 'sla_fix_hours' => 8]));

        $this->assertTrue($job->slaDue()->equalTo(Carbon::parse('2027-01-10 16:00')), '⛔ চুক্তির সারানোর ঘণ্টা খাটেনি: '.$job->slaDue());
        $job->status = JobCard::RECEIVED;
        $this->assertTrue($job->slaDue()->equalTo(Carbon::parse('2027-01-10 10:00')), '⛔ চুক্তির সাড়া দেওয়ার ঘণ্টা খাটেনি।');

        $job->status = JobCard::IN_REPAIR;
        $job->setRelation('contract', new \App\Modules\Service\Models\Contract([]));
        $this->assertTrue($job->slaDue()->equalTo($job->stage_since->copy()->addHours(24)), '⛔ ঘণ্টাহীন চুক্তিতে দোকানের ধাপের সময় খাটেনি।');
    }

    /** ⭐ ফাঁক ৭৩ (abos-64) — আটকে থাকার সময় চুক্তির ঘড়িতেও যোগ হয় না: ছাড়া পেলে due ততটা পিছোয় */
    public function test_a_hold_pushes_the_contract_due_too(): void
    {
        $job = $this->job();
        $start = $job->stage_since->copy();
        $this->actingAs($this->owner);
        Carbon::setTestNow($start->copy()->addHours(1));
        app(JobWorkflow::class)->hold($job, 'যন্ত্রাংশ');
        Carbon::setTestNow($start->copy()->addHours(21));
        app(JobWorkflow::class)->hold($job->fresh(), null);
        Carbon::setTestNow();

        $fresh = $job->fresh();
        $this->assertSame(20 * 3600, (int) $fresh->held_seconds, '⛔ আটকে থাকার সময় জমেনি।');
        $fresh->forceFill(['received_at' => $start->copy()])->contract_id = 999;
        $fresh->setRelation('contract', new \App\Modules\Service\Models\Contract(['sla_fix_hours' => 24]));
        $this->assertTrue($fresh->slaDue()->equalTo($start->copy()->addHours(44)), '⛔ চুক্তির due আটকে থাকার সময়ে পিছোয়নি: '.$fresh->slaDue());
    }

    /** ⭐ ফাঁক ৮৭ — ভেতরের নোট: ধাপ বদলায় না, উল্লেখ করা জন খবর পান, চাবিহীন বা বাইরের লোক উল্লেখে আসেন না */
    public function test_a_note_mentions_a_colleague_and_tells_them(): void
    {
        $job = $this->job();
        $this->actingAs($this->owner);
        // ⓘ নিজের সহকর্মী — ডেমোর ওপর ভর নয় (Mac sv22)
        $other = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()]);
        $other->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        foreach (['service.view', 'service.job.view'] as $key) {
            \Spatie\Permission\Models\Permission::findOrCreate($key, 'web');
        }
        $other->givePermissionTo(['service.view', 'service.job.view']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->post(route('service.job.note', ['job' => $job->id]), ['note' => 'বোর্ড বদলাতে হবে', 'mentions' => [$other->id, 999999]])
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(JobCard::IN_REPAIR, $job->fresh()->status, '⛔ নোটে ধাপ বদলে গেল।');
        $event = $job->events()->latest('id')->first();
        $this->assertStringContainsString('@'.$other->name, (string) $event->note);
        $this->assertTrue(\App\Models\Notification::query()->where('type', 'service.job_note')->where('user_id', $other->id)->exists(), '⛔ উল্লেখ করা জন খবর পাননি।');
        $this->assertSame(1, \App\Models\Notification::query()->where('type', 'service.job_note')->count(), '⛔ অচেনা id-তেও খবর গেল।');
    }

    /** ⭐ ফাঁক ৯১ — খোলা ঘণ্টার ঘড়ি: রাত, সাপ্তাহিক বন্ধ আর ছুটি বাদ; সেটিং না থাকলে ২৪ ঘণ্টা */
    public function test_the_deadline_counts_only_open_hours(): void
    {
        $start = Carbon::parse('2027-01-07 19:00'); // ⓘ বৃহস্পতিবার
        $this->assertTrue(\App\Modules\Service\Support\OpenHours::add($start, 3)->equalTo(Carbon::parse('2027-01-07 22:00')));

        $s = app(\App\Core\Services\SettingsService::class);
        $s->set('service.hours.open', '10:00');
        $s->set('service.hours.close', '20:00');
        $s->set('service.hours.closed_days', 'fri');
        $s->set('service.hours.holidays', '2027-01-09');

        // ⓘ বৃহস্পতি ১ ঘণ্টা, শুক্র বন্ধ, শনি ছুটি, রবি ১০:০০ থেকে বাকি ২ ঘণ্টা
        $due = \App\Modules\Service\Support\OpenHours::add($start, 3);
        $this->assertTrue($due->equalTo(Carbon::parse('2027-01-10 12:00')), '⛔ বন্ধের সময়ও গোনা হলো: '.$due);
        $this->assertTrue(\App\Modules\Service\Support\OpenHours::add(Carbon::parse('2027-01-10 08:00'), 2)->equalTo(Carbon::parse('2027-01-10 12:00')), '⛔ খোলার আগের সময় গোনা হলো।');

        $job = $this->job();
        $this->assertTrue($job->slaDue()->equalTo(\App\Modules\Service\Support\OpenHours::add($job->stage_since, 24)), '⛔ কাজের সময়সীমা খোলা ঘণ্টা মানেনি।');

        // ⓘ রিভিউ (abos-64): বৃহস্পতি ১৯:০০ থেকে রবি ১১:০০ আটকে = খোলা সময়ে মাত্র ২ ঘণ্টা (বৃহ ১ + রবি ১)
        $this->assertSame(7200, \App\Modules\Service\Support\OpenHours::secondsBetween($start, Carbon::parse('2027-01-10 11:00')), '⛔ আটকে থাকার রাতও গোনা হলো।');
    }

    /** ⭐ ফাঁক ৫৩ — শুধু কারণ বদলালে ঘড়ি সরে না */
    public function test_changing_the_reason_keeps_the_clock_where_it_was(): void
    {
        $job = $this->job();
        $start = $job->stage_since->copy();
        $this->actingAs($this->owner);
        Carbon::setTestNow($start->copy()->addHours(2));
        app(JobWorkflow::class)->hold($job, 'ক');
        Carbon::setTestNow($start->copy()->addHours(5));
        app(JobWorkflow::class)->hold($job->fresh(), 'খ');
        Carbon::setTestNow();

        $this->assertTrue($job->fresh()->stage_since->equalTo($start), '⛔ কারণ বদলাতেই ধাপের শুরু সরে গেল।');
        $this->assertTrue($job->fresh()->hold_since->equalTo($start->copy()->addHours(2)));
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

    /** ⭐ ফাঁক ১০৭ — সহকারী: মূল টেকনিশিয়ান নন; নিজের ঘড়ি তাঁর নামের পালায় আর কাজের মোটে; ধাপ বদলালে থামে */
    public function test_a_helper_has_a_clock_of_their_own(): void
    {
        $job = $this->job();
        $this->actingAs($this->owner);
        // ⓘ নিজের দুজন টেকনিশিয়ান — ডেমোর ওপর ভর নয় (Mac sv21)
        $techs = collect([0, 1])->map(fn () => \App\Modules\Service\Models\Technician::query()->create([
            'branch_id' => CompanyContext::branchId(), 'user_id' => User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()])->id, 'is_active' => true]));
        $job->forceFill(['technician_id' => $techs[0]->id, 'status' => JobCard::IN_REPAIR])->save();
        $wf = app(JobWorkflow::class);

        try {
            $wf->helper($job, (int) $techs[0]->id, true);
            $this->fail('⛔ মূল টেকনিশিয়ান সহকারী হলেন।');
        } catch (\Illuminate\Validation\ValidationException) {
        }
        $this->post(route('service.job.helper', ['job' => $job->id]), ['technician_id' => $techs[1]->id, 'run' => 'add'])->assertSessionHasNoErrors();
        $helper = \App\Modules\Service\Models\JobHelper::query()->where('job_card_id', $job->id)->firstOrFail();
        $start = now();
        Carbon::setTestNow($start);
        $this->post(route('service.job.helper.clock', ['job' => $job->id, 'helper' => $helper->id]), ['run' => 'start'])->assertSessionHasNoErrors();
        Carbon::setTestNow($start->copy()->addMinutes(45));
        $wf->move($job->fresh(), JobCard::QC);
        Carbon::setTestNow();

        $this->assertNull($helper->fresh()->work_started_at, '⛔ ধাপ বদলেও সহকারীর ঘড়ি চলছে।');
        $this->assertSame(45, (int) \App\Modules\Service\Models\WorkSession::query()->where('job_card_id', $job->id)->where('technician_id', $techs[1]->id)->sum('minutes'));
        $this->assertGreaterThanOrEqual(45, (int) $job->fresh()->work_minutes);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-job-helpers', false)->assertSee($techs[1]->name());
    }

    /** ⓘ abos-64 (১০৭) — এই পরীক্ষার নিজের টেকনিশিয়ান (ডেমোর কারও চলা ঘড়ি যেন না বাধায়) */
    private function newTech(?int $branchId = null): Technician
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()]);

        return Technician::query()->create(['branch_id' => $branchId ?? CompanyContext::branchId(), 'user_id' => $user->id, 'is_active' => true]);
    }

    /** ⭐ abos-64 (১০৭ক) — মূল নিজের ঘড়ি থামালে সহকারীর ঘড়ি চলে; ধাপ বদলালে তবেই থামে */
    public function test_the_lead_stopping_their_clock_leaves_the_helper_working(): void
    {
        $job = $this->job();
        $helperTech = $this->newTech();
        $wf = app(JobWorkflow::class);
        $wf->helper($job, (int) $helperTech->id, true);
        $row = \App\Modules\Service\Models\JobHelper::query()->where('job_card_id', $job->id)->firstOrFail();
        $wf->clock($job, true);
        $wf->helperClock($job, $row, true);

        $wf->clock($job, false);
        $this->assertNull($job->fresh()->work_started_at);
        $this->assertNotNull($row->fresh()->work_started_at, '⛔ মূলের নিজের থামায় সহকারীর ঘড়িও থামল।');

        $wf->move($job->fresh(), JobCard::QC);
        $this->assertNull($row->fresh()->work_started_at, '⛔ ধাপ বদলেও সহকারীর ঘড়ি চলছে।');
    }

    /** ⭐ abos-64 (১০৭খ) — সহকারীকে মূল করলে তাঁর সহকারীর সারি থেমে মোছে (দুই ঘড়ি নয়) */
    public function test_a_helper_made_lead_is_no_longer_a_helper(): void
    {
        $job = $this->job();
        $helperTech = $this->newTech();
        $wf = app(JobWorkflow::class);
        $wf->helper($job, (int) $helperTech->id, true);
        $row = \App\Modules\Service\Models\JobHelper::query()->where('job_card_id', $job->id)->firstOrFail();
        $start = now();
        Carbon::setTestNow($start);
        $wf->helperClock($job, $row, true);
        Carbon::setTestNow($start->copy()->addMinutes(20));
        $wf->assign($job->fresh(), $helperTech);
        Carbon::setTestNow();

        $this->assertSame((int) $helperTech->id, (int) $job->fresh()->technician_id);
        $this->assertFalse(\App\Modules\Service\Models\JobHelper::query()->where('job_card_id', $job->id)->where('technician_id', $helperTech->id)->exists(), '⛔ মূল হয়েও সহকারীর সারি রয়ে গেল।');
        $this->assertSame(20, (int) \App\Modules\Service\Models\WorkSession::query()->where('job_card_id', $job->id)->where('technician_id', $helperTech->id)->sum('minutes'), '⛔ সহকারী থাকাকালীন মিনিট হারাল।');
    }

    /** ⭐ abos-64 (১০৭গ) — একজনের একসাথে একটাই চলা ঘড়ি, মূল আর সহকারী মিলিয়ে, সব কাজ জুড়ে */
    public function test_one_technician_runs_one_clock_at_a_time(): void
    {
        $first = $this->job();
        $tech = $this->newTech();
        $second = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-S-'.uniqid(), 'received_at' => now()->subDays(2),
            'intake_kind' => JobCard::OWN_REPAIR, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T2', 'problem' => 'screen', 'diagnosis_fee' => '0',
            'stage_since' => Carbon::parse('2027-01-10 09:00'), 'technician_id' => $tech->id,
        ]);
        $wf = app(JobWorkflow::class);
        $wf->helper($first, (int) $tech->id, true);
        $row = \App\Modules\Service\Models\JobHelper::query()->where('job_card_id', $first->id)->firstOrFail();

        $wf->clock($second->fresh(), true); // নিজের মূল কাজের ঘড়ি
        try {
            $wf->helperClock($first, $row, true);
            $this->fail('⛔ মূল কাজের ঘড়ি চলার সময় সহকারীর ঘড়িও চালু হলো।');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('clock', $e->errors());
        }
        $this->assertNull($row->fresh()->work_started_at);

        $wf->clock($second->fresh(), false);
        $wf->helperClock($first, $row, true);
        try {
            $wf->clock($second->fresh(), true);
            $this->fail('⛔ সহকারীর ঘড়ি চলার সময় মূল কাজের ঘড়িও চালু হলো।');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('clock', $e->errors());
        }
        $this->assertNull($second->fresh()->work_started_at);
    }

    /** ⭐ abos-64 (১০৭ঘ) — অন্য শাখার টেকনিশিয়ান সহকারী হন না; সব শাখার (শাখা নেই) জন হন */
    public function test_a_helper_comes_from_the_jobs_own_branch(): void
    {
        $job = $this->job();
        $away = (int) \App\Models\Branch::query()->create(['company_id' => CompanyContext::id(), 'code' => 'SV-HLP', 'name_en' => 'Away', 'is_active' => true])->id;
        $stranger = $this->newTech($away);
        $wf = app(JobWorkflow::class);

        try {
            $wf->helper($job, (int) $stranger->id, true);
            $this->fail('⛔ অন্য শাખার টেকনিশিয়ান সহকারী হলেন।');
        } catch (\Illuminate\Validation\ValidationException) {
        }
        $this->assertFalse(\App\Modules\Service\Models\JobHelper::query()->where('job_card_id', $job->id)->exists());

        $roaming = $this->newTech();
        $roaming->forceFill(['branch_id' => null])->save();
        $wf->helper($job, (int) $roaming->id, true);
        $this->assertTrue(\App\Modules\Service\Models\JobHelper::query()->where('job_card_id', $job->id)->where('technician_id', $roaming->id)->exists());
    }
}
