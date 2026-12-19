<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Engines\Commission\CommissionEngine;
use App\Core\Engines\Commission\SaleFacts;
use App\Core\Engines\Rota\RotaEngine;
use App\Core\Engines\Rota\RotaRefused;
use App\Core\Engines\Settlement\SettlementEngine;
use App\Core\Engines\Settlement\SettlementRefused;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Beauty\Commission\BeautyCommissionStore;
use App\Modules\Beauty\Commission\BeautyPayrollExtras;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\Commission\PayTerm;
use App\Modules\Beauty\Models\Franchise\FranchiseAgreement;
use App\Modules\Beauty\Models\Franchise\RoyaltyRun;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Tip;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ Tab2-এর review (CO ১৯ ডিসেম্বর) — টাকা একবারই, ঠিক জায়গায়:
 *   ১) বেতন নিশ্চিত হলে কেবল খসড়ায় ওঠা কমিশন paid; খসড়ার পরে অনুমোদিত সারি পরের বেতনে আসে;
 *   ২) নিট ≤ ০ মাসে কিছু ওঠে না, কাটা পরের মাসের পাওনা থেকে যায়; দুই ঘরে ঠিক গোল, পয়সার বাকি পরের মাসে, বাতিলে ফিরে যায়;
 *   ৩) পুলের টিপ আবার ভাগ করলে কর্মী ধরে মোট নতুন হিসাবের সমান, দিনের মোট টিপের সমান;
 *   ৪) নিজের চাবি ছাড়া অন্য unique ভাঙা ছুড়ে দেয়; বিরতির ভেতরের বুকিং শিফট আটকায়; চুক্তি ছাড়া পাওনা বসে না;
 *   ৫) মাস্টারের ওপরের ভাগ দুই খাতায় — মাস্টারের খরচ/পাওনা, হেড-অফিসের আয়।
 */
final class EveryTakaOfCommissionTipAndRoyaltyLandsOnceTest extends TestCase
{
    use RefreshDatabase;

    private const PERIOD = '2026-07';

    private const NEXT = '2026-08';

    private Company $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        $this->other = Company::query()->whereKeyNot($company->id)->where('is_active', true)->orderBy('id')->firstOrFail();
    }

    private function staff(int $employeeId, string $name = 'Rumi'): Professional
    {
        $pro = Professional::query()->create(['display_name' => $name, 'engagement' => 'staff', 'employee_id' => $employeeId, 'home_branch_id' => CompanyContext::branchId()]);
        PayTerm::query()->create(['professional_id' => $pro->id, 'rules' => ['service' => ['type' => 'percent', 'value' => '10']]]);

        return $pro;
    }

    private function sell(Professional $pro, string $ref, string $gross, string $period = self::PERIOD): void
    {
        app(CommissionEngine::class)->accrueSale(new SaleFacts($ref, CompanyContext::branchId(), $period, 'service', null, $gross, '0', '0', [$pro->id => '100']));
    }

    public function test_only_the_commission_on_the_draft_payslip_is_marked_paid_and_a_later_approval_waits_for_the_next_payroll(): void
    {
        $engine = app(CommissionEngine::class);
        $extras = app(BeautyPayrollExtras::class);
        $pro = $this->staff(990101);

        $this->sell($pro, 'inv-line:a', '1000'); // ১০০
        $engine->approve(self::PERIOD, (int) $pro->id, null);
        $this->assertSame('100.00', $extras->forMonth(990101, self::PERIOD)[0]['amount']);

        // ⓘ খসড়ার পরে, নিশ্চিতের আগে — নতুন অনুমোদিত সারি
        $this->sell($pro, 'inv-line:b', '500'); // ৫০
        $engine->approve(self::PERIOD, (int) $pro->id, null);
        $extras->settled(990101, self::PERIOD, 'payroll:1');

        $this->assertSame('paid', CommissionLine::query()->where('source_ref', 'inv-line:a')->value('state'));
        $late = CommissionLine::query()->where('source_ref', 'inv-line:b')->firstOrFail();
        $this->assertSame(['approved', null], [$late->state, $late->payroll_ref], '⛔ payslip-এ না ওঠা কমিশন paid হলো।');

        // ⓘ পরের মাসের বেতনে আসে
        $this->assertSame('50.00', $extras->forMonth(990101, self::NEXT)[0]['amount']);
    }

    public function test_a_line_on_one_months_draft_is_not_taken_again_by_the_next_months_draft(): void
    {
        $engine = app(CommissionEngine::class);
        $extras = app(BeautyPayrollExtras::class);
        $pro = $this->staff(990107);

        $this->sell($pro, 'inv-line:h', '1000'); // ১০০
        $engine->approve(self::PERIOD, (int) $pro->id, null);
        $this->assertSame('100.00', $extras->forMonth(990107, self::PERIOD)[0]['amount']);
        // ⓘ জুলাই এখনো নিশ্চিত হয়নি, আগস্টের খসড়া — জুলাইয়ের সারি আবার নয়
        $this->assertSame([], $extras->forMonth(990107, self::NEXT), '⛔ একই সারি দুই মাসের payslip-এ।');
        $extras->settled(990107, self::PERIOD, 'payroll:7');
        $this->assertSame('paid', CommissionLine::query()->where('source_ref', 'inv-line:h')->value('state'), '⛔ জুলাইয়ের payslip-এ ওঠা সারি paid হলো না।');

        // ⓘ carry-র উল্টো সারি অনুমোদিত হয়েই বসে
        $this->sell($pro, 'inv-line:i', '1000.06');
        $engine->approve(self::PERIOD, (int) $pro->id, null);
        $extras->forMonth(990107, self::PERIOD);
        $extras->settled(990107, self::PERIOD, 'payroll:8');
        CommissionLine::query()->where('source_ref', 'carry:payroll:8:carry')->update(['payroll_ref' => 'payroll:9', 'state' => 'paid']);
        $extras->unsettled('payroll:8');
        $this->assertSame('approved', CommissionLine::query()->where('source_ref', 'like', 'uncarry:%')->value('state'));
    }

    public function test_a_cancelled_draft_lets_its_lines_go_to_the_next_payroll(): void
    {
        $engine = app(CommissionEngine::class);
        $extras = app(BeautyPayrollExtras::class);
        $pro = $this->staff(990108);
        $other = $this->staff(990109, 'Other');

        $this->sell($pro, 'inv-line:j', '1000'); // ১০০
        $this->sell($other, 'inv-line:k', '2000'); // ২০০
        $engine->approve(self::PERIOD, null, null);
        // ⓘ এক রানে দুই কর্মী — একজনের খসড়া আবার বানালে অন্যজনের দাগ যায় না
        $this->assertSame('100.00', $extras->forMonth(990108, self::PERIOD, 'payroll:20')[0]['amount']);
        $this->assertSame('200.00', $extras->forMonth(990109, self::PERIOD, 'payroll:20')[0]['amount']);
        $extras->forMonth(990108, self::PERIOD, 'payroll:20');
        $this->assertSame('payroll:20', CommissionLine::query()->where('source_ref', 'inv-line:k')->value('payroll_hold'));
        $this->assertSame([], $extras->forMonth(990108, self::NEXT, 'payroll:21'), '⛔ চালু খসড়ার সারি আরেক রানে।');

        // ⓘ খসড়া বাতিল (HR cancel() → unsettled) — দাগ খোলে, পরের বেতনে ওঠে
        $extras->unsettled('payroll:20');
        $this->assertNull(CommissionLine::query()->where('source_ref', 'inv-line:j')->value('payroll_hold'));
        $this->assertSame('100.00', $extras->forMonth(990108, self::NEXT, 'payroll:21')[0]['amount'], '⛔ বাতিল খসড়ার সারি আটকে রইল।');
        $extras->settled(990108, self::NEXT, 'payroll:21');
        $this->assertSame('payroll:21', CommissionLine::query()->where('source_ref', 'inv-line:j')->value('payroll_ref'));
    }

    public function test_a_month_whose_refunds_outweigh_its_commission_pays_nothing_and_the_cut_waits_for_the_next_month(): void
    {
        $engine = app(CommissionEngine::class);
        $extras = app(BeautyPayrollExtras::class);
        $pro = $this->staff(990102);

        $this->sell($pro, 'inv-line:c', '1000', '2026-06'); // জুনে +১০০ (আগেই দেওয়া ধরা যাক — জুলাইয়ের হিসাবে নেই)
        $engine->reverseSale('inv-line:c', 'ret:c', '1', self::PERIOD); // জুলাইয়ে পুরো ফেরত −১০০
        $this->sell($pro, 'inv-line:f', '500'); // জুলাইয়ে +৫০ → নিট −৫০
        $engine->approve(self::PERIOD, (int) $pro->id, null);

        $this->assertSame([], $extras->forMonth(990102, self::PERIOD));
        $extras->settled(990102, self::PERIOD, 'payroll:2');
        $this->assertSame(0, CommissionLine::query()->where('professional_id', $pro->id)->whereNotNull('payroll_ref')->count(), '⛔ ঋণাত্মক সারি paid — কাটা হারাল।');

        $this->sell($pro, 'inv-line:e', '1000', self::NEXT); // +১০০
        $engine->approve(self::NEXT, (int) $pro->id, null);
        $this->assertSame('50.00', $extras->forMonth(990102, self::NEXT)[0]['amount'], '⛔ আগের মাসের কাটা পরের মাসে বসেনি।');
    }

    public function test_the_payslip_rounds_to_the_paisa_and_the_remainder_is_carried_then_taken_back_on_cancel(): void
    {
        $engine = app(CommissionEngine::class);
        $extras = app(BeautyPayrollExtras::class);
        $pro = $this->staff(990103);

        $this->sell($pro, 'inv-line:r', '1000.06'); // ১০০.০০৬
        $engine->approve(self::PERIOD, (int) $pro->id, null);
        $this->assertSame('100.01', $extras->forMonth(990103, self::PERIOD)[0]['amount'], '⛔ গোল নয়, কাটা হলো।');
        $extras->settled(990103, self::PERIOD, 'payroll:3');

        $carry = CommissionLine::query()->where('source_ref', 'carry:payroll:3:carry')->firstOrFail();
        $this->assertSame(['-0.0040', self::NEXT, 'approved'], [(string) $carry->amount, (string) $carry->period, (string) $carry->state]);
        $this->assertSame('100.0060', bcadd('100.01', (string) $carry->amount, 4), '⛔ পয়সার বাকি হারাল।');

        $extras->unsettled('payroll:3');
        $this->assertNull(CommissionLine::query()->where('source_ref', 'carry:payroll:3:carry')->first());
        $this->assertSame('approved', CommissionLine::query()->where('source_ref', 'inv-line:r')->value('state'));
    }

    public function test_a_tip_pool_shared_again_after_a_late_shift_and_a_late_tip_still_adds_up_to_the_tips(): void
    {
        $engine = app(CommissionEngine::class);
        $rota = app(RotaEngine::class);
        $branch = (int) CompanyContext::branchId();
        $day = '2026-07-14';
        $a = $this->staff(990104, 'A');
        $b = $this->staff(990105, 'B');
        $tip = function (string $amount) use ($branch, $day): void {
            // ⓘ টিপ গোনা হয় খাতায় বসলে (voucher_id, abos-64-এর "posted" scope)
            $vouchers = app(\App\Modules\Accounts\Services\VoucherService::class);
            $voucher = $vouchers->post($vouchers->create(['type' => \App\Modules\Accounts\Models\Voucher::RECEIPT, 'trx_date' => $day, 'branch_id' => $branch, 'narration' => 'Tip'],
                $vouchers->twoLineEntry(type: \App\Modules\Accounts\Models\Voucher::RECEIPT, fromAccountId: (int) StandardChart::accountFor(StandardChart::TIPS_PAYABLE)->id,
                    toAccountId: (int) $vouchers->moneyAccounts()->first()->id, amount: $amount)));
            $t = Tip::query()->create(['branch_id' => $branch, 'professional_id' => null, 'professional_name' => 'Pool', 'amount' => $amount, 'voucher_id' => $voucher->id, 'posted_on' => $day]); // ⓘ পুলের দিন = ভাউচারের দিন (posted_on)
            Tip::unposted()->whereKey($t->id)->update(['created_at' => $day.' 12:00:00']);
        };
        $share = fn (Professional $p): string => bcadd((string) CommissionLine::query()->where('professional_id', $p->id)->where('source', 'tip')->sum('amount'), '0', 4);

        // ⓘ কাজের মিনিট = রোস্টার ∩ শাখা খোলার সময় ([[ScheduleEngine::workable()]]) — প্রোফাইল ছাড়া শাখা "কখনো খোলা নয়", পুল ভাগই হত না (Mac রান bq3)
        \App\Modules\Beauty\Models\BranchProfile::query()->updateOrCreate(['branch_id' => $branch],
            ['timezone' => 'Asia/Dhaka', 'currency' => 'BDT', 'opens' => json_encode(array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['09:00', '21:00']]))]);
        $rota->put((int) $a->id, $branch, $day, '10:00', '14:00', [], null); // ২৪০ মিনিট
        $tip('300');
        $engine->takeTips(self::PERIOD);
        $this->assertSame('300.0000', $share($a));

        $rota->put((int) $b->id, $branch, $day, '10:00', '12:00', [], null); // ১২০ মিনিট
        $tip('60'); // মোট ৩৬০
        $engine->takeTips(self::PERIOD);
        $this->assertSame(['240.0000', '120.0000'], [$share($a), $share($b)], '⛔ আবার ভাগে পুরোনো ভাগ বাদ যায়নি।');

        $before = CommissionLine::query()->count();
        $engine->takeTips(self::PERIOD);
        $this->assertSame($before, CommissionLine::query()->count(), '⛔ কিছু না বদলালেও নতুন সারি।');
    }

    public function test_only_its_own_unique_key_is_taken_for_a_second_call(): void
    {
        $store = app(BeautyCommissionStore::class);
        $pro = $this->staff(990106);
        $line = ['branch_id' => null, 'professional_id' => (int) $pro->id, 'source' => 'service', 'source_ref' => 'u:1', 'base' => '0', 'amount' => '1', 'period' => self::PERIOD];
        $this->assertTrue($store->addLine($line));
        $this->assertFalse($store->addLine($line));

        // ⓘ অন্য চাবির ভুল চাপা পড়ে না — public_id এখন mass-assign-এই থামে (fillable নয়), নইলে unique-এর দেয়ালে; দুটোই বাইরে আসে
        try {
            $store->addLine([...$line, 'source_ref' => 'u:2', 'public_id' => (string) CommissionLine::query()->where('source_ref', 'u:1')->value('public_id')]);
            $this->fail('⛔ অন্য চাবির ভুল চুপচাপ গিলে ফেলা হল।');
        } catch (QueryException|\Illuminate\Database\Eloquent\MassAssignmentException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_a_new_break_over_a_booking_does_not_slip_into_the_rota(): void
    {
        $rota = app(RotaEngine::class);
        $branch = (int) CompanyContext::branchId();
        $pro = Professional::query()->create(['display_name' => 'Tania', 'home_branch_id' => $branch, 'engagement' => 'staff']);
        $day = CarbonImmutable::parse('2026-07-20', 'Asia/Dhaka');
        $rota->put((int) $pro->id, $branch, $day->toDateString(), '10:00', '19:00', [], null);

        $service = Service::query()->forceCreate(['company_id' => CompanyContext::id(), 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 60, 'price' => '1000']);
        $at = fn (string $hm): string => $day->setTimeFromTimeString($hm)->utc()->format('Y-m-d H:i:s');
        $appointment = Appointment::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $branch, 'channel' => 'desk', 'state' => 'confirmed',
            'starts_at' => $at('13:30'), 'ends_at' => $at('14:30')]);
        AppointmentLine::query()->forceCreate(['company_id' => CompanyContext::id(), 'appointment_id' => $appointment->id, 'service_id' => $service->id,
            'professional_id' => $pro->id, 'starts_at' => $at('13:30'), 'ends_at' => $at('14:30')]);

        try {
            $rota->put((int) $pro->id, $branch, $day->toDateString(), '10:00', '19:00', [['13:00', '14:00']], null);
            $this->fail('⛔ বুকিংয়ের ওপর বিরতি বসে গেল।');
        } catch (RotaRefused $e) {
            $this->assertSame('bookings_outside', $e->reason);
        }
        $rota->put((int) $pro->id, $branch, $day->toDateString(), '10:00', '19:00', [['15:00', '16:00']], null); // বুকিং ছোঁয় না
    }

    public function test_nothing_is_owed_to_a_company_without_a_live_agreement(): void
    {
        try {
            app(SettlementEngine::class)->redeemElsewhere((int) $this->other->id, null, 'gift', null, 'G-1', '500', CarbonImmutable::now(), null);
            $this->fail('⛔ চুক্তি ছাড়া পাওনা বসল।');
        } catch (SettlementRefused $e) {
            $this->assertSame('no_agreement', $e->reason);
        }
    }

    public function test_the_head_office_share_of_a_sub_franchise_royalty_lands_in_both_books(): void
    {
        $us = (int) CompanyContext::id();
        // ⓘ হেড-অফিস (অন্য কোম্পানি) → আমরা মাস্টার, ২০% ওপরে যায়
        $parent = CompanyContext::forCompany((int) $this->other->id, fn () => FranchiseAgreement::query()->create(['franchisee_company_id' => $us,
            'document_no' => 'FA-M-1', 'type' => 'master', 'master_share_percent' => '20', 'royalty' => ['mode' => 'percent', 'percent' => '2'],
            'starts_on' => now()->subYear()->toDateString(), 'state' => 'active']));
        $sub = FranchiseAgreement::query()->create(['franchisee_company_id' => $this->other->id, 'parent_agreement_id' => $parent->id, 'document_no' => 'FA-S-1',
            'type' => 'unit', 'royalty' => ['mode' => 'percent', 'percent' => '6'], 'starts_on' => now()->subYear()->toDateString(), 'state' => 'active']);
        $run = RoyaltyRun::query()->create(['agreement_id' => $sub->id, 'period' => now()->subMonth()->format('Y-m'), 'net_sales' => '100000',
            'royalty' => '6000', 'marketing' => '0', 'master_share' => '1200', 'vat' => '0', 'wht' => '0', 'total_due' => '6000', 'workings' => [], 'state' => 'approved']);

        app(SettlementEngine::class)->invoiceRun((int) $run->id, null);
        $run->refresh();

        $sides = [[$us, (int) $run->master_voucher_id, [StandardChart::FRANCHISE_ROYALTY_EXPENSE => '1200.0000', StandardChart::INTER_COMPANY => '-1200.0000']],
            [(int) $this->other->id, (int) $run->head_office_voucher_id, [StandardChart::INTER_COMPANY => '1200.0000', StandardChart::FRANCHISE_ROYALTY_INCOME => '-1200.0000']]];
        foreach ($sides as [$company, $voucherId, $want]) {
            $this->assertGreaterThan(0, $voucherId, '⛔ মাস্টারের ভাগের ভাউচার নেই।');
            $this->assertSame($company, (int) Voucher::withoutGlobalScopes()->findOrFail($voucherId)->company_id);
            $got = CompanyContext::forCompany($company, fn () => collect($want)->map(fn ($_, $code) => bcadd((string) LedgerEntry::withoutGlobalScopes()
                ->where('company_id', $company)->where('source_type', 'journal_voucher')->where('source_id', $voucherId)->where('account_id', StandardChart::accountFor((string) $code)->id)
                ->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) as b')->value('b'), '0', 4))->all());
            $this->assertSame($want, $got);
        }
    }
}
