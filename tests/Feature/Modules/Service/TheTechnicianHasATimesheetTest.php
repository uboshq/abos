<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Models\WorkSession;
use App\Modules\Service\Services\Timesheet;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৬ — টাইমশিট: শনিবারে শুরু সপ্তাহের প্রতিদিনের মিনিট, কাজের সংখ্যা,
 *    আগের সপ্তাহ শুধু ৮ সপ্তাহের সারিতে; পাতা খোলে, CSV নামে।
 */
final class TheTechnicianHasATimesheetTest extends TestCase
{
    use RefreshDatabase;

    private int $here;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->here = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->here);
        app(SettingsService::class)->set('service.enabled', true);
    }

    public function test_the_week_adds_up_by_day_and_the_csv_downloads(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $tech = Technician::query()->create(['branch_id' => $this->here, 'user_id' => $owner->id, 'is_active' => true]);
        [$a, $b] = [$this->job(), $this->job()];

        $this->workSession($a, $tech, '2026-11-14 10:00', 90);
        $this->workSession($b, $tech, '2026-11-16 11:00', 60);
        $this->workSession($a, $tech, '2026-11-20 09:00', 30);
        $this->workSession($a, $tech, '2026-11-07 09:00', 120); // ⓘ আগের সপ্তাহ
        $this->workSession($b, $tech, '2026-11-13 22:00', 240); // ⓘ শুক্র রাত ১০টা–শনি ভোর ২টা: ২ ঘণ্টা আগের সপ্তাহে, ২ ঘণ্টা এই সপ্তাহে (abos-64)

        $s = app(Timesheet::class)->week(Carbon::parse('2026-11-17'));
        $this->assertSame('2026-11-14', $s['from']->toDateString());
        $this->assertCount(7, $s['days']);
        $row = $s['rows']->first();
        $this->assertSame(210, $row['days']['2026-11-14']);
        $this->assertSame(60, $row['days']['2026-11-16']);
        $this->assertSame(0, $row['days']['2026-11-18']);
        $this->assertSame(300, $row['total']);
        $this->assertSame(2, $row['jobs']);
        $this->assertSame(240, $s['weekly']->first()['weeks']['2026-11-07']);
        $this->assertSame(300, $s['weekly']->first()['weeks']['2026-11-14']);

        $this->actingAs($owner)->get(route('service.report.timesheet', ['week' => '2026-11-17']))->assertOk()
            ->assertSee('data-timesheet', false)->assertSee('data-ts-row', false)->assertSee('5.00');
        $csv = $this->actingAs($owner)->get(route('service.report.timesheet.export', ['week' => '2026-11-17']));
        $csv->assertOk();
        $this->assertStringContainsString('3.50', $csv->streamedContent());
    }

    /** ⭐ ফাঁক ১১৭ — মাসের বেতন-পাতা: মাসের ভেতরের মিনিটটুকুই; মাস পেরোনো পালা ভাগ হয়; CSV নামে; ভবিষ্যতের মাস নয় */
    public function test_the_month_pay_sheet_counts_only_its_own_month(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $tech = Technician::query()->create(['branch_id' => $this->here, 'user_id' => $owner->id, 'is_active' => true]);
        $a = $this->job();
        $this->workSession($a, $tech, '2026-11-14 10:00', 90);
        $this->workSession($a, $tech, '2026-11-30 09:00', 30);
        $this->workSession($a, $tech, '2026-10-31 22:00', 240); // ⓘ ২ ঘণ্টা অক্টোবরে, ২ ঘণ্টা নভেম্বরে
        $this->workSession($a, $tech, '2026-12-01 09:00', 600); // ⓘ পরের মাস — গোনা নয়

        $m = app(Timesheet::class)->month(Carbon::parse('2026-11-17'));
        $row = $m['rows']->firstWhere('technician', $tech->fresh()->name());
        $this->assertNotNull($row);
        $this->assertSame(240, $row['minutes'], '⛔ মাসের বাইরের মিনিট বেতন-পাতায় এলো।');

        $csv = $this->actingAs($owner)->get(route('service.report.paysheet.export', ['month' => '2026-11']));
        $csv->assertOk();
        $this->assertStringContainsString('4.00', $csv->streamedContent());
        $this->actingAs($owner)->get(route('service.report.paysheet.export', ['month' => now()->addMonths(2)->format('Y-m')]))->assertStatus(422);
        $this->actingAs($owner)->get(route('service.report.timesheet', ['week' => '2026-11-17']))->assertOk()->assertSee('data-paysheet', false);
    }

    private function workSession(JobCard $job, Technician $tech, string $at, int $minutes): void
    {
        WorkSession::query()->create(['job_card_id' => $job->id, 'technician_id' => $tech->id,
            'started_at' => Carbon::parse($at), 'ended_at' => Carbon::parse($at)->addMinutes($minutes), 'minutes' => $minutes]);
    }

    private function job(): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => $this->here, 'document_no' => 'JOB-T-'.uniqid(), 'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED,
            'customer_name' => 'Test', 'customer_phone' => '01700000000', 'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1',
            'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(), 'received_at' => now(),
        ]);
    }
}
