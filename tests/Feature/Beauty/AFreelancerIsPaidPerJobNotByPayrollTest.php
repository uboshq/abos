<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Contracts\PayrollExtras;
use App\Core\Engines\Commission\CommissionEngine;
use App\Core\Engines\Commission\CommissionRefused;
use App\Core\Engines\Commission\SaleFacts;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Beauty\Commission\BeautyPayrollExtras;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\Commission\CommissionPlan;
use App\Modules\Beauty\Models\Commission\PayTerm;
use App\Modules\Beauty\Models\Professional;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PutsMoneyInTheTill;
use Tests\TestCase;

/**
 * ⭐ ফ্রিল্যান্সার (মালিক, ১৯ ডিসেম্বর ২০২৬: "কাজের অনুপাতে প্রতিটা কাজের সাথে টাকা"; "প্রত্যেক চুল কাটা বা কাস্টমারের সাথে বিলের ভাগাভাগি,
 *   পার্সেন্টেজে, টাকায়, বিভিন্নভাবে"):
 *   শতাংশ, প্রতি কাজে নির্দিষ্ট, সেবা ধরে হার, কর্মীর নিজের হার পরিকল্পনার ওপরে, মালের খরচ আগে বাদ, পণ্যের ভাগ, দুজনের ভাগাভাগি,
 *   ফেরতে উল্টো, দিন শেষে নিষ্পত্তি — উৎসে কর কেটে টাকা দেওয়ার ভাউচার, ২১৫৯ শূন্যে; বেতনে (payslip) কিছুই নয়।
 */
final class AFreelancerIsPaidPerJobNotByPayrollTest extends TestCase
{
    use PutsMoneyInTheTill;
    use RefreshDatabase;

    private const PERIOD = '2026-07';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
    }

    private function sale(string $ref, array $shares, string $gross, string $vat = '0', string $kind = 'service', ?int $item = null, string $material = '0', string $qty = '1'): SaleFacts
    {
        return new SaleFacts($ref, CompanyContext::branchId(), self::PERIOD, $kind, $item, $gross, '0', $vat, $shares, $material, $qty);
    }

    /**
     * ⓘ দোকানের টাকার খাত, আগে খাতার নিয়মে টাকা রাখা ([[PutsMoneyInTheTill]]) — খালি টিল থেকে নগদ বের হয় না ([[CashOnHand]]);
     *   ডেমোর কোম্পানিতে টিল ছাড়া টাকার খাত নেই (Mac রান bq3)। এখানে দেখা কমিশনের অঙ্ক, টিলের জের নয়।
     */
    private function payFrom(): int
    {
        $account = app(VoucherService::class)->moneyAccounts()->first();
        $this->putMoneyIn($account, '5000');

        return (int) $account->id;
    }

    private function earned(Professional $p): string
    {
        return bcadd((string) CommissionLine::query()->where('professional_id', $p->id)->sum('amount'), '0', 4);
    }

    public function test_every_kind_of_share_then_a_refund_then_settled_at_day_end_and_never_on_a_payslip(): void
    {
        $engine = app(CommissionEngine::class);
        $plan = CommissionPlan::query()->create(['name' => 'Freelance chair', 'active' => true, 'rules' => [
            'service' => ['type' => 'percent', 'value' => '40'],
            'product' => ['type' => 'percent', 'value' => '10'],
            'per_service' => [7 => ['type' => 'fixed', 'value' => '300']],
            'material' => ['on' => true, 'mode' => 'recipe'],
        ]]);
        $free = Professional::query()->create(['display_name' => 'Rina (freelance)', 'engagement' => 'freelance', 'employee_id' => 990001]);
        // ⓘ কর্মীর নিজের হার পরিকল্পনার ওপরে: সেবায় ৫০%
        PayTerm::query()->create(['professional_id' => $free->id, 'plan_id' => $plan->id, 'rules' => ['service' => ['type' => 'percent', 'value' => '50']]]);
        $partner = Professional::query()->create(['display_name' => 'Mitu (freelance)', 'engagement' => 'freelance']);
        PayTerm::query()->create(['professional_id' => $partner->id, 'freelance_percent' => '30']); // পরিকল্পনা নেই — নিজের শতাংশ

        // ১) শতাংশ + মালের খরচ আগে বাদ: ১১৫০ − ১৫০ ভ্যাট = ১০০০ − ২০০ মাল = ৮০০ × ৫০% (কর্মীর নিজের হার) = ৪০০
        $engine->accrueSale($this->sale('inv-line:1', [$free->id => '100'], '1150', '150', 'service', null, '200'));
        $this->assertSame('400.0000', $this->earned($free), '⛔ মাল বাদ / কর্মীর নিজের হার ঠিক বসেনি।');

        // ২) সেবা ধরে প্রতি কাজে নির্দিষ্ট: ৩০০ × ২ কাজ = ৬০০ (সবচেয়ে নির্দিষ্টটা জেতে)
        $engine->accrueSale($this->sale('inv-line:2', [$free->id => '100'], '2000', '0', 'service', 7, '0', '2'));
        $this->assertSame('1000.0000', $this->earned($free));

        // ৩) পণ্য বিক্রির ভাগ: ৫০০ × ১০% = ৫০ (পরিকল্পনার)
        $engine->accrueSale($this->sale('inv-line:3', [$free->id => '100'], '500', '0', 'product'));
        $this->assertSame('1050.0000', $this->earned($free));

        // ৪) দুজনের ভাগাভাগি ৬০/৪০: ভিত্তি ১০০০ (মাল নেই) → রিনা ৬০০ × ৫০% = ৩০০, মিতু ৪০০ × ৩০% = ১২০
        $engine->accrueSale($this->sale('inv-line:4', [$free->id => '60', $partner->id => '40'], '1000'));
        $this->assertSame('1350.0000', $this->earned($free));
        $this->assertSame('120.0000', $this->earned($partner));

        // ৫) ফেরত: প্রথম কাজ পুরো ফেরত — উল্টো সারি
        $engine->reverseSale('inv-line:1', 'ret:1', '1', self::PERIOD);
        $this->assertSame('950.0000', $this->earned($free));
        $this->assertSame(0, CommissionLine::query()->where('professional_id', $free->id)->where('source', '!=', 'freelance')->count(), '⛔ ফ্রিল্যান্সারের সারি অন্য উৎসে গেল।');

        // ৬) দিন শেষে নিষ্পত্তি, উৎসে কর ১০%: ৯৫০ → কর ৯৫, হাতে ৮৫৫
        app(SettingsService::class)->set('beauty.freelance_settle', 'daily');
        app(SettingsService::class)->set('beauty.freelance_wht_percent', '10');
        $cash = $this->payFrom();
        // ⓘ অনুমোদন ছাড়া টাকায় নয় (Tab2-এর review, CO ১৯ ডিসেম্বর)
        try {
            $engine->settleFreelance((int) $free->id, CarbonImmutable::now(), $cash, null);
            $this->fail('⛔ অনুমোদন না পাওয়া ফ্রিল্যান্স সারি টাকায় গেল।');
        } catch (CommissionRefused $e) {
            $this->assertSame('nothing_due', $e->reason);
        }
        $engine->approve(self::PERIOD, (int) $free->id, null);
        $paid = $engine->settleFreelance((int) $free->id, CarbonImmutable::now(), $cash, null);
        $this->assertSame(['950.0000', '95.0000', '855.0000'], [$paid['gross'], $paid['wht'], $paid['net']]);
        $this->assertSame(0, CommissionLine::query()->where('professional_id', $free->id)->whereNull('payroll_ref')->count());

        $balance = fn (string $code): string => bcadd((string) LedgerEntry::query()->where('account_id', StandardChart::accountFor($code)->id)
            ->selectRaw('COALESCE(SUM(credit), 0) - COALESCE(SUM(debit), 0) as b')->value('b'), '0', 4);
        $this->assertSame('0.0000', $balance(StandardChart::FREELANCE_PAYABLE), '⛔ নিষ্পত্তির পরে ২১৫৯-এ দায় রয়ে গেল।');
        $this->assertSame('95.0000', $balance(StandardChart::TAX_DEDUCTED_AT_SOURCE), '⛔ উৎসে কর ২১২১-এ বসেনি।');
        $this->assertSame('-950.0000', $balance(StandardChart::FREELANCE_FEES), '⛔ ফি-র খরচ ৫২২৯-এ বসেনি।');

        // আবার নিষ্পত্তি — কিছু বাকি নেই
        try {
            $engine->settleFreelance((int) $free->id, CarbonImmutable::now(), $cash, null);
            $this->fail('⛔ একই পাওনা দুবার দেওয়া হলো।');
        } catch (CommissionRefused $e) {
            $this->assertSame('nothing_due', $e->reason);
        }

        // ৭) বেতনে কিছুই নয় — ফ্রিল্যান্সার কর্মচারী নন
        $this->app->bind(PayrollExtras::class, BeautyPayrollExtras::class);
        $engine->approve(self::PERIOD, (int) $partner->id, null);
        $this->assertSame([], app(PayrollExtras::class)->forMonth(990001, self::PERIOD), '⛔ ফ্রিল্যান্সারের পাওনা payslip-এ এল।');

        // মাস বন্ধে খাতায় তোলা আর একবারই
        $engine->closePeriod(self::PERIOD);
        $this->assertSame(0, CommissionLine::query()->where('source', 'freelance')->whereNull('accrual_ref')->count());
        $this->assertSame('120.0000', $balance(StandardChart::FREELANCE_PAYABLE), '⛔ মিতুর না-দেওয়া পাওনা ২১৫৯-এ নেই।');
        $engine->closePeriod(self::PERIOD);
        $this->assertSame('120.0000', $balance(StandardChart::FREELANCE_PAYABLE), '⛔ মাস বন্ধ দুবার — দাখিলা দুবার।');
    }

    public function test_weekly_settlement_waits_for_the_week_to_end_and_staff_cannot_be_settled_here(): void
    {
        $engine = app(CommissionEngine::class);
        $free = Professional::query()->create(['display_name' => 'Weekly', 'engagement' => 'freelance']);
        PayTerm::query()->create(['professional_id' => $free->id, 'freelance_percent' => '40']);
        $staff = Professional::query()->create(['display_name' => 'Staff', 'engagement' => 'staff']);
        app(SettingsService::class)->set('beauty.freelance_settle', 'weekly');
        $engine->accrueSale($this->sale('inv-line:9', [$free->id => '100'], '1000'));
        $cash = $this->payFrom();

        // ⓘ আজকের কাজ এই সপ্তাহের — সপ্তাহ শেষ না হলে নিষ্পত্তি নয়
        try {
            $engine->settleFreelance((int) $free->id, CarbonImmutable::now(), $cash, null);
            $this->fail('⛔ চলতি সপ্তাহের কাজ সাপ্তাহিক নিষ্পত্তিতে গেল।');
        } catch (CommissionRefused $e) {
            $this->assertSame('nothing_due', $e->reason);
        }
        $engine->approve(self::PERIOD, (int) $free->id, null);
        $this->assertSame('400.0000', $engine->settleFreelance((int) $free->id, CarbonImmutable::now()->addWeek(), $cash, null)['gross']);

        $this->expectException(CommissionRefused::class);
        $engine->settleFreelance((int) $staff->id, CarbonImmutable::now(), $cash, null);
    }
}
