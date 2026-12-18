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
use App\Modules\Service\Models\WorkSession;
use App\Modules\Service\Services\KpiExtras;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের অষ্টম তালিকা — ফাঁক ২২৭ KPI-র CSV, ২২৮ সাপ্তাহিক খবর, ২২৯ ফেরা গ্রাহক, ২৩০ টেকনিশিয়ানের ব্যবহার ([[KpiExtras]])।
 */
final class TheKpiExtrasTest extends TestCase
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

    private function job(array $with = []): JobCard
    {
        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-KX-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Kx '.uniqid(), 'customer_phone' => '01700000227',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'X1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    /** ⭐ ফাঁক ২২৭ — CSV নামে, প্রতিটা KPI এক সারি; KPI পাতায় বোতাম */
    public function test_the_kpi_csv_downloads_one_row_per_measure(): void
    {
        $this->get(route('service.report.kpi'))->assertOk()->assertSee('data-kpi-csv', false);
        $res = $this->get(route('service.report.kpi_csv', ['from' => now()->subDays(6)->toDateString(), 'to' => now()->toDateString()]));
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('Content-Type'));
        $csv = $res->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('first_time_fix', $csv);
        $this->assertCount(count(app(KpiExtras::class)->csvRows(now()->subDays(6)->startOfDay(), now()->endOfDay())) + 2, array_filter(explode("\n", trim($csv))));
    }

    /** ⭐ ফাঁক ২২৯ — একই ফোনের দ্বিতীয় কাজ ফেরা; আগেরটা সময়কালের বাইরে হলেও গোনে */
    public function test_a_second_job_from_the_same_phone_is_returning(): void
    {
        $phone = '01799'.random_int(100000, 999999);
        $this->job(['customer_phone' => $phone, 'received_at' => now()->subDays(40)]);
        $base = app(KpiExtras::class)->returning(now()->subDays(6)->startOfDay(), now()->endOfDay());
        $this->job(['customer_phone' => $phone]);
        $r = app(KpiExtras::class)->returning(now()->subDays(6)->startOfDay(), now()->endOfDay());
        $this->assertSame($base['returning'] + 1, $r['returning']);
        $this->assertSame($base['known'] + 1, $r['known']);
        $this->get(route('service.report.retention'))->assertOk()->assertSee('data-ret="rate"', false);
    }

    /** ⭐ ফাঁক ২৩০ — এই সপ্তাহের ঘড়ির মিনিট ÷ সপ্তাহের ঘণ্টা */
    public function test_utilisation_divides_clocked_minutes_by_the_week(): void
    {
        app(SettingsService::class)->set('service.tech.hours_per_week', 10);
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $this->owner->id, 'is_active' => true]);
        WorkSession::query()->create(['job_card_id' => $this->job()->id, 'technician_id' => $tech->id, 'started_at' => now()->startOfWeek()->addHour(),
            'ended_at' => now()->startOfWeek()->addHours(4), 'minutes' => 180]);
        $u = app(KpiExtras::class)->utilisation(12);
        $this->assertSame(600, $u['capacity_minutes']);
        $row = collect($u['rows'])->first(fn (array $r) => $r['minutes'] >= 180 && ($r['weeks'][now()->startOfWeek()->toDateString()] ?? null) !== null);
        $this->assertNotNull($row);
        $this->get(route('service.report.utilisation'))->assertOk()->assertSee('data-utilisation', false);
    }

    /** ⭐ ফাঁক ২২৮ — সুইচ বন্ধে কেউ খবর পান না; চালু হলে রিপোর্ট দেখার অধিকার যাঁর, তিনি একবারই পান */
    public function test_the_weekly_notice_follows_the_switch_and_comes_once(): void
    {
        $this->artisan('service:kpi-weekly')->assertSuccessful();
        $this->assertFalse(Notification::query()->where('type', 'service.kpi_weekly')->exists(), '⛔ সুইচ বন্ধেও খবর গেল।');

        app(SettingsService::class)->set('service.kpi.weekly_notice', true);
        $this->artisan('service:kpi-weekly')->assertSuccessful();
        $this->artisan('service:kpi-weekly')->assertSuccessful();
        $this->assertSame(1, Notification::query()->where('type', 'service.kpi_weekly')->where('user_id', $this->owner->id)->count(), '⛔ খবর গেল না, বা একই সপ্তাহে দুবার।');
    }
}
