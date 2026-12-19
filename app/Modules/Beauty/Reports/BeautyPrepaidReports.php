<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Reports;

use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\UseLine;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Beauty\Support\OtherModules;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ আগাম বিক্রির দুই রিপোর্ট (CO, ১৯ ডিসেম্বর ২০২৬) — দায় (খাতার সাথে মেলে) আর মেয়াদ।
 *
 * ⓘ দায়ের হিসাব জিনিসের আজকের জের থেকে নয়, খাতায় যা গেছে সেই দুই সারি থেকে: বিক্রি (`bw_prepaid_sales.net`, বেচা শাখায়)
 *   বিয়োগ খরচ (`bw_prepaid_uses.value` — সেবা, উল্টানো, সময়ের আয়, মেয়াদের আয়; আয়ের শাখায়)। ভাউচারও ঠিক এই দুই শাখায় বসে
 *   ([[\App\Modules\Beauty\Prepaid\BeautyPrepaidBooks]]), তাই যেকোনো দিনের আর যেকোনো শাখার জের খাতার সাথে মেলে।
 * ⓘ খাত: প্যাকেজ আর সদস্যপদ → ২১৫৭ (Service Packages), ওয়ালেট আর গিফট কার্ড/স্টোর ক্রেডিট → ২১৫১।
 *   ⚠️ ২১৬১ আগাম কোর্স ফি — এই দায়ের খাত নয়।
 * ⓘ গিফট কার্ড POS-এর; POS বন্ধ থাকলে ঘরটা শূন্য, আর ২১৫১ কেবল ওয়ালেটের সাথে মেলানো হয়।
 */
final class BeautyPrepaidReports
{
    public const PACKAGES_ACCOUNT = StandardChart::SERVICE_PACKAGES;

    public const WALLETS_ACCOUNT = StandardChart::GIFT_CARD_LIABILITY;

    /** মেয়াদের রিপোর্ট কত দিন সামনে দেখে */
    public const AHEAD_DAYS = 30;

    /**
     * শাখা ধরে খোলা দায়, দেওয়া দিনের শেষে — আর খাতার জের ও ফারাক।
     *
     * @param  list<int>|null  $branches  null = সব
     * @return list<array<string, mixed>>
     */
    public function liability(CarbonInterface $asOf, ?array $branches): array
    {
        $company = $this->company();
        $day = $asOf->toDateString();
        $by = [];
        $cell = function (int $branch, string $key, string $amount) use (&$by): void {
            $by[$branch] ??= ['package' => '0.0000', 'membership' => '0.0000', 'wallet' => '0.0000', 'gift' => '0.0000',
                'ledger_packages' => '0.0000', 'ledger_wallets' => '0.0000'];
            $by[$branch][$key] = bcadd($by[$branch][$key], bcadd($amount, '0', 4), 4);
        };

        $sold = DB::table('bw_prepaid_sales')->where('company_id', $company)->whereDate('created_at', '<=', $day)
            ->when($branches !== null, fn ($q) => $q->whereIn('branch_id', $branches))
            ->groupBy('branch_id', 'kind')->selectRaw('branch_id, kind, COALESCE(SUM(net), 0) AS amount')->get();
        foreach ($sold as $r) {
            if (in_array((string) $r->kind, Holding::KINDS, true)) {
                $cell((int) $r->branch_id, (string) $r->kind, (string) $r->amount);
            }
        }

        $released = DB::table('bw_prepaid_uses')->where('company_id', $company)->whereDate('created_at', '<=', $day)
            ->when($branches !== null, fn ($q) => $q->whereIn('revenue_branch_id', $branches))
            ->groupBy('revenue_branch_id', 'holding_kind')->selectRaw('revenue_branch_id AS branch_id, holding_kind AS kind, COALESCE(SUM(value), 0) AS amount')->get();
        foreach ($released as $r) {
            if (in_array((string) $r->kind, Holding::KINDS, true)) {
                $cell((int) $r->branch_id, (string) $r->kind, bcmul((string) $r->amount, '-1', 4));
            }
        }

        if ($this->giftCardsOn()) {
            // ⓘ প্রতিটা কার্ডের দিনের শেষের জের = সেই দিন পর্যন্ত শেষ নড়াচড়ার `balance_after`
            $gift = DB::table('pos_gift_card_moves as m')->join('pos_gift_cards as c', 'c.id', '=', 'm.gift_card_id')
                ->where('m.company_id', $company)->where('c.company_id', $company)
                ->whereRaw('m.id = (SELECT MAX(m2.id) FROM pos_gift_card_moves m2 WHERE m2.company_id = ? AND m2.gift_card_id = m.gift_card_id AND DATE(m2.created_at) <= ?)', [$company, $day])
                ->when($branches !== null, fn ($q) => $q->whereIn('c.branch_id', $branches))
                ->groupBy('c.branch_id')->selectRaw('c.branch_id AS branch_id, COALESCE(SUM(m.balance_after), 0) AS amount')->get();
            foreach ($gift as $r) {
                $cell((int) ($r->branch_id ?? 0), 'gift', (string) $r->amount);
            }
        }

        $accounts = array_filter([
            'ledger_packages' => StandardChart::find(self::PACKAGES_ACCOUNT)?->id,
            'ledger_wallets' => StandardChart::find(self::WALLETS_ACCOUNT)?->id,
        ]);
        if ($accounts !== []) {
            $ledger = DB::table('ledger_entries')->where('company_id', $company)->whereIn('account_id', array_values($accounts))
                ->where('trx_date', '<=', $day)
                ->when($branches !== null, fn ($q) => $q->whereIn('branch_id', $branches))
                ->groupBy('branch_id', 'account_id')
                ->selectRaw('branch_id, account_id, COALESCE(SUM(credit), 0) - COALESCE(SUM(debit), 0) AS amount')->get();
            $keyOf = array_flip(array_map('intval', $accounts));
            foreach ($ledger as $r) {
                $cell((int) ($r->branch_id ?? 0), (string) $keyOf[(int) $r->account_id], (string) $r->amount);
            }
        }

        $names = $this->branchNames(array_keys($by));
        ksort($by);
        $rows = [];
        foreach ($by as $branch => $v) {
            $books = bcadd($v['package'], $v['membership'], 4);
            $wallets = bcadd($v['wallet'], $v['gift'], 4);
            $rows[] = [
                'branch_id' => $branch,
                'branch' => $branch === 0 ? (string) __('beauty::report.no_branch') : (string) ($names[$branch] ?? '#'.$branch),
                ...$v,
                'open' => bcadd($books, $wallets, 4),
                'books_packages' => $books,
                'books_wallets' => $wallets,
                'diff_packages' => bcsub($v['ledger_packages'], $books, 4),
                'diff_wallets' => bcsub($v['ledger_wallets'], $wallets, 4),
            ];
        }

        return $rows;
    }

    /**
     * মেয়াদ — দেওয়া দিনের পরের ৩০ দিনে যা শেষ হবে (বাকি মূল্যসহ), আর সেই মাসে এ পর্যন্ত মেয়াদ পেরিয়ে আয়ে যাওয়া।
     * ⓘ ওয়ালেটের মেয়াদ নেই (বহু-কাজের স্টোর-ক্রেডিট), তাই আসছে-তালিকায় প্যাকেজ, সদস্যপদ আর গিফট কার্ড।
     *
     * @param  list<int>|null  $branches
     * @return array{soon: list<array<string, mixed>>, gone: list<array<string, mixed>>}
     */
    public function expiry(CarbonInterface $asOf, ?array $branches): array
    {
        $company = $this->company();
        $from = $asOf->copy()->addDay()->toDateString();
        $until = $asOf->copy()->addDays(self::AHEAD_DAYS)->toDateString();
        $soon = [];

        $packages = DB::table('bw_packages as p')->leftJoin('bw_package_plans as pl', function ($j) use ($company): void {
            $j->on('pl.id', '=', 'p.plan_id')->where('pl.company_id', $company);
        })
            ->where('p.company_id', $company)->where('p.state', Holding::ACTIVE)->whereBetween('p.expires_on', [$from, $until])
            ->when($branches !== null, fn ($q) => $q->whereIn('p.sold_branch_id', $branches))
            ->orderBy('p.expires_on')->orderBy('p.id')
            ->get(['p.public_id', 'p.customer_id', 'p.sold_branch_id AS branch_id', 'p.expires_on AS day', 'p.units_left', 'p.price', 'p.released', 'pl.name_en', 'pl.name_bn']);
        foreach ($packages as $r) {
            $soon[] = $this->row(Holding::PACKAGE, $r, bcsub((string) $r->price, (string) $r->released, 4), (int) $r->units_left);
        }

        $memberships = DB::table('bw_memberships as m')->leftJoin('bw_membership_plans as pl', function ($j) use ($company): void {
            $j->on('pl.id', '=', 'm.plan_id')->where('pl.company_id', $company);
        })
            ->where('m.company_id', $company)->where('m.state', Holding::ACTIVE)->whereBetween('m.ends_on', [$from, $until])
            ->when($branches !== null, fn ($q) => $q->whereIn('m.sold_branch_id', $branches))
            ->orderBy('m.ends_on')->orderBy('m.id')
            ->get(['m.public_id', 'm.customer_id', 'm.sold_branch_id AS branch_id', 'm.ends_on AS day', 'm.price', 'm.released', 'pl.name_en', 'pl.name_bn']);
        foreach ($memberships as $r) {
            $soon[] = $this->row(Holding::MEMBERSHIP, $r, bcsub((string) $r->price, (string) $r->released, 4), null);
        }

        if ($this->giftCardsOn()) {
            $cards = DB::table('pos_gift_cards')->where('company_id', $company)->where('status', 'active')->where('balance', '>', 0)
                ->whereBetween('expires_on', [$from, $until])
                ->when($branches !== null, fn ($q) => $q->whereIn('branch_id', $branches))
                ->orderBy('expires_on')->orderBy('id')
                ->get(['public_id', 'customer_id', 'branch_id', 'expires_on AS day', 'balance', 'code']);
            foreach ($cards as $r) {
                $r->name_en = '••••'.substr((string) $r->code, -4);
                $r->name_bn = null;
                $soon[] = $this->row('gift', $r, (string) $r->balance, null);
            }
        }

        usort($soon, fn (array $a, array $b): int => [$a['day'], $a['kind']] <=> [$b['day'], $b['kind']]);

        $gone = [];
        $breakage = DB::table('bw_prepaid_uses')->where('company_id', $company)->where('reason', UseLine::BREAKAGE)
            ->whereBetween('created_at', [$asOf->copy()->startOfMonth()->startOfDay(), $asOf->copy()->endOfDay()])
            ->when($branches !== null, fn ($q) => $q->whereIn('revenue_branch_id', $branches))
            ->orderBy('created_at')->orderBy('id')
            ->get(['public_id', 'holding_kind', 'holding_id', 'customer_id', 'revenue_branch_id AS branch_id', 'created_at', 'value']);
        foreach ($breakage as $r) {
            $r->day = substr((string) $r->created_at, 0, 10);
            $r->name_en = __('beauty::report.kinds.'.$r->holding_kind).' #'.$r->holding_id;
            $r->name_bn = null;
            $gone[] = $this->row((string) $r->holding_kind, $r, (string) $r->value, null);
        }

        $this->name([...$soon, ...$gone], $soon, $gone);

        return ['soon' => $soon, 'gone' => $gone];
    }

    /** @return array<string, mixed> */
    private function row(string $kind, object $r, string $left, ?int $units): array
    {
        return [
            'kind' => $kind,
            'public_id' => (string) $r->public_id,
            'what' => (string) (($r->name_bn ?? null) ?: ($r->name_en ?? '')),
            'customer_id' => $r->customer_id !== null ? (int) $r->customer_id : null,
            'customer' => '—',
            'customer_key' => null,
            'branch_id' => (int) ($r->branch_id ?? 0),
            'branch' => '',
            'day' => substr((string) $r->day, 0, 10),
            'units' => $units,
            'left' => bcadd($left, '0', 4),
        ];
    }

    /**
     * গ্রাহক আর শাখার নাম এক প্রশ্নে।
     *
     * @param  list<array<string, mixed>>  $all
     * @param  list<array<string, mixed>>  $soon
     * @param  list<array<string, mixed>>  $gone
     */
    private function name(array $all, array &$soon, array &$gone): void
    {
        $customers = Customer::query()->whereIn('id', array_values(array_unique(array_filter(array_column($all, 'customer_id')))))->get()->keyBy('id');
        $branches = $this->branchNames(array_unique(array_column($all, 'branch_id')));
        $fill = function (array &$rows) use ($customers, $branches): void {
            foreach ($rows as &$row) {
                $c = $row['customer_id'] !== null ? $customers->get($row['customer_id']) : null;
                $row['customer'] = $c?->nameWithPoint() ?? '—';
                $row['customer_key'] = $c?->public_id;
                $row['branch'] = $row['branch_id'] === 0 ? (string) __('beauty::report.no_branch') : (string) ($branches[$row['branch_id']] ?? '#'.$row['branch_id']);
            }
        };
        $fill($soon);
        $fill($gone);
    }

    /**
     * @param  array<int|string, int>  $ids
     * @return array<int, string>
     */
    private function branchNames(array $ids): array
    {
        return Branch::query()->where('company_id', $this->company())->whereIn('id', array_values($ids))->get()
            ->mapWithKeys(fn (Branch $b): array => [(int) $b->id => $b->name()])->all();
    }

    private function giftCardsOn(): bool
    {
        return OtherModules::on('pos') && Schema::hasTable('pos_gift_cards') && Schema::hasTable('pos_gift_card_moves');
    }

    private function company(): int
    {
        return (int) CompanyContext::id();
    }
}
