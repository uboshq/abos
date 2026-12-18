<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobEvent;
use App\Modules\Service\Services\ServiceKpis;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের অষ্টম তালিকা — KPI: ফাঁক ২১৬ আগের সময়কালের সাথে তুলনা, ২১৭ টেকনিশিয়ানের স্কোরকার্ড, ২১৮ রোগনির্ণয় থেকে সম্মতি।
 */
final class TheServiceKpisTest extends TestCase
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

    private function job(array $with = []): JobCard
    {
        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-KPI-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Kpi '.uniqid(), 'customer_phone' => '01700000216',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'K1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    /** ⭐ ফাঁক ২১৬ — এই সময়কাল বনাম আগের: জমা বাড়লে "ভালো"; পাতা খোলে */
    public function test_the_kpi_page_compares_with_the_previous_period(): void
    {
        $kpis = app(ServiceKpis::class);
        $from = now()->subDays(6)->startOfDay();
        $to = now()->endOfDay();
        $before = $kpis->compare($from, $to);
        $this->job();
        $this->job();
        $after = $kpis->compare($from, $to);
        $this->assertSame($before['now']['received'] + 2, $after['now']['received']);
        $this->assertSame($from->copy()->subDays(7)->toDateString(), $after['prev_from']->toDateString(), '⛔ আগের সময়কাল সমান দৈর্ঘ্যের নয়।');
        if ($after['before']['received'] < $after['now']['received']) {
            $this->assertTrue($after['change']['received']['good']);
        }

        $this->get(route('service.report.kpi'))->assertOk()->assertSee('data-kpi="received"', false)
            ->assertSee('data-kpi-techs', false)->assertSee('data-kpi-quotes', false);
        $this->get(route('service.report.kpi', ['from' => now()->toDateString(), 'to' => now()->subDay()->toDateString()]))->assertSessionHasErrors();
    }

    /** ⭐ ফাঁক ২১৭ — স্কোরকার্ড সারির আকার (ঘণ্টা না থাকলে ঘণ্টাপ্রতি নেই) */
    public function test_the_technician_scorecard_has_per_hour_figures_only_with_hours(): void
    {
        $rows = app(ServiceKpis::class)->technicianScorecard(now()->subDays(30), now());
        foreach ($rows as $r) {
            $this->assertArrayHasKey('per_hour', $r);
            if ($r['hours'] === null || $r['hours'] <= 0) {
                $this->assertNull($r['per_hour']);
            }
        }
        $this->assertTrue(true);
    }

    /** ⭐ ফাঁক ২১৮ — দাম জানানো, হ্যাঁ, না, অপেক্ষা, হার আর ঘণ্টা */
    public function test_the_quote_funnel_counts_approvals_and_times(): void
    {
        $kpis = app(ServiceKpis::class);
        $base = $kpis->quoteFunnel(now()->subDay(), now()->addMinute());
        $this->job(['received_at' => now()->subHours(5), 'quote_sent_at' => now()->subHour(), 'consent_at' => now()]);
        $this->job(['received_at' => now()->subHours(3), 'quote_sent_at' => now()->subHour(), 'status' => JobCard::DECLINED]);
        $this->job(['received_at' => now()->subHours(2), 'quote_sent_at' => now()->subMinutes(30), 'status' => JobCard::AWAITING_CONSENT]);

        $f = $kpis->quoteFunnel(now()->subDay(), now()->addMinute());
        $this->assertSame($base['sent'] + 3, $f['sent']);
        $this->assertSame($base['approved'] + 1, $f['approved']);
        $this->assertSame($base['declined'] + 1, $f['declined']);
        $this->assertSame($base['waiting'] + 1, $f['waiting']);
        if ($base['sent'] === 0) {
            $this->assertSame(50.0, $f['rate']);
            $this->assertSame(1.0, $f['decide_hours']);
        }
    }

    private function exit(JobCard $job, string $from, int $minutes): void
    {
        JobEvent::query()->create(['job_card_id' => $job->id, 'from_state' => $from, 'to_state' => JobCard::READY,
            'minutes_in_stage' => $minutes, 'happened_at' => now()]);
    }

    /** ⭐ ফাঁক ২১৯ — যন্ত্রাংশের অপেক্ষা ছেড়ে যাওয়া কাজ গোনা হয়, ঘণ্টায় */
    public function test_parts_wait_counts_jobs_that_left_awaiting_parts(): void
    {
        $kpis = app(ServiceKpis::class);
        $base = $kpis->partsWait(now()->subDay(), now()->addMinute());
        $this->exit($this->job(['brand' => 'WaitBrand']), JobCard::AWAITING_PARTS, 180);
        $w = $kpis->partsWait(now()->subDay(), now()->addMinute());
        $this->assertSame($base['count'] + 1, $w['count']);
        $this->assertGreaterThanOrEqual(3.0, $w['max_hours']);
        $this->get(route('service.report.kpi'))->assertOk()->assertSee('data-kpi-parts-wait', false)
            ->assertSee('data-kpi-sla', false)->assertSee('data-kpi-backlog', false)->assertSee('data-kpi-ticket', false);
    }

    /** ⭐ ফাঁক ২২০ — সময়সীমা পেরোলে লঙ্ঘন; জরুরি কাজে সীমা অর্ধেক */
    public function test_sla_breaches_follow_the_stage_limit_and_express_halves_it(): void
    {
        app(SettingsService::class)->set('service.sla.'.JobCard::DIAGNOSING, 2);
        $kpis = app(ServiceKpis::class);
        $this->exit($this->job(), JobCard::DIAGNOSING, 60);
        $this->exit($this->job(), JobCard::DIAGNOSING, 180);
        $this->exit($this->job(['express' => true]), JobCard::DIAGNOSING, 90);
        $row = $kpis->slaBreaches(now()->subDay(), now()->addMinute())->firstWhere('stage', JobCard::DIAGNOSING);
        $this->assertNotNull($row);
        $this->assertSame(3, $row['timed']);
        $this->assertSame(2, $row['breached'], '⛔ জরুরি কাজের অর্ধেক সীমা (১ ঘণ্টা) ধরা হয়নি।');
        $this->assertSame(0.8, $row['over_hours']);
    }

    /** ⭐ ফাঁক ২২১ — ১০ দিন আগের খোলা কাজ শেষ সপ্তাহে খোলা আর পুরোনো */
    public function test_the_backlog_trend_counts_an_old_open_job(): void
    {
        $kpis = app(ServiceKpis::class);
        $base = $kpis->backlogTrend();
        $this->job(['received_at' => now()->subDays(10)]);
        $after = $kpis->backlogTrend();
        $this->assertCount(12, $after);
        $this->assertSame(end($base)['open'] + 1, end($after)['open']);
        $this->assertSame(end($base)['old'] + 1, end($after)['old']);
    }

    /** ⭐ ফাঁক ২২২ — বিল না থাকলে গড় নেই, ভাগ ফাঁকা নয় এমন আকার */
    public function test_the_ticket_mix_has_its_shape(): void
    {
        $t = app(ServiceKpis::class)->ticketMix(now()->subDays(30), now());
        foreach (['jobs', 'avg', 'median', 'max', 'parts', 'labour', 'diagnosis', 'parts_pct', 'labour_pct'] as $k) {
            $this->assertArrayHasKey($k, $t);
        }
        if ($t['jobs'] === 0) {
            $this->assertNull($t['avg']);
        }
    }

    /** ⭐ ফাঁক ২২৩, ২২৬ — শাখার সারি জমা গোনে; ওয়ারেন্টির খরচ থেকে দাবির ফেরত বাদ */
    public function test_branches_count_intake_and_warranty_cost_nets_the_claims(): void
    {
        $kpis = app(ServiceKpis::class);
        $before = $kpis->branchComparison(now()->subDay(), now()->addMinute())->sum('received');
        $this->job();
        $this->assertSame($before + 1, $kpis->branchComparison(now()->subDay(), now()->addMinute())->sum('received'));

        $w0 = $kpis->warrantyCost(now()->subDay(), now()->addMinute());
        $this->job(['intake_kind' => JobCard::OWN_REPAIR, 'status' => JobCard::DELIVERED, 'delivered_at' => now(), 'parts_issue_cost' => '500', 'claim_received' => '200']);
        $w = $kpis->warrantyCost(now()->subDay(), now()->addMinute());
        $this->assertSame($w0['jobs'] + 1, $w['jobs']);
        $this->assertSame(bcadd($w0['net'], '300', 2), $w['net']);
    }

    /** ⭐ ফাঁক ২২৪ — ছাড়ের মধ্যে পৌঁছানো সময়মতো, তার পরে দেরি */
    public function test_on_time_arrival_uses_the_grace(): void
    {
        app(SettingsService::class)->set('service.field.arrive_grace_minutes', 10);
        $kpis = app(ServiceKpis::class);
        $base = $kpis->fieldOnTime(now()->subDay(), now()->addMinute());
        foreach ([5, 40] as $late) {
            \App\Modules\Service\Models\FieldVisit::query()->create(['branch_id' => CompanyContext::branchId(), 'job_card_id' => $this->job()->id, 'address' => 'x',
                'scheduled_at' => now()->subHours(2), 'state' => \App\Modules\Service\Models\FieldVisit::ARRIVED])
                ->forceFill(['arrived_at' => now()->subHours(2)->addMinutes($late)])->save();
        }
        $a = $kpis->fieldOnTime(now()->subDay(), now()->addMinute());
        $this->assertSame($base['visits'] + 2, $a['visits']);
        $this->assertSame($base['on_time'] + 1, $a['on_time']);
        $this->assertSame(10, $a['grace']);
    }

    /** ⭐ ফাঁক ২২৫ — লক্ষ্য: বাড়া-ভালো মাপে মান ≥ লক্ষ্য, কমা-ভালো মাপে মান ≤ লক্ষ্য; লক্ষ্য না থাকলে কিছু নয় */
    public function test_targets_judge_by_the_better_side(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('service.kpi.target.first_time_fix', 80);
        $settings->set('service.kpi.target.tat_avg', 24);
        $t = app(ServiceKpis::class)->targets(['first_time_fix' => 85.0, 'tat_avg' => 30.0, 'csat' => 4.0]);
        $this->assertTrue($t['first_time_fix']['met']);
        $this->assertFalse($t['tat_avg']['met'], '⛔ কমা-ভালো মাপে বেশি সময়কে পূরণ বলল।');
        $this->assertArrayNotHasKey('csat', $t);
        $this->get(route('service.report.kpi'))->assertOk()->assertSee('data-kpi-target="first_time_fix"', false)
            ->assertSee('data-kpi-arrive', false)->assertSee('data-kpi-warranty', false)->assertSee('data-kpi-branches', false);
    }
}
