<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\ComplianceObligation;
use App\Modules\Accounts\Services\ComplianceObligations;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\SalaryHead;
use App\Modules\Hr\Services\EmployeeService;
use App\Modules\Hr\Services\PayrollService;
use App\Modules\Hr\Services\SalaryHeadService;
use App\Modules\Hr\Services\SalaryStructureService;
use App\Modules\MasterData\Services\MasterListService;
use App\Modules\Sales\Models\SalesTarget;
use App\Modules\Sales\Services\SalesTargetService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⛔ শাখার দেয়াল দেখায় কী, কাজ করে না কী (পর্যালোচনা, ২২ ডিসেম্বর ২০২৬): দেয়াল খাটে যে-কারও উপর যিনি হেডারে একটা শাখা বেছে
 *   রেখেছেন — মালিকও। তখন কোম্পানি-জুড়ে কাজগুলো চুপচাপ ছোট হয়ে যেত:
 *   · বেতনের রান কেবল সেই শাখার কর্মীদের — বাকিরা সে মাসে বেতনহীন, শাখাহীন কর্মীরাও
 *   · বিক্রয় টার্গেট (কোম্পানি-মানুষ-মাসে একটাই) অন্য শাখায় বসানো থাকলে নতুন বসাতে ৫০০
 *   · করের দায় (কোষাগার/মূসক-৬.৬): উৎস বাতিল হলে অন্য শাখার দায় খোলা থাকত, আর একই উৎসে আবার বসালে দ্বিতীয় দায়
 *   (একই ধারায় অর্থের মুনাফা-ভাগ/তোলা/মূলধন, ভাউচার বাতিলে কাগজ ফেরানো, রেস্টুরেন্ট/সার্ভিস/দোকানের হাতে-থাকা সারি)
 */
final class CompanyWideWorkLooksPastTheBranchWallTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $here;

    private Branch $there;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->here = Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        $this->there = Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('code', 'NTK')->firstOrFail();
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        CompanyContext::set($this->company->id, $this->here->id);
        $this->actingAs($this->owner);
    }

    /** মালিক হেডারে এক শাখা বাছলেন — দেয়াল এখন তাঁর উপরেও ([[DataScope::viewedBranch()]]) */
    private function pickOneBranch(): void
    {
        $this->owner->forceFill(['current_company_id' => $this->company->id, 'current_branch_id' => $this->here->id, 'view_all_branches' => false])->save();
        app(DataScope::class)->forget();
    }

    private function employee(string $code, ?int $branchId): Employee
    {
        $employee = app(EmployeeService::class)->create(['code' => $code, 'name_en' => $code, 'joining_date' => '2026-01-15', 'payment_method' => 'cash']);
        Employee::acrossBranches()->whereKey($employee->id)->update(['branch_id' => $branchId]);
        app(SalaryStructureService::class)->set($employee, SalaryHead::query()->where('code', 'BASIC')->firstOrFail(), '2026-01-15', '10000');

        return $employee;
    }

    public function test_the_payroll_pays_every_branch_even_with_one_branch_picked(): void
    {
        app(MasterListService::class)->installDefaults();
        app(SalaryHeadService::class)->installDefaults();
        $mine = $this->employee('WALL-E1', $this->here->id);
        $other = $this->employee('WALL-E2', $this->there->id);
        $none = $this->employee('WALL-E3', null);

        $this->pickOneBranch();
        $this->assertNull(Employee::query()->find($other->id), 'ⓘ পরীক্ষার শর্ত: পর্দায় অন্য শাখার কর্মী দেখা যায় না');

        $run = app(PayrollService::class)->build('2026-08-01');
        $paid = $run->payslips()->pluck('employee_id')->map(fn ($id) => (int) $id)->all();

        foreach ([$mine, $other, $none] as $employee) {
            $this->assertContains((int) $employee->id, $paid, "⛔ {$employee->code} বেতনের রানে নেই — শাখার দেয়াল তাঁকে বাদ দিল");
        }

        $rebuilt = app(PayrollService::class)->rebuild($run->fresh());
        $this->assertSame(count($paid), $rebuilt->payslips()->count(), '⛔ "আবার বানান" অন্য তালিকা দিল');
    }

    public function test_a_target_set_in_another_branch_is_changed_not_doubled(): void
    {
        // ⓘ টার্গেটটা অন্য শাখায় বসানো (সব শাখা দেখার সময়)
        CompanyContext::set($this->company->id, $this->there->id);
        app(SalesTargetService::class)->setForMonth('2026-08-01', [$this->owner->id => '50000']);
        CompanyContext::set($this->company->id, $this->here->id);

        $this->pickOneBranch();
        app(SalesTargetService::class)->setForMonth('2026-08-01', [$this->owner->id => '60000']);

        $rows = SalesTarget::acrossBranches()->where('user_id', $this->owner->id)->whereDate('month', '2026-08-01')->get();
        $this->assertCount(1, $rows, '⛔ একই মানুষ-মাসে দুই টার্গেট');
        $this->assertSame(0, bccomp('60000', (string) $rows->first()->amount, 4));

        app(SalesTargetService::class)->setForMonth('2026-08-01', [$this->owner->id => '']);
        $this->assertSame(0, SalesTarget::acrossBranches()->where('user_id', $this->owner->id)->whereDate('month', '2026-08-01')->count(),
            '⛔ খালি রাখলে অন্য শাখায় বসানো টার্গেট উঠল না');
    }

    public function test_a_tax_obligation_raised_in_another_branch_is_found_and_cancelled(): void
    {
        $book = app(ComplianceObligations::class);
        $first = $book->raise($this->company->id, $this->there->id, 'wall_test', 77, 'WT-77', ComplianceObligation::KINDS[0], ComplianceObligation::VDS, '1500', '2026-08-10');
        $this->assertNotNull($first);

        $this->pickOneBranch();
        $this->assertNull(ComplianceObligation::query()->find($first->id), 'ⓘ পরীক্ষার শর্ত: পর্দায় অন্য শাখার দায় দেখা যায় না');

        $again = $book->raise($this->company->id, $this->there->id, 'wall_test', 77, 'WT-77', ComplianceObligation::KINDS[0], ComplianceObligation::VDS, '1500', '2026-08-10');
        $this->assertSame((int) $first->id, (int) $again?->id, '⛔ একই উৎসে দ্বিতীয় দায় বসল');

        $this->assertSame(1, $book->cancelFor('wall_test', 77, 'source cancelled'), '⛔ উৎস বাতিল, অথচ অন্য শাখার দায় খোলা রইল');
        $this->assertNotNull(ComplianceObligation::acrossBranches()->find($first->id)?->cancelled_at);
    }
}
