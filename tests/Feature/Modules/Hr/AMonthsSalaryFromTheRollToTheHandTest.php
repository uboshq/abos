<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Hr;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Security\FieldSecurity;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Approval;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\PayrollRun;
use App\Modules\Hr\Models\SalaryHead;
use App\Modules\Hr\Services\SalaryHeadService;
use App\Modules\Hr\Services\SalaryStructureService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PutsMoneyInTheTill;
use Tests\SignsTheSecondHand;
use Tests\TestCase;

/**
 * ⭐ এক মাসের বেতন, হাজিরা থেকে হাতে টাকা পর্যন্ত — এক দৌড়ে (৩০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ প্রতিটা ধাপের নিজের টেস্ট আছে, কিন্তু সবগুলো পরপর এক কোম্পানিতে কেউ চালাত না — এক ধাপের ফল পরের ধাপে ঠিক পৌঁছায় কি না
 * সেটা কেউ দেখত না। এখানে পর্দার দরজা দিয়ে: হাজিরা → রান → সই → নিশ্চিত → ব্যাংক ফাইল, পেস্লিপ → টাকা দেওয়া → বাতিল আটকায়।
 *
 * ⓘ অঙ্কগুলো হাতে কষা, কোড থেকে নেওয়া নয়: আগস্ট ৩১ দিন, দুই দিন কামাই —
 *   ব্যাংকের কর্মী: (৩১,০০০ + ৫০% বাড়িভাড়া ১৫,৫০০) × ২৯/৩১ = ৪৩,৫০০; নগদের কর্মী: পুরো মাস, ১৫,৫০০। মোট ৫৯,০০০।
 */
final class AMonthsSalaryFromTheRollToTheHandTest extends TestCase
{
    use PutsMoneyInTheTill;
    use RefreshDatabase;
    use SignsTheSecondHand;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->travelTo('2026-09-05 10:00:00');

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        app(StandardChart::class)->install();
        app(SalaryHeadService::class)->installDefaults();
        app(SettingsService::class)->set('hr.attendance_affects_salary', true);

        // ⓘ ডেমোর মালিক-কর্মী বাদ — মোটে কেবল নিচের দুইজন
        Employee::query()->delete();
    }

    protected function tearDown(): void
    {
        CompanyContext::clear();
        parent::tearDown();
    }

    public function test_the_roll_the_run_the_signature_the_bank_file_and_the_payment_all_say_one_figure(): void
    {
        $banked = $this->employeeWithSignedDetails(['code' => 'E2E-BANK', 'name_en' => 'Bank Hand', 'joining_date' => '2026-01-15',
            'payment_method' => 'bank', 'bank_name' => 'Sonali', 'bank_account_no' => '1234567890', 'bank_account_name' => 'Bank Hand']);
        $cashed = $this->employeeWithSignedDetails(['code' => 'E2E-CASH', 'name_en' => 'Cash Hand', 'joining_date' => '2026-01-15',
            'payment_method' => 'cash']);

        $this->salary($banked, 'BASIC', '31000');
        $this->salary($banked, 'HRA', '50');
        $this->salary($cashed, 'BASIC', '15500');
        $owedBefore = $this->owed();

        // ── ১. হাজিরা — পর্দা থেকে, দুই দিন কামাই
        foreach (['2026-08-03', '2026-08-04'] as $day) {
            $this->post(route('hr.attendance.store'), ['work_date' => $day, 'rows' => [
                $banked->id => ['status' => 'absent'],
                $cashed->id => ['status' => 'present'],
            ]])->assertSessionHasNoErrors();
        }

        // ── ২. রান — কেরানি বানান; খসড়া, খাতায় কিছু নয়
        $maker = $this->payrollClerk();
        $this->as($maker)->post(route('hr.payroll.store'), ['month' => '2026-08'])->assertSessionHasNoErrors();
        $run = PayrollRun::query()->latest('id')->firstOrFail();

        $this->assertSame(2, (int) $run->employee_count, 'রানে দুইজনই থাকার কথা');
        $this->assertAmount('59000', $run->net_total, 'রানের নিট হাতে কষা অঙ্ক নয়');
        $this->assertAmount('43500', $run->payslips()->where('employee_id', $banked->id)->value('net'), 'কামাইয়ের কাটা ঠিক নয়');
        $this->assertAmount('15500', $run->payslips()->where('employee_id', $cashed->id)->value('net'), 'পুরো মাসের বেতন কমল');
        $this->assertSame($owedBefore, $this->owed(), '⛔ খসড়া রান খাতায় বসল');

        // ── ৩. সই — বানানেওয়ালার চাপে থামে, আরেকজন দেখে সই দেন
        $this->as($maker)->post(route('hr.payroll.confirm', $run));
        $this->assertSame(DocumentStatus::DRAFT, (string) $run->fresh()->status, '⛔ সই ছাড়াই রান খাতায় বসল');
        $this->as($maker)->get(route('hr.payroll.bank_file', $run));
        $this->assertSame(DocumentStatus::DRAFT, (string) $run->fresh()->status);

        $approval = app(ApprovalEngine::class)->latestFor($run->fresh(), 'payroll');
        $this->assertNotNull($approval, 'সইয়ের অনুরোধ বসেনি');
        $this->as($this->payrollClerk())->post(route('approval.inbox.approve', $approval->id))->assertRedirect();
        $this->assertSame(Approval::APPROVED, (string) $approval->fresh()->status);

        // ── ৪. নিশ্চিত — খাতায় ঠিক নিটটুকু দেনা, আর জাবেদা মেলে
        $this->as($maker)->post(route('hr.payroll.confirm', $run))->assertSessionHasNoErrors();
        $this->assertSame(DocumentStatus::CONFIRMED, (string) $run->fresh()->status);
        $this->inCompany();
        $this->assertAmount('59000', bcsub($this->owed(), $owedBefore, 4), '⛔ প্রদেয় বেতন রানের নিটের সমান নয়');

        $entries = LedgerEntry::query()->where('source_type', PayrollRun::SOURCE_TYPE)->where('source_id', $run->id);
        $this->assertAmount('59000', (clone $entries)->sum('debit'), 'বেতন-খরচ ঠিক নয়');
        $this->assertAmount('59000', (clone $entries)->sum('credit'), 'জাবেদা মেলে না');

        // ── ৫. ব্যাংক ফাইল — কেবল ব্যাংকের কর্মী, তাঁর নিট; পেস্লিপ খোলে
        // ⓘ হিসাব নম্বর পরিচয়ের তথ্য: বেতনের চাবি একা যথেষ্ট নয়, `hr.identity.view`-ও লাগে
        $this->as($maker)->get(route('hr.payroll.bank_file', $run))->assertForbidden();
        $file = (string) $this->as($this->payrollClerk('hr.identity.view'))->get(route('hr.payroll.bank_file', $run))->assertOk()->getContent();
        $this->assertStringContainsString('1234567890', $file);
        $this->assertStringContainsString('43500.00', $file);
        $this->assertStringNotContainsString('E2E-CASH', $file, '⛔ নগদের কর্মী ব্যাংক ফাইলে');
        $this->as($maker)->get(route('hr.payroll.payslips', $run))->assertOk();

        // ── ৬. টাকা দেওয়া — ভাউচারে; দেনা আগের জায়গায়, নগদ ঠিক ততটাই কমে
        $this->as($this->owner);
        $this->inCompany();
        $till = app(CashTillService::class)->ensurePrimaryTill();
        $this->putMoneyIn($till->account, '100000', '2026-09-01');
        $cashBefore = $this->balance((int) $till->account_id);
        $vouchers = app(VoucherService::class);
        $vouchers->post($vouchers->create(
            ['type' => Voucher::PAYMENT, 'trx_date' => '2026-09-05', 'amount' => '59000', 'narration' => 'আগস্টের বেতন'],
            [
                ['account_id' => StandardChart::find(StandardChart::SALARY_PAYABLE)->id, 'debit' => '59000', 'credit' => '0'],
                ['account_id' => (int) $till->account_id, 'debit' => '0', 'credit' => '59000'],
            ],
        ));

        $this->assertSame($owedBefore, $this->owed(), '⛔ বেতন দেওয়ার পরেও দেনা রয়ে গেল');
        $this->assertAmount('59000', bcsub($cashBefore, $this->balance((int) $till->account_id), 4), 'নগদ ঠিক ততটা কমেনি');

        // ── ৭. দেওয়া হয়ে গেলে রান বাতিল হয় না, আর একই মাস দ্বিতীয়বার নয়
        $this->as($maker)->post(route('hr.payroll.cancel', $run), ['reason' => 'ভুল'])->assertSessionHasErrors('status');
        $this->assertSame(DocumentStatus::CONFIRMED, (string) $run->fresh()->status, '⛔ দেওয়া বেতনের রান বাতিল হল');
        $this->as($maker)->post(route('hr.payroll.store'), ['month' => '2026-08'])->assertSessionHasErrors();
        $this->inCompany();
        $this->assertSame(1, PayrollRun::query()->whereDate('month', '2026-08-01')->count(), '⛔ একই মাসের দ্বিতীয় রান');
    }

    // ── সহায়ক ───────────────────────────────────────────────────────────

    private function salary(Employee $employee, string $head, string $value): void
    {
        app(SalaryStructureService::class)->set($employee, SalaryHead::query()->where('code', $head)->firstOrFail(), '2026-01-15', $value);
    }

    private function payrollClerk(string ...$more): User
    {
        return $this->secondHandIn((int) $this->company->id,
            'approval.decide', 'hr.employee.view', 'hr.payroll.view', 'hr.payroll.manage', 'hr.salary.view', ...$more);
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();
        FieldSecurity::forget();

        return $this->actingAs($user->fresh());
    }

    /** ⓘ অনুরোধের পরে প্রসঙ্গ মোছা থাকতে পারে — সরাসরি পড়ার আগে আবার বসানো */
    private function inCompany(): void
    {
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    private function owed(): string
    {
        return bcsub('0', $this->balance((int) StandardChart::find(StandardChart::SALARY_PAYABLE)->id), 4);
    }

    private function balance(int $accountId): string
    {
        return bcadd((string) LedgerEntry::query()->where('account_id', $accountId)
            ->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) as n')->value('n'), '0', 4);
    }

    private function assertAmount(string $expected, mixed $actual, string $message = ''): void
    {
        $this->assertSame(0, bccomp($expected, (string) $actual, 4), $message." — আশা {$expected}, পাওয়া {$actual}");
    }
}
