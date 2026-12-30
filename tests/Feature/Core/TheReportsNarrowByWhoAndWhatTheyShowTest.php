<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use App\Modules\MasterData\Models\Department;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ রিপোর্ট যা দেখায় তা দিয়েই ছাঁকা যায় — ৩০ ডিসেম্বর ২০২৬ (রিপোর্ট সেন্টার ধাপ ১: "সব রিপোর্টে একই ছাঁকনি")।
 *
 * ⛔ হাওলাতের তালিকায় মানুষ, HR-এ বিভাগ আর কর্মী, বাকি নিয়ন্ত্রণে গ্রাহক আর এলাকা, উপহারে গুদাম আর পণ্য দেখাত — অথচ একজনকে বা একটা
 *   পণ্যকে বাছার ঘর ছিল না। ⓘ ঘরটা আঁকা অথচ মরা কি না, সেটা দেখে [[ADrawnFilterBoxThatChangesNothingTest]]।
 */
final class TheReportsNarrowByWhoAndWhatTheyShowTest extends TestCase
{
    use RefreshDatabase;

    private const DEMANDED = [
        'finance.hand_loan_receivable' => ['person_id'],
        'finance.hand_loan_payable' => ['person_id'],
        'finance.hand_loan_age_receivable' => ['person_id'],
        'finance.hand_loan_age_payable' => ['person_id'],
        'finance.hand_loan_activity' => ['person_id'],
        'finance.hand_loan_schedule' => ['person_id'],
        'hr.attendance_summary' => ['department_id', 'employee_id'],
        'hr.payroll_register' => ['department_id', 'employee_id'],
        'hr.leave_balance' => ['department_id', 'employee_id'],
        'hr.provident_fund' => ['department_id', 'employee_id'],
        'hr.headcount' => ['department_id'],
        'credit_control.positions' => ['customer_id', 'location_id', 'salesman_id'],
        'credit_control.overdue_bills' => ['customer_id', 'location_id', 'salesman_id'],
        'credit_control.pending_requests' => ['customer_id', 'location_id', 'salesman_id'],
        'sales.return_rate_product' => ['brand_id', 'category_id'],
        'documents.register' => ['department_id'],
        'promotion.gifts' => ['warehouse_id', 'product_id', 'brand_id', 'category_id', 'customer_id'],
        'promotion.gift_stock' => ['warehouse_id', 'product_id', 'brand_id', 'category_id'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_each_report_offers_the_choices_its_rows_show(): void
    {
        foreach (self::DEMANDED as $key => $filters) {
            $this->assertSame([], array_values(array_diff($filters, app(ReportEngine::class)->get($key)->filters)), "⛔ {$key}: ছাঁকনি নেই");
        }
    }

    public function test_the_headcount_and_the_attendance_follow_the_department_and_the_person(): void
    {
        $here = Department::query()->create(['code' => 'NARROW-A', 'name_en' => 'Narrow A', 'name_bn' => 'ক বিভাগ', 'is_active' => true]);
        $there = Department::query()->create(['code' => 'NARROW-B', 'name_en' => 'Narrow B', 'name_bn' => 'খ বিভাগ', 'is_active' => true]);
        $people = [];
        foreach ([[$here, 'NRA-1'], [$here, 'NRA-2'], [$there, 'NRB-1']] as [$department, $code]) {
            $people[] = Employee::query()->create([
                'code' => $code, 'name_en' => $code, 'department_id' => $department->id, 'branch_id' => CompanyContext::branchId(),
                'joining_date' => now()->subYear()->toDateString(), 'is_active' => true,
            ]);
        }
        $period = ['from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()];
        $engine = app(ReportEngine::class);

        $this->assertSame('2', (string) (int) $engine->run('hr.headcount', $period + ['department_id' => $here->id])->totals['headcount']);
        $this->assertCount(2, $engine->run('hr.attendance_summary', $period + ['department_id' => $here->id])->rows);

        $one = $engine->run('hr.attendance_summary', $period + ['employee_id' => $people[2]->id])->rows;
        $this->assertCount(1, $one);
        $this->assertStringContainsString('NRB-1', json_encode($one, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
