<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Engines\Commission\CommissionEngine;
use App\Core\Engines\Commission\CommissionRefused;
use App\Core\Engines\Commission\SaleFacts;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\Commission\CommissionPlan;
use App\Modules\Beauty\Models\Commission\PayTerm;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Tip;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ কমিশন ইঞ্জিন: শতাংশ আর নির্দিষ্ট, সেবা ধরে নিয়ম, ভাগাভাগি, ভিত্তি থেকে ছাড় আর ভ্যাট বাদ, ফেরতে উল্টো সারি, একই সূত্র দুবার নয়,
 *   মাস বন্ধে ধাপের বাড়তি আর লক্ষ্যের বোনাস, চেয়ার-ভাড়া (কমিশন নেই, ভাড়ার ঋণাত্মক সারি), ফ্রিল্যান্স, অনুমোদন।
 */
final class CommissionEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(\App\Modules\Accounts\Services\StandardChart::class)->install(); // মাস বন্ধে ফ্রিল্যান্সের দাখিলা ২১৫৯/৫২২৯
    }

    private function pro(string $model, array $rules = [], array $terms = []): Professional
    {
        // ⓘ ধরন কর্মীর সারিতে (engagement), হার/ভাড়া bw_pay_terms-এ
        $p = Professional::query()->create(['display_name' => 'Pro '.uniqid(), 'engagement' => $model]);
        $plan = $rules === [] ? null : CommissionPlan::query()->create(['name' => 'Plan', 'rules' => $rules, 'active' => true]);
        PayTerm::query()->create($terms + ['professional_id' => $p->id, 'plan_id' => $plan?->id]);

        return $p;
    }

    private function sale(string $ref, array $shares, string $gross = '1150', string $discount = '0', string $vat = '150', string $kind = 'service', ?int $item = null): SaleFacts
    {
        return new SaleFacts($ref, CompanyContext::branchId(), '2026-07', $kind, $item, $gross, $discount, $vat, $shares);
    }

    private function amount(Professional $p, ?string $source = null): string
    {
        return bcadd((string) CommissionLine::query()->where('professional_id', $p->id)->when($source, fn ($q) => $q->where('source', $source))->sum('amount'), '0', 4);
    }

    public function test_percent_fixed_split_net_base_and_refund(): void
    {
        $engine = app(CommissionEngine::class);
        $a = $this->pro('staff', ['service' => ['type' => 'percent', 'value' => '10'], 'product' => ['type' => 'percent', 'value' => '5'], 'per_service' => [7 => ['type' => 'fixed', 'value' => '300']]]);
        $b = $this->pro('staff', ['service' => ['type' => 'percent', 'value' => '20']]);

        // ভিত্তি = ১১৫০ − ১০০ ছাড় − ১৫০ ভ্যাট = ৯০০; a আর b অর্ধেক-অর্ধেক
        $this->assertSame(2, $engine->accrueSale($this->sale('sale:1', [$a->id => '50', $b->id => '50'], '1150', '100')));
        $this->assertSame('45.0000', $this->amount($a));
        $this->assertSame('90.0000', $this->amount($b));
        $this->assertSame(0, $engine->accrueSale($this->sale('sale:1', [$a->id => '50', $b->id => '50'], '1150', '100')), '⛔ একই বিল দুবার কমিশন দিল।');

        $engine->accrueSale($this->sale('sale:2', [$a->id => '100'], '1000', '0', '0', 'service', 7));
        $this->assertSame('345.0000', $this->amount($a), '⛔ সেবা ধরে নির্দিষ্ট ৩০০ বসেনি।');

        $engine->reverseSale('sale:1', 'ret:9', '1', '2026-08');
        $this->assertSame('300.0000', $this->amount($a));
        $this->assertSame('0.0000', $this->amount($b));

        $this->expectException(CommissionRefused::class);
        $engine->accrueSale($this->sale('sale:3', [$a->id => '60', $b->id => '30']));
    }

    public function test_month_close_tiers_target_rent_and_freelance(): void
    {
        $engine = app(CommissionEngine::class);
        $emp = $this->pro('staff', ['service' => ['type' => 'percent', 'value' => '10'],
            'tiers' => [['from' => '0', 'percent' => '10'], ['from' => '10000', 'percent' => '15']], 'target' => ['amount' => '15000', 'bonus' => '1000']]);
        $renter = $this->pro('chair_rental', [], ['rent_amount' => '8000']);
        $free = $this->pro('freelance', [], ['freelance_percent' => '40']);

        $engine->accrueSale($this->sale('s:1', [$emp->id => '100'], '20000', '0', '0'));
        $engine->accrueSale($this->sale('s:2', [$renter->id => '100'], '5000', '0', '0'));
        $engine->accrueSale($this->sale('s:3', [$free->id => '100'], '5000', '0', '0'));
        $this->assertSame('2000.0000', $this->amount($emp));
        $this->assertSame('0.0000', $this->amount($renter), '⛔ চেয়ার-ভাড়ার কর্মী কমিশন পেলেন।');
        $this->assertSame('2000.0000', $this->amount($free, 'freelance'));

        $engine->closePeriod('2026-07');
        // ধাপ: ১০০০০ × ১০% + ১০০০০ × ১৫% = ২৫০০ → বাড়তি ৫০০; লক্ষ্য ১৫০০০ ছুঁয়েছে → ১০০০
        $this->assertSame('500.0000', $this->amount($emp, 'tier'));
        $this->assertSame('1000.0000', $this->amount($emp, 'target'));
        $this->assertSame('-8000.0000', $this->amount($renter, 'rent'));
        $before = CommissionLine::query()->count();
        $engine->closePeriod('2026-07');
        $this->assertSame($before, CommissionLine::query()->count(), '⛔ মাস বন্ধ দুবার ডাকায় সারি বাড়ল।');

        $this->assertGreaterThan(0, $engine->approve('2026-07', $emp->id, null));
        $this->assertSame(0, CommissionLine::query()->where('professional_id', $emp->id)->where('state', 'open')->count());
    }

    public function test_a_tip_with_a_name_goes_to_that_person_once(): void
    {
        $engine = app(CommissionEngine::class);
        $a = $this->pro('staff');
        // ⓘ টিপ গোনা হয় খাতায় বসলে (voucher_id) — ধরে রাখা বিলের না-বসা টিপ নয় (Tab3-এর review, ১৯ ডিসেম্বর)
        $vouchers = app(\App\Modules\Accounts\Services\VoucherService::class);
        $voucher = $vouchers->post($vouchers->create(['type' => \App\Modules\Accounts\Models\Voucher::RECEIPT, 'trx_date' => '2026-07-14', 'branch_id' => CompanyContext::branchId(), 'narration' => 'Tip'],
            $vouchers->twoLineEntry(type: \App\Modules\Accounts\Models\Voucher::RECEIPT, fromAccountId: (int) \App\Modules\Accounts\Services\StandardChart::accountFor(\App\Modules\Accounts\Services\StandardChart::TIPS_PAYABLE)->id,
                toAccountId: (int) $vouchers->moneyAccounts()->first()->id, amount: '250')));
        $tip = Tip::query()->create(['branch_id' => CompanyContext::branchId(), 'professional_id' => $a->id, 'professional_name' => $a->display_name, 'amount' => '250', 'voucher_id' => $voucher->id, 'posted_on' => '2026-07-14']); // ⓘ টিপের দিন = ভাউচারের দিন (posted_on)
        $held = Tip::query()->create(['branch_id' => CompanyContext::branchId(), 'professional_id' => $a->id, 'professional_name' => $a->display_name, 'amount' => '999']);
        Tip::unposted()->whereKey([$tip->id, $held->id])->update(['created_at' => '2026-07-14 12:00:00']);

        $this->assertSame(1, $engine->takeTips('2026-07'));
        $this->assertSame('250.0000', $this->amount($a, 'tip'));
        $this->assertSame(0, $engine->takeTips('2026-07'), '⛔ একই টিপ দুবার সারিতে।');
        $this->assertSame(0, $engine->takeTips('2026-08'), '⛔ জুলাইয়ের টিপ আগস্টে এল।');
    }
}
