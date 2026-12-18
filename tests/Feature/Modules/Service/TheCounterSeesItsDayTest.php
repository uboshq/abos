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
        // ⓘ টাকার কাজ — যন্ত্রাংশের অপেক্ষায় যেতে গ্রাহকের সম্মতি লাগে
        $job = $this->job(JobCard::IN_REPAIR, ['technician_id' => $tech->id, 'consent_state' => 'approved', 'consent_version' => 1, 'quote_version' => 1]);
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
        $job = $this->job(JobCard::IN_REPAIR, ['consent_state' => 'approved', 'consent_version' => 1, 'quote_version' => 1]);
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

        // ⓘ CO: জব দেখার নাগালের বাইরের নজরদার (চাবি নেই) খবর পান না
        $outsider = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()]);
        $outsider->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        \App\Modules\Service\Models\JobWatcher::query()->create(['job_card_id' => $job->id, 'user_id' => $outsider->id]);

        app(JobWorkflow::class)->move($job->fresh(), JobCard::AWAITING_PARTS);
        $this->assertTrue(\App\Models\Notification::query()->where('type', 'service.job_watched')->where('user_id', $other->id)->exists(), '⛔ নজরদার খবর পেলেন না।');
        $this->assertFalse(\App\Models\Notification::query()->where('type', 'service.job_watched')->where('user_id', $outsider->id)->exists(), '⛔ জব দেখতে পারেন না এমন নজরদার খবর পেলেন।');
        $this->assertFalse(\App\Models\Notification::query()->where('type', 'service.job_watched')->where('user_id', $this->owner->id)->exists(), '⛔ নিজের বদলের খবর নিজে পেলেন।');

        $this->post(route('service.job.watch', ['job' => $job->id]))->assertSessionHasNoErrors();
        $this->assertSame(2, \App\Modules\Service\Models\JobWatcher::query()->where('job_card_id', $job->id)->count(), '⛔ দ্বিতীয় চাপে নজর ছাড়া হলো না।');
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

    /** ⭐ ফাঁক ১৯১ (CO) — ধরা মালের সারি দেখায়: গুদাম, যন্ত্রাংশ, পরিমাণ, জব; অন্য শাখার জব হেডারে এই শাখা বাছলে নয় */
    public function test_the_pick_list_shows_held_parts_of_this_branch_only(): void
    {
        $part = \App\Modules\Inventory\Models\Product::query()->create(['code' => 'PK191-'.mb_substr(md5(microtime()), 0, 6), 'name_en' => 'Pick screen 191',
            'name_bn' => 'Pick screen 191', 'unit_id' => \App\Modules\MasterData\Models\Unit::query()->where('code', 'PCS')->firstOrFail()->id, 'is_active' => true]);
        $job = $this->job(JobCard::IN_REPAIR);
        $store = app(\App\Modules\Service\Services\JobParts::class)->warehouseFor($job);
        $this->assertNotNull($store);
        app(\App\Modules\Inventory\Services\StockService::class)->move(product: $part, warehouse: $store, sourceType: 'test_opening', sourceId: 191, floor: '5', date: now());
        \App\Modules\Service\Models\QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => \App\Modules\Service\Models\QuoteLine::PART, 'product_id' => $part->id,
            'description' => 'Pick screen 191', 'qty' => '2', 'unit_price' => '100', 'amount' => '200', 'line_no' => 1]);
        $this->assertSame([], app(\App\Modules\Service\Services\JobParts::class)->reserve($job->fresh()));

        $away = \App\Models\Branch::query()->create(['company_id' => CompanyContext::id(), 'code' => 'SV-191', 'name_en' => 'Away 191', 'is_active' => true]);
        $far = $this->job(JobCard::IN_REPAIR, ['branch_id' => $away->id]);
        app(\App\Modules\Inventory\Services\StockService::class)->move(product: $part, warehouse: $store, sourceType: \App\Modules\Service\Services\JobParts::SOURCE,
            sourceId: (int) $far->id, reserved: '1', date: now(), documentNo: $far->document_no);

        $this->owner->forceFill(['view_all_branches' => false, 'current_branch_id' => CompanyContext::branchId()])->save();
        $this->actingAs($this->owner->fresh());
        app(\App\Core\Services\DataScope::class)->forget();

        $this->get(route('service.picklist'))->assertOk()
            ->assertSee('data-pick-row="'.$job->id.'-'.$part->id.'"', false)->assertSee('Pick screen 191')->assertSee('2.00')
            ->assertDontSee('data-pick-row="'.$far->id.'-'.$part->id.'"', false);
    }

    /** ⭐ ফাঁক ১৯২ — এক চাপে পরের খালি কাজ নিজের হাতে */
    public function test_the_next_free_job_is_taken_in_one_tap(): void
    {
        app(SettingsService::class)->set('service.self_take', true);
        $tech = $this->tech($this->owner);
        $free = $this->job(JobCard::RECEIVED, ['express' => true]);

        $this->assertNotNull($free->id);
        // ⓘ ডেমোতে আরও খালি কাজ থাকতে পারে — যেটা প্রথম, সেটাই এই টেকনিশিয়ানের হাতে যায়
        $this->post(route('service.my.next'))->assertRedirect();
        $this->assertSame(1, JobCard::query()->where('technician_id', $tech->id)->count(), '⛔ এক চাপে ঠিক একটা কাজ নেওয়া হলো না।');

        app(SettingsService::class)->set('service.self_take', false);
        $this->post(route('service.my.next'))->assertForbidden();
    }

    /** ⭐ ফাঁক ১৯৩ — কথার দিন পেরোলে একবার দেরির খবর; নতুন দিন পেরোলে আবার; সেটিং বন্ধে নয় */
    public function test_a_late_job_tells_the_customer_once_per_promise(): void
    {
        $job = $this->job(JobCard::IN_REPAIR, ['promised_on' => now()->subDay()->toDateString()]);
        $late = app(\App\Modules\Service\Services\LateNotice::class);
        $this->assertSame(0, $late->run(), '⛔ সেটিং বন্ধে দেরির খবর গেল।');

        app(SettingsService::class)->set('service.sms.on_late', true);
        $this->assertGreaterThanOrEqual(1, $late->run());
        $this->assertNotNull($job->fresh()->late_noticed_at);
        $this->assertSame(0, $late->run(), '⛔ একই কথার দিনে দুবার খবর।');

        $job->fresh()->forceFill(['promised_on' => now()->addDay()->toDateString()])->save();
        $this->travel(3)->days();
        $this->assertGreaterThanOrEqual(1, $late->run(), '⛔ নতুন কথার দিন পেরোলেও খবর গেল না।');

        $ready = $this->job(JobCard::READY, ['promised_on' => now()->subDays(2)->toDateString()]);
        $late->run();
        $this->assertNull($ready->fresh()->late_noticed_at, '⛔ প্রস্তুত কাজে দেরির খবর।');
    }

    /** ⭐ ফাঁক ১৯৪ — টেকনিশিয়ানের "ফোন করুন" কাউন্টারের আজকের তালিকায় */
    public function test_the_technician_asks_the_counter_to_call(): void
    {
        $job = $this->job(JobCard::IN_REPAIR);
        $this->post(route('service.my.call', ['job' => $job->id]), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('service.my.call', ['job' => $job->id]), ['reason' => 'Is the data backed up?'])->assertSessionHasNoErrors();

        $this->assertTrue(\App\Modules\Service\Models\JobContact::query()->where('job_card_id', $job->id)->where('outcome', 'call_back')->exists());
        $this->get(route('service.today'))->assertOk()->assertSee('data-today-call="'.$job->id.'"', false)->assertSee('Is the data backed up?');
    }

    /** ⭐ ফাঁক ১৯৫ — আটকের শেষ দিনে কাজ নিজে ছাড়া পায়; ভুল দিন বা কারণ ছাড়া দিন নয় */
    public function test_a_hold_ends_on_its_day(): void
    {
        $tech = $this->tech($this->owner);
        $job = $this->job(JobCard::IN_REPAIR, ['technician_id' => $tech->id]);
        $this->post(route('service.job.hold', ['job' => $job->id]), ['hold_reason' => 'Customer will decide', 'hold_until' => now()->toDateString()])
            ->assertSessionHasErrors('hold_until');
        $this->post(route('service.job.hold', ['job' => $job->id]), ['hold_reason' => '', 'hold_until' => now()->addDays(2)->toDateString()])
            ->assertSessionHasErrors('hold_until');
        $this->post(route('service.job.hold', ['job' => $job->id]), ['hold_reason' => 'Customer will decide', 'hold_until' => now()->addDays(2)->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($job->fresh()->hold_since);

        $this->assertSame(0, app(JobWorkflow::class)->resumeHolds(), '⛔ দিনের আগে ছাড়া পেল।');
        $this->travel(2)->days();
        $this->assertGreaterThanOrEqual(1, app(JobWorkflow::class)->resumeHolds());
        $fresh = $job->fresh();
        $this->assertNull($fresh->hold_since);
        $this->assertNull($fresh->hold_until);
        $this->assertTrue(JobEvent::query()->where('job_card_id', $job->id)->where('note', 'like', '%Customer will decide%')->exists());
    }

    /** ⭐ ফাঁক ১৯৬, ১৯৭ — মানক সময় পেরোলে লাল; বোর্ডের কার্ড থেকেই পরের ধাপ (প্রস্তুত/বাতিল সেখানে নয়) */
    public function test_standard_time_and_the_board_quick_move(): void
    {
        $job = $this->job(JobCard::IN_REPAIR, ['work_minutes' => 50]);
        $this->assertNull($job->standardTime());
        \App\Modules\Service\Models\QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => \App\Modules\Service\Models\QuoteLine::LABOUR,
            'description' => 'Screen change', 'qty' => '1', 'unit_price' => '500', 'amount' => '500', 'line_no' => 1, 'std_minutes' => 45]);
        $this->assertSame(['std' => 45, 'done' => 50, 'over' => true], $job->fresh()->standardTime());
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-std-time="over"', false);

        $diag = $this->job(JobCard::DIAGNOSING, ['intake_kind' => JobCard::OWN_REPAIR]);
        $this->get(route('service.board'))->assertOk()->assertSee('data-quick-move="'.$diag->id.'"', false);
        $this->post(route('service.job.move', ['job' => $diag->id]), ['to' => JobCard::IN_REPAIR, 'from' => 'board'])->assertRedirect(route('service.board'));
        $this->assertSame(JobCard::IN_REPAIR, $diag->fresh()->status);
    }

    /** ⭐ ফাঁক ১৯৮ — প্রস্তুত খবর আবার: কেবল প্রস্তুত কাজে, যোগাযোগের খাতায় লেখা, ৬ ঘণ্টার আগে দ্বিতীয়বার নয় */
    public function test_the_ready_message_can_be_sent_again_but_not_too_often(): void
    {
        $open = $this->job(JobCard::IN_REPAIR);
        $this->post(route('service.job.resend_ready', ['job' => $open->id]))->assertSessionHasErrors('resend');

        $job = $this->job(JobCard::READY, ['outcome' => JobCard::REPAIRED]);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-resend-ready', false);
        if (! app(\App\Core\Services\SmsOutboxService::class)->hasPhone()) {
            $this->post(route('service.job.resend_ready', ['job' => $job->id]))->assertSessionHasErrors('resend');
            $this->assertNull($job->fresh()->ready_resent_at, '⛔ SMS নেই, তবু পাঠানো লেখা হলো।');

            return;
        }
        $this->post(route('service.job.resend_ready', ['job' => $job->id]))->assertSessionHasNoErrors();
        $this->assertNotNull($job->fresh()->ready_resent_at);
        $this->assertTrue(\App\Modules\Service\Models\JobContact::query()->where('job_card_id', $job->id)->where('channel', 'sms')->exists());
        $this->post(route('service.job.resend_ready', ['job' => $job->id]))->assertSessionHasErrors('resend');
        $this->travel(JobWorkflow::READY_RESEND_HOURS + 1)->hours();
        $this->post(route('service.job.resend_ready', ['job' => $job->id]))->assertSessionHasNoErrors();
    }

    /** ⭐ ফাঁক ১৯৯ — সেটিং চালু থাকলে ছবি ছাড়া হাতে দেওয়া নয়; ছবি কাজের পাতায় */
    public function test_a_handover_photo_can_be_required(): void
    {
        app(SettingsService::class)->set('service.handover_photo_required', true);
        $job = $this->job(JobCard::READY, ['outcome' => JobCard::UNREPAIRABLE, 'diagnosis_fee' => '0']);
        $this->post(route('service.job.deliver', ['job' => $job->id]), ['collected_by' => 'Self'])->assertSessionHasErrors('handover_photos');
        $this->assertNotSame(JobCard::DELIVERED, $job->fresh()->status);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-handover-photos-input', false);
    }

    /** ⭐ ফাঁক ২০০ — দিনের শেষের সময় পেরোলে ভুলে চলা ঘড়ি থামে, কারণ "দিনের শেষ"; সময় খালি = কিছু থামে না */
    public function test_a_forgotten_clock_stops_at_the_end_of_the_day(): void
    {
        $this->travelTo(now()->setTime(21, 0));
        $tech = $this->tech($this->owner);
        $job = $this->job(JobCard::IN_REPAIR, ['technician_id' => $tech->id, 'work_started_at' => now()->setTime(17, 0)]);
        $this->assertSame(0, app(JobWorkflow::class)->autoStopClocks(), '⛔ সেটিং খালি, তবু থামল।');
        app(SettingsService::class)->set('service.clock.auto_stop_at', '20:00');
        $late = $this->job(JobCard::IN_REPAIR, ['work_started_at' => now()->setTime(20, 30)]);
        $this->assertGreaterThanOrEqual(1, app(JobWorkflow::class)->autoStopClocks());
        $this->assertNull($job->fresh()->work_started_at);
        $this->assertSame(180, (int) $job->fresh()->work_minutes, '⛔ মিনিট গোনা হলো রানের সময় পর্যন্ত, দিনের শেষ পর্যন্ত নয়।');
        $this->assertSame('end_of_day', WorkSession::query()->where('job_card_id', $job->id)->value('stop_reason'));
        $this->assertNotNull($late->fresh()->work_started_at, '⛔ সময়ের পরে চালু করা রাতের কাজের ঘড়ি থামল।');
    }
}
