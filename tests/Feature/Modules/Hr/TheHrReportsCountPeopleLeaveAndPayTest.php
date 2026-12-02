<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Hr;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\LeaveApplication;
use App\Modules\Hr\Models\LeaveType;
use App\Modules\Hr\Models\PayrollRun;
use App\Modules\Hr\Models\Payslip;
use App\Modules\Hr\Reports\HrReports;
use App\Modules\MasterData\Models\Department;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ মানবসম্পদের তিন রিপোর্ট — বাকি রিপোর্টের তালিকা (মালিক, ২ ডিসেম্বর ২০২৬; [[HrReports]])।
 *
 * হাতে মেলানো উদাহরণ (মার্চ ২০২০ — ডেমোর কর্মীরা তখন ছিলেন না), মূল শাখায়:
 *   E1 যোগ ২০১৯-০১-০১               → শুরুতে, শেষে
 *   E2 যোগ ২০২০-০৩-১০               → যোগ দিলেন, শেষে
 *   E3 যোগ ২০১৯-০৬-০১, ছাড়া ২০২০-০৩-৩১ → শুরুতে, ছাড়লেন (শেষ দিনেই ছাড়া — শেষে নেই)
 *   E4 যোগ ২০২০-০৩-০৫, ছাড়া ২০২০-০৩-২০ → যোগ দিলেন, ছাড়লেন
 *   কর্মীর সংখ্যা: শুরুতে 2, যোগ 2, ছাড়া 2, শেষে 2  (2 + 2 − 2 = 2)
 *   ছুটি (২০২০): বার্ষিক 14 দিন — E1 মঞ্জুর 3, অপেক্ষায় 2 (গোনে না) → 14 / 3 / 11; সীমাহীন — E1 মঞ্জুর 1.5 → 0 / 1.5 / খালি
 *   বেতন (মার্চ ২০২০, পাকা রান): E1 30000 − 1000 = 29000, E2 20000 → শাখায় 2 জন, 50000 / 1000 / 49000; খসড়া রান গোনে না;
 *   বিভাগ ধরে: E1-এর বিভাগ 30000, বিভাগ ছাড়া E2 20000
 */
final class TheHrReportsCountPeopleLeaveAndPayTest extends TestCase
{
    use RefreshDatabase;

    private const FILTERS = ['from' => '2020-03-01', 'to' => '2020-03-31'];

    private int $branchId;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->companyId = (int) $company->id;
        $this->branchId = (int) $company->defaultBranch()->id;
        CompanyContext::set($company->id, $this->branchId);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_the_headcount_moves_from_opening_to_closing_by_joiners_and_leavers(): void
    {
        $this->people();

        $row = $this->ourBranch(HrReports::HEADCOUNT, []);
        $this->assertSame([2, 2, 2, 2], array_map(fn ($k) => (int) $row[$k], ['opening', 'joined', 'left_count', 'closing']),
            '⛔ শুরুতে / যোগ / ছাড়া / শেষে ভুল।');

        $this->get(route('hr.report.show', ['slug' => 'headcount'] + self::FILTERS))->assertOk();
    }

    public function test_the_leave_balance_counts_only_approved_days_of_the_year(): void
    {
        [$e1] = $this->people();
        $annual = LeaveType::query()->create(['company_id' => $this->companyId, 'code' => 'TST-AL', 'name_en' => 'Test annual', 'days_per_year' => '14', 'is_paid' => true, 'is_active' => true]);
        $open = LeaveType::query()->create(['company_id' => $this->companyId, 'code' => 'TST-UL', 'name_en' => 'Test open', 'days_per_year' => '0', 'is_paid' => false, 'is_active' => true]);

        $this->leave($e1, $annual, '2020-02-01', '3', LeaveApplication::APPROVED);
        $this->leave($e1, $annual, '2020-03-02', '2', LeaveApplication::PENDING);
        $this->leave($e1, $open, '2020-03-15', '1.5', LeaveApplication::APPROVED);

        $rows = collect(app(ReportEngine::class)->run(HrReports::LEAVE_BALANCE, self::FILTERS, perPage: 5000)->rows)
            ->map(fn ($r) => (array) $r)->where('employee_id', $e1->id)->keyBy('leave_type');

        $a = $rows['Test annual'] ?? null;
        $this->assertNotNull($a, '⛔ বার্ষিক ছুটির সারি নেই।');
        $this->assertSame(['14', '3', '11'], [$this->plain($a['allowed']), $this->plain($a['taken']), $this->plain($a['days_left'])], '⛔ বার্ষিক ছুটি: পাওনা / নেওয়া / বাকি ভুল (অপেক্ষার দিন গোনা হয়েছে?)।');

        $u = $rows['Test open'] ?? null;
        $this->assertNotNull($u, '⛔ সীমাহীন ছুটির সারি নেই।');
        $this->assertSame('1.5', $this->plain($u['taken']));
        $this->assertNull($u['days_left'], '⛔ সীমাহীন ছুটিতে "বাকি" আছে।');

        $this->get(route('hr.report.show', ['slug' => 'leave-balance'] + self::FILTERS))->assertOk();
    }

    public function test_the_payroll_cost_counts_posted_runs_by_branch_and_by_department(): void
    {
        [$e1, $e2] = $this->people();
        $department = Department::query()->create(['company_id' => $this->companyId, 'code' => 'TST-D', 'name_en' => 'Test dept', 'is_active' => true]);
        $e1->forceFill(['department_id' => $department->id])->save();

        $posted = $this->run('PR-TST-1', DocumentStatus::CONFIRMED);
        $this->slip($posted, $e1, '30000', '1000');
        $this->slip($posted, $e2, '20000', '0');
        $this->slip($this->run('PR-TST-2', DocumentStatus::DRAFT), $e1, '99999', '0');

        $row = $this->ourBranch(HrReports::PAYROLL_COST, []);
        $this->assertSame('2020-03', $row['month']);
        $this->assertSame([2, '50000', '1000', '49000'], [(int) $row['people'], $this->plain($row['gross']), $this->plain($row['deductions']), $this->plain($row['net'])],
            '⛔ শাখার বেতনের খরচ ভুল (খসড়া রান গোনা হয়েছে?)।');

        $byDept = collect(app(ReportEngine::class)->run(HrReports::PAYROLL_COST, self::FILTERS + ['group_by' => 'department'], perPage: 5000)->rows)
            ->map(fn ($r) => (array) $r)->keyBy('part_name');
        $this->assertSame('30000', $this->plain($byDept['Test dept']['gross'] ?? null), '⛔ বিভাগ ধরে E1 নেই।');
        $this->assertSame('20000', $this->plain($byDept[__('hr::report.no_department')]['gross'] ?? null), '⛔ বিভাগ ছাড়া E2 নেই।');

        $this->get(route('hr.report.show', ['slug' => 'payroll-cost'] + self::FILTERS))->assertOk();
    }

    /** @return list<Employee> E1, E2, E3, E4 */
    private function people(): array
    {
        return [
            $this->employee('TST-E1', '2019-01-01', null),
            $this->employee('TST-E2', '2020-03-10', null),
            $this->employee('TST-E3', '2019-06-01', '2020-03-31'),
            $this->employee('TST-E4', '2020-03-05', '2020-03-20'),
        ];
    }

    private function employee(string $code, string $joined, ?string $left): Employee
    {
        return Employee::query()->create(['company_id' => $this->companyId, 'branch_id' => $this->branchId, 'code' => $code,
            'name_en' => 'Person '.$code, 'joining_date' => $joined, 'leaving_date' => $left, 'is_active' => $left === null]);
    }

    private function leave(Employee $e, LeaveType $t, string $from, string $days, string $status): void
    {
        LeaveApplication::query()->create(['company_id' => $this->companyId, 'employee_id' => $e->id, 'leave_type_id' => $t->id,
            'from_date' => $from, 'to_date' => $from, 'days' => $days, 'status' => $status]);
    }

    private function run(string $no, string $status): PayrollRun
    {
        return PayrollRun::query()->create(['company_id' => $this->companyId, 'branch_id' => $this->branchId, 'document_no' => $no,
            'month' => '2020-03-01', 'trx_date' => '2020-03-31', 'status' => $status]);
    }

    private function slip(PayrollRun $run, Employee $e, string $gross, string $deductions): void
    {
        Payslip::query()->create(['company_id' => $this->companyId, 'payroll_run_id' => $run->id, 'employee_id' => $e->id,
            'gross' => $gross, 'deductions' => $deductions, 'net' => bcsub($gross, $deductions, 4)]);
    }

    /** @return array<string, mixed> মূল শাখার সারি */
    private function ourBranch(string $key, array $extra): array
    {
        $name = \App\Models\Branch::query()->whereKey($this->branchId)->value(app()->getLocale() === 'bn' ? 'name_bn' : 'name_en')
            ?: \App\Models\Branch::query()->whereKey($this->branchId)->value('name_en');
        $row = collect(app(ReportEngine::class)->run($key, self::FILTERS + $extra, perPage: 5000)->rows)
            ->map(fn ($r) => (array) $r)->firstWhere('part_name', $name);
        $this->assertNotNull($row, "⛔ মূল শাখার ({$name}) সারি নেই।");

        return $row;
    }

    private function plain(mixed $v): string
    {
        return rtrim(rtrim(bcadd((string) $v, '0', 4), '0'), '.');
    }
}
