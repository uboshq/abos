<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Hr;

use App\Core\Contracts\PayrollExtras;
use App\Core\Engines\Commission\CommissionEngine;
use App\Core\Services\NoPayrollExtras;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Tip;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\PayrollRun;
use App\Modules\Hr\Models\PayslipLine;
use App\Modules\Hr\Services\EmployeeService;
use App\Modules\Hr\Services\PayrollService;
use App\Modules\Hr\Services\SalaryHeadService;
use App\Modules\Hr\Services\SalaryStructureService;
use App\Modules\MasterData\Services\MasterListService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\SignsTheSecondHand;
use Tests\TestCase;

/**
 * ⭐ বেতনের বাড়তি সারি ([[PayrollExtras]]): কেউ না দিলে বেতন আগের মতো; বিউটির কমিশন আর টিপ আলাদা সারিতে —
 *   কমিশন বেতন-খরচে, টিপ ২১৫৮-এর বিপরীতে (খরচে নয়); নিশ্চিত হলে সারিগুলো "দেওয়া", বাতিলে আবার পাওনা।
 */
final class PayrollTakesExtrasOnlyWhenSomeoneGivesThemTest extends TestCase
{
    use RefreshDatabase;
    use SignsTheSecondHand;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        app(MasterListService::class)->installDefaults();
        app(SalaryHeadService::class)->installDefaults();
        Employee::query()->delete();
    }

    private function stylist(): Employee
    {
        $e = app(EmployeeService::class)->create(['code' => 'BW-1', 'name_en' => 'Stylist One', 'joining_date' => '2026-01-01', 'payment_method' => 'cash']);
        app(SalaryStructureService::class)->set($e, \App\Modules\Hr\Models\SalaryHead::query()->where('code', 'BASIC')->firstOrFail(), '2026-01-01', '20000');

        return $e->fresh();
    }

    private function lines(PayrollRun $run, string $code): \Illuminate\Support\Collection
    {
        return PayslipLine::query()->whereIn('payslip_id', $run->payslips()->select('id'))->where('head_code', $code)->get();
    }

    public function test_with_no_extras_the_payslip_is_as_before(): void
    {
        $this->stylist();
        $this->app->bind(PayrollExtras::class, NoPayrollExtras::class);
        $run = app(PayrollService::class)->build('2026-07-01');
        $this->assertSame(0, PayslipLine::query()->whereIn('payslip_id', $run->payslips()->select('id'))->where('head_code', 'like', 'BW-%')->count());

        // ⓘ বিউটির বাঁধন থাকলেও, বিউটির কোনো সারি না থাকলে — একই
        $this->app->forgetInstance(PayrollExtras::class);
        $this->app->bind(PayrollExtras::class, \App\Modules\Beauty\Commission\BeautyPayrollExtras::class);
        $again = app(PayrollService::class)->rebuild($run->fresh());
        $this->assertSame(0, PayslipLine::query()->whereIn('payslip_id', $again->payslips()->select('id'))->where('head_code', 'like', 'BW-%')->count());
    }

    public function test_commission_and_tips_come_as_their_own_lines_and_tips_clear_2158(): void
    {
        $this->app->bind(PayrollExtras::class, \App\Modules\Beauty\Commission\BeautyPayrollExtras::class);
        $employee = $this->stylist();
        $pro = Professional::query()->create(['employee_id' => $employee->id, 'display_name' => 'Stylist One', 'engagement' => 'staff']);
        $line = fn (string $source, string $ref, string $amount, string $state = 'approved') => CommissionLine::query()->create([
            'professional_id' => $pro->id, 'source' => $source, 'source_ref' => $ref, 'base' => '0', 'amount' => $amount, 'period' => '2026-07', 'state' => $state]);
        $line('service', 'sale:1', '1500.00');
        $line('product', 'sale:2', '250.00');

        // ⓘ কাউন্টারে টিপ আদায়, বিউটির চেকআউটের একই পথ: ডেবিট টাকার খাত / ক্রেডিট ২১৫৮
        $vouchers = app(VoucherService::class);
        $voucher = $vouchers->post($vouchers->create(['type' => Voucher::RECEIPT, 'trx_date' => '2026-07-14', 'branch_id' => CompanyContext::branchId(), 'narration' => 'Tip'],
            $vouchers->twoLineEntry(type: Voucher::RECEIPT, fromAccountId: (int) StandardChart::accountFor(StandardChart::TIPS_PAYABLE)->id,
                toAccountId: (int) $vouchers->moneyAccounts()->first()->id, amount: '400')));
        $tip = Tip::query()->create(['branch_id' => CompanyContext::branchId(), 'professional_id' => $pro->id, 'professional_name' => 'Stylist One', 'amount' => '400', 'voucher_id' => $voucher->id, 'posted_on' => '2026-07-14']); // ⓘ টিপের দিন = ভাউচারের দিন
        Tip::query()->whereKey($tip->id)->update(['created_at' => '2026-07-14 12:00:00']);
        $engine = app(CommissionEngine::class);
        $engine->takeTips('2026-07');
        $engine->approve('2026-07', $pro->id, null);
        $line('service', 'sale:3', '999.00', 'open'); // অনুমোদন হয়নি — বেতনে নয়

        $run = app(PayrollService::class)->build('2026-07-01');
        $this->assertSame('1750.0000', bcadd((string) $this->lines($run, 'BW-COMMISSION')->sum('amount'), '0', 4));
        $this->assertSame('400.0000', bcadd((string) $this->lines($run, 'BW-TIPS')->sum('amount'), '0', 4));

        $run = $this->confirmedPayroll($run);
        $account = (int) StandardChart::accountFor(StandardChart::TIPS_PAYABLE)->id;
        $tips = bcadd((string) LedgerEntry::query()->where('source_type', PayrollRun::SOURCE_TYPE)->where('source_id', $run->id)
            ->where('account_id', $account)->sum('debit'), '0', 4);
        $this->assertSame('400.0000', $tips, '⛔ টিপ ২১৫৮-এর দায় শোধ করেনি (খরচে গেছে?)।');
        $left = LedgerEntry::query()->where('account_id', $account)->selectRaw('COALESCE(SUM(credit), 0) - COALESCE(SUM(debit), 0) as b')->value('b');
        $this->assertSame(0, bccomp((string) $left, '0', 4), '⛔ বেতনের পরে ২১৫৮-এ দায় রয়ে গেল: '.$left);
        $this->assertSame('payroll:'.$run->id, $tip->fresh()->paid_ref, '⛔ টিপের সারিতে কোন বেতনে দেওয়া হলো তা বসেনি।');
        $this->assertSame(3, CommissionLine::query()->where('payroll_ref', 'payroll:'.$run->id)->where('state', 'paid')->count());
        $this->assertSame('open', CommissionLine::query()->where('source_ref', 'sale:3')->value('state'));

        // ⓘ পরের রানে একই সারি আবার নয়
        $this->assertSame([], app(PayrollExtras::class)->forMonth((int) $employee->id, '2026-07'));
    }
}
