<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Engines\Rota\Contracts\RotaStore;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Rota\RotaAttendance;
use App\Modules\Beauty\Support\BranchClock;
use App\Modules\Hr\Models\Attendance;
use App\Modules\Hr\Models\Employee;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ রোস্টার বনাম হাজিরা (পরিকল্পনা §13-58): প্রতিটা শিফটের পাশে HR-এর হাজিরা — ঠিক সময়ে, দেরি (ছাড়ের পরে, কত মিনিট),
 *   আসেননি, ছুটি, লেখা হয়নি, HR-এ যুক্ত নন; HR কেবল পড়া হয়; HR বন্ধ থাকলে পাতাই নেই।
 */
final class TheRotaSaysWhoCameLateOrNeverCameTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->branch = (int) CompanyContext::branchId();
        // ⓘ HR চালু — অনুমানের ওপর নয় (CO, ১৯ ডিসেম্বর)
        app(\App\Core\Services\SettingsService::class)->set(app(\App\Core\Services\MenuSwitches::class)->forModule('hr'), true);
    }

    private function person(string $name, ?string $code): Professional
    {
        $employee = $code === null ? null : Employee::query()->create(['branch_id' => $this->branch, 'code' => $code, 'name_en' => $name, 'joining_date' => '2026-01-01']);

        return Professional::query()->create(['display_name' => $name, 'engagement' => 'staff', 'home_branch_id' => $this->branch, 'employee_id' => $employee?->id]);
    }

    private function mark(Professional $pro, string $day, string $status, ?string $in = null, bool $late = false): void
    {
        (new Attendance())->forceFill(['company_id' => CompanyContext::id(), 'employee_id' => $pro->employee_id, 'work_date' => $day, 'status' => $status,
            'is_late' => $late, 'in_time' => $in, 'out_time' => $in === null ? null : '19:00:00'])->save();
    }

    public function test_each_shift_shows_what_hr_wrote_for_that_day(): void
    {
        $day = BranchClock::today($this->branch)->subDay()->toDateString();
        $rota = app(RotaStore::class);
        $people = [
            'ok' => $this->person('Ana', 'RA-1'), 'grace' => $this->person('Bina', 'RA-2'), 'late' => $this->person('Chaya', 'RA-3'),
            'absent' => $this->person('Dola', 'RA-4'), 'leave' => $this->person('Eva', 'RA-5'), 'missing' => $this->person('Fima', 'RA-6'),
            'no_hr' => $this->person('Gita', null),
        ];
        foreach ($people as $pro) {
            $rota->save($pro->id, $this->branch, $day, '10:00', '19:00', [], null);
        }
        $this->mark($people['ok'], $day, 'present', '09:55:00');
        $this->mark($people['grace'], $day, 'present', '10:08:00');
        $this->mark($people['late'], $day, 'present', '10:40:00');
        $this->mark($people['absent'], $day, 'absent');
        $this->mark($people['leave'], $day, 'leave');

        $rows = collect(app(RotaAttendance::class)->between($this->branch, BranchClock::today($this->branch)->subDays(2), BranchClock::today($this->branch)))->keyBy('name');
        $this->assertSame('ok', $rows['Ana']['outcome']);
        $this->assertSame('ok', $rows['Bina']['outcome'], '⛔ ছাড়ের ভেতরে আসা দেরি ধরা হলো।');
        $this->assertSame(['late', 40, '10:40'], [$rows['Chaya']['outcome'], $rows['Chaya']['late_minutes'], $rows['Chaya']['in']]);
        $this->assertSame('absent', $rows['Dola']['outcome']);
        $this->assertSame('leave', $rows['Eva']['outcome']);
        $this->assertSame('missing', $rows['Fima']['outcome']);
        $this->assertSame('no_hr', $rows['Gita']['outcome']);

        $this->get(route('beauty.rota.attendance'))->assertOk()->assertSee('data-rota-attendance', false)->assertSee('Chaya');
        $this->get(route('beauty.rota.attendance', ['outcome' => 'absent']))->assertOk()->assertSee('Dola')->assertDontSee('Chaya');
        $this->assertSame(5, Attendance::query()->count(), '⛔ পাতাটা HR-এর হাজিরায় কিছু লিখল।');
    }

    public function test_with_hr_switched_off_there_is_no_page_and_nothing_is_read(): void
    {
        app(SettingsService::class)->set(app(MenuSwitches::class)->forModule('hr'), false);

        $this->get(route('beauty.rota.attendance'))->assertNotFound();
        $this->assertSame([], app(RotaAttendance::class)->between($this->branch, BranchClock::today($this->branch)->subDays(7), BranchClock::today($this->branch)));
    }
}
