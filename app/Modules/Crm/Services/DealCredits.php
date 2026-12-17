<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\DealCredit;
use App\Modules\Crm\Models\OpportunitySplit;
use App\Modules\Crm\Models\WonDeal;
use App\Modules\Crm\Support\PaisaSplit;
use App\Modules\Sales\Models\Opportunity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * CRM C7 — জেতা চুক্তির কৃতিত্বের ভাগ (commission split; ১৮ ডিসেম্বর ২০২৬)।
 *
 * ⭐ কার কত: সুযোগের দলের ভাগ ([[OpportunitySplits]]); ভাগ না থাকলে সুযোগের বিক্রয়কর্মী একাই; সুযোগ না থাকলে যিনি চুক্তি
 *    জিতিয়েছেন (won_by)। কেউ না থাকলে কারো নয় — মাসের পাতায় "কারো নামে নয়" সারিতে।
 * ⭐ জেতার দিনে একবারই জমে ([[freeze()]]) — পরে ভাগ বদলালে পুরনো চুক্তি বদলায় না। দুইবার ডাকলেও একবার (ইউনিক + আগে দেখা)।
 * ⛔ কমিশনের টাকা এখানে নয় — সেটা বিক্রির এক [[CommissionEngine]]-এ। এখানে কেবল কৃতিত্ব: কোন চুক্তির কত টাকা কার নামে।
 */
final class DealCredits
{
    /** @return int কয়টা সারি লেখা হল (আগেই জমা থাকলে ০) */
    public function freeze(WonDeal $deal): int
    {
        return DB::transaction(function () use ($deal) {
            $locked = WonDeal::acrossDealers()->withoutGlobalScopes()->whereKey($deal->id)->lockForUpdate()->firstOrFail();
            if (DealCredit::query()->withoutGlobalScopes()->where('won_deal_id', $locked->id)->exists()) {
                return 0;
            }
            $shares = $this->shares($locked);
            if ($shares === []) {
                return 0;
            }
            $parts = PaisaSplit::of(PaisaSplit::paisa((string) $locked->total), $shares);
            foreach ($parts as $userId => $paisa) {
                DealCredit::query()->create([
                    'company_id' => $locked->company_id, 'branch_id' => $locked->branch_id, 'won_deal_id' => $locked->id,
                    'user_id' => $userId, 'share_bp' => $shares[$userId], 'credit_paisa' => $paisa,
                    'won_on' => $locked->won_on,
                ]);
            }

            return count($parts);
        });
    }

    /**
     * মাসের কৃতিত্ব — জমা না থাকা চুক্তি আগে জমে (পুরনো চুক্তির জন্য একবারই)।
     *
     * @return array{rows: list<array{user_id:int, deals:int, credit:float}>, unassigned: float, total: float}
     */
    public function month(int $companyId, CarbonImmutable $month, ?int $onlyUser = null, ?int $branchId = null): array
    {
        $from = $month->startOfMonth()->toDateString();
        $to = $month->endOfMonth()->toDateString();

        $deals = WonDeal::acrossDealers()->where('company_id', $companyId)->whereBetween('won_on', [$from, $to])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->get();
        foreach ($deals as $deal) {
            $this->freeze($deal);
        }

        $rows = DealCredit::query()->where('company_id', $companyId)->whereBetween('won_on', [$from, $to])
            ->whereIn('won_deal_id', $deals->pluck('id'))
            ->when($onlyUser !== null, fn ($q) => $q->where('user_id', $onlyUser))
            ->selectRaw('user_id, count(*) as deals, sum(credit_paisa) as paisa')
            ->groupBy('user_id')->orderByDesc('paisa')->get()
            ->map(fn ($r) => ['user_id' => (int) $r->user_id, 'deals' => (int) $r->deals, 'credit' => ((int) $r->paisa) / 100.0])
            ->values()->all();

        $credited = DealCredit::query()->withoutGlobalScope('user-branch')->whereIn('won_deal_id', $deals->pluck('id'))->pluck('won_deal_id')->unique();
        $total = $deals->sum(fn (WonDeal $d) => PaisaSplit::paisa((string) $d->total));
        $unassigned = $deals->whereNotIn('id', $credited)->sum(fn (WonDeal $d) => PaisaSplit::paisa((string) $d->total));

        return ['rows' => $rows, 'unassigned' => $unassigned / 100.0, 'total' => $total / 100.0];
    }

    /** @return array<int, int> user_id => বেসিস-পয়েন্ট */
    private function shares(WonDeal $deal): array
    {
        if ($deal->opportunity_id !== null) {
            $splits = OpportunitySplit::query()->where('opportunity_id', $deal->opportunity_id)->orderBy('user_id')->get();
            if ($splits->isNotEmpty()) {
                return $splits->mapWithKeys(fn ($s) => [(int) $s->user_id => PaisaSplit::bp((string) $s->share_pct)])->all();
            }
            $seller = Opportunity::query()->withoutGlobalScopes()->whereKey($deal->opportunity_id)->value('salesperson_user_id');
            if ($seller !== null) {
                return [(int) $seller => 10000];
            }
        }

        return $deal->won_by !== null ? [(int) $deal->won_by => 10000] : [];
    }
}
