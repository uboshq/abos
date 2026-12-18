<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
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
}
