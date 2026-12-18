<?php

declare(strict_types=1);

namespace App\Core\Engines\Commission;

use App\Core\Engines\Commission\Contracts\CommissionStore;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ কমিশন ইঞ্জিন — কর্মীর পাওনা, এক জায়গায় (মালিক, ১৯ ডিসেম্বর ২০২৬: "ইঞ্জিন দিয়ে চালাও সব কিছু, সেন্ট্রালি"; পরিকল্পনা ৭/১২ আর ৭ক):
 *   · বিক্রির সারিতে: নির্দিষ্ট টাকা বা শতাংশ, সেবা ধরে আলাদা নিয়ম, ভাগাভাগি (দুই কর্মী এক সেবায়); ভিত্তি = মোট − ছাড় − ভ্যাট;
 *   · ফেরত: আগের সারির উল্টো সারি (মোছা নয়);
 *   · টিপ পুল: শাখার দিনের পুলের টিপ কাজের মিনিট ধরে ভাগ;
 *   · মাস বন্ধে: ধাপের হারের বাড়তি (প্রান্তিক), লক্ষ্য ছুঁলে বোনাস, আবার-বুকিং বোনাস, চেয়ার-ভাড়া (ঋণাত্মক সারি);
 *   · অনুমোদন, তারপর বেতনে ([[payrollExtras()]] — HR নিজের পোস্টিং দিয়ে খাতায় তোলে; টিপ ২১৫৮-এর বিপরীতে, খরচে নয়)।
 *   চেয়ার-ভাড়ার কর্মী কমিশন পান না (নিজের আয় নিজের); ফ্রিল্যান্সার পান নিজের শতাংশ, বেতনে নয় (বিবরণী ধরে পাওনা)।
 * ⓘ ইঞ্জিন কোনো মডিউলের নাম জানে না; ডাটা [[Contracts\CommissionStore]] দিয়ে। একই সূত্র দুবার নয় — আবার ডাকলে কিছু বাড়ে না।
 */
final class CommissionEngine
{
    private const SCALE = 4;

    public function __construct(private readonly CommissionStore $store) {}

    /** বিক্রির এক সারির কমিশন। @return int কয়টা সারি বসল */
    public function accrueSale(SaleFacts $sale): int
    {
        self::month($sale->period);
        if (! in_array($sale->kind, ['service', 'product'], true)) {
            throw new CommissionRefused('bad_kind');
        }
        $total = array_reduce($sale->shares, fn (string $s, $p): string => bcadd($s, (string) $p, self::SCALE), '0');
        if ($sale->shares === [] || bccomp($total, '100', self::SCALE) !== 0) {
            throw new CommissionRefused('bad_shares');
        }
        $made = 0;
        foreach ($sale->shares as $professionalId => $share) {
            $terms = $this->store->terms((int) $professionalId);
            if ($terms === null || $terms['model'] === 'chair_rental') {
                continue;
            }
            $base = $this->pct($sale->base(), (string) $share);
            if ($terms['model'] === 'freelance') {
                $amount = $this->pct($base, (string) ($terms['freelance_percent'] ?? '0'));
                $source = 'freelance';
            } else {
                $amount = $this->ruleAmount($terms['rules'], $sale, $base, (string) $share);
                $source = $sale->kind;
            }
            if ($this->store->addLine(['branch_id' => $sale->branchId, 'professional_id' => (int) $professionalId, 'source' => $source,
                'source_ref' => $sale->ref, 'base' => $base, 'amount' => $amount, 'period' => $sale->period])) {
                $made++;
            }
        }

        return $made;
    }

    /** ফেরত: সেই সূত্রের প্রতিটা সারির উল্টো (ratio = ফেরতের অংশ, ১ = পুরো)। @return int */
    public function reverseSale(string $ref, string $returnRef, string $ratio, string $period): int
    {
        self::month($period);
        $made = 0;
        foreach ($this->store->linesByRef($ref) as $l) {
            if (in_array($l['source'], ['service', 'product', 'freelance'], true) && $this->store->addLine(['branch_id' => $l['branch_id'],
                'professional_id' => $l['professional_id'], 'source' => $l['source'], 'source_ref' => $returnRef.'@'.$ref,
                'base' => bcmul('-1', $this->mul($l['base'], $ratio), self::SCALE), 'amount' => bcmul('-1', $this->mul($l['amount'], $ratio), self::SCALE),
                'period' => $period, 'note' => $ref])) {
                $made++;
            }
        }

        return $made;
    }

    /** শাখার এক দিনের পুলের টিপ কাজের মিনিট ধরে ভাগ (শেষ জনের ভাগে পয়সার বাকি, যাতে যোগ মেলে)। @return array<int, string> */
    public function tipPool(int $branchId, CarbonImmutable $day): array
    {
        $tips = $this->store->pooledTips($branchId, $day);
        $minutes = array_filter($this->store->minutesWorked($branchId, $day), fn (int $m): bool => $m > 0);
        if (bccomp($tips, '0', self::SCALE) <= 0 || $minutes === []) {
            return [];
        }
        $all = (string) array_sum($minutes);
        $left = $tips;
        $out = [];
        $ids = array_keys($minutes);
        foreach ($ids as $i => $pro) {
            $share = $i === count($ids) - 1 ? $left : bcadd(bcdiv(bcmul($tips, (string) $minutes[$pro], 8), $all, 8), '0', 2);
            $left = bcsub($left, $share, self::SCALE);
            $out[$pro] = $share;
            $this->store->addLine(['branch_id' => $branchId, 'professional_id' => $pro, 'source' => 'tip', 'source_ref' => 'pool:'.$branchId.':'.$day->toDateString(),
                'base' => $tips, 'amount' => $share, 'period' => $day->format('Y-m')]);
        }

        return $out;
    }

    /** মাসের টিপ সারিতে: নাম-ধরা টিপ যার যার, পুলের টিপ দিন ধরে মিনিটে ভাগ। আবার ডাকলে কিছু বাড়ে না। @return int */
    public function takeTips(string $period): int
    {
        self::month($period);
        $made = 0;
        foreach ($this->store->directTips($period) as $t) {
            $made += (int) $this->store->addLine(['branch_id' => $t['branch_id'], 'professional_id' => $t['professional_id'], 'source' => 'tip',
                'source_ref' => $t['ref'], 'base' => $t['amount'], 'amount' => $t['amount'], 'period' => $period]);
        }
        foreach ($this->store->poolDays($period) as $d) {
            $made += count($this->tipPool($d['branch_id'], CarbonImmutable::parse($d['day'])));
        }

        return $made;
    }

    /** মাস বন্ধের হিসাব: টিপ, ধাপের বাড়তি, লক্ষ্যের বোনাস, আবার-বুকিং, চেয়ার-ভাড়া। আবার ডাকলে আগেরগুলো থাকে, নতুন কিছু বাড়ে না। @return int */
    public function closePeriod(string $period): int
    {
        [$from, $to] = self::month($period);
        $made = $this->takeTips($period);
        foreach ($this->store->professionals($period) as $pro) {
            $terms = $this->store->terms($pro);
            if ($terms === null) {
                continue;
            }
            $add = fn (string $source, string $base, string $amount, ?string $note = null): bool => bccomp($amount, '0', self::SCALE) !== 0
                && $this->store->addLine(['branch_id' => null, 'professional_id' => $pro, 'source' => $source, 'source_ref' => $source.':'.$period,
                    'base' => $base, 'amount' => $amount, 'period' => $period, 'note' => $note]);
            if ($terms['model'] === 'chair_rental') {
                $made += (int) $add('rent', '0', bcmul('-1', (string) ($terms['rent_amount'] ?? '0'), self::SCALE));

                continue;
            }
            if ($terms['model'] !== 'staff') {
                continue;
            }
            $rules = $terms['rules'];
            $service = $this->store->sums($pro, $period, 'service');
            // ধাপের হার: মাসের সেবার ভিত্তিতে প্রান্তিক হিসাব − যা আগেই সারিতে বসেছে
            if (is_array($rules['tiers'] ?? null) && $rules['tiers'] !== []) {
                $made += (int) $add('tier', $service['base'], bcsub($this->tiered($service['base'], $rules['tiers']), $service['amount'], self::SCALE));
            }
            $target = (array) ($rules['target'] ?? []);
            if (is_numeric($target['amount'] ?? null) && is_numeric($target['bonus'] ?? null) && bccomp($service['base'], (string) $target['amount'], self::SCALE) >= 0) {
                $made += (int) $add('target', $service['base'], (string) $target['bonus']);
            }
            if (is_numeric($rules['rebook_bonus'] ?? null)) {
                $n = $this->store->rebookings($pro, $from, $to);
                $made += (int) $add('rebook', (string) $n, bcmul((string) $n, (string) $rules['rebook_bonus'], self::SCALE), (string) $n);
            }
        }

        return $made;
    }

    /** মাসের খোলা সারি অনুমোদন (একজনের বা সবার)। @return int কয়টা */
    public function approve(string $period, ?int $professionalId, ?int $by): int
    {
        self::month($period);

        return DB::transaction(function () use ($period, $professionalId, $by): int {
            $ids = $this->store->lockOpen($period, $professionalId);
            if ($ids === []) {
                throw new CommissionRefused('nothing_open');
            }
            $this->store->markApproved($ids, $by);

            return count($ids);
        });
    }

    /** কমিশনের সব উৎস (টিপ আলাদা) — কর্মীর নিজের হিসাব দেখাতে */
    public const EARNING_SOURCES = ['service', 'product', 'freelance', 'tier', 'target', 'rebook', 'rent'];

    /**
     * একজন কর্মীর মাসের এ পর্যন্ত কমিশন আর পুলের টিপ — কেবল তাঁর নিজের সারি (কর্মীর ফোনের "আমার দিন")। দোকানের আয় এখানে নেই।
     *
     * @return array{commission: string, tips: string}
     */
    public function own(int $professionalId, string $period): array
    {
        self::month($period);
        $commission = '0';
        foreach (self::EARNING_SOURCES as $source) {
            $commission = bcadd($commission, $this->store->sums($professionalId, $period, $source)['amount'], self::SCALE);
        }

        return ['commission' => $commission, 'tips' => $this->store->sums($professionalId, $period, 'tip')['amount']];
    }

    /**
     * বেতনের বাড়তি সারি (HR-এর [[\App\Core\Contracts\PayrollExtras]] এটা ডাকে) — অনুমোদিত কমিশন আর টিপ, আলাদা সারিতে।
     *
     * @return array{commission: string, tips: string, ids: list<int>}
     */
    public function payrollExtras(int $employeeId, string $month): array
    {
        self::month($month);

        return $this->store->payable($employeeId, $month);
    }

    /** @param list<int> $ids */
    public function markPaid(array $ids, string $payrollRef): void
    {
        if ($ids !== []) {
            $this->store->markPaid($ids, $payrollRef);
        }
    }

    /** নিয়মের টাকা: সেবা ধরে আলাদা নিয়ম আগে, নইলে সেবা/পণ্যের সাধারণ নিয়ম; fixed হলে ভাগ ধরে। */
    private function ruleAmount(array $rules, SaleFacts $sale, string $base, string $share): string
    {
        $rule = $sale->kind === 'service' && $sale->itemId !== null && is_array($rules['per_service'][$sale->itemId] ?? null)
            ? $rules['per_service'][$sale->itemId] : (array) ($rules[$sale->kind] ?? []);
        $value = is_numeric($rule['value'] ?? null) ? (string) $rule['value'] : '0';

        return ($rule['type'] ?? 'percent') === 'fixed' ? $this->pct($value, $share) : $this->pct($base, $value);
    }

    /** @param list<array{from?: mixed, percent?: mixed}> $tiers */
    private function tiered(string $base, array $tiers): string
    {
        $tiers = array_values(array_filter($tiers, fn ($t): bool => is_array($t) && is_numeric($t['from'] ?? null) && is_numeric($t['percent'] ?? null)));
        usort($tiers, fn (array $a, array $b): int => bccomp((string) $a['from'], (string) $b['from'], self::SCALE));
        $total = '0';
        foreach ($tiers as $i => $t) {
            if (bccomp($base, (string) $t['from'], self::SCALE) <= 0) {
                break;
            }
            $next = isset($tiers[$i + 1]) ? (string) $tiers[$i + 1]['from'] : null;
            $top = $next !== null && bccomp($base, $next, self::SCALE) > 0 ? $next : $base;
            $total = bcadd($total, $this->pct(bcsub($top, (string) $t['from'], self::SCALE), (string) $t['percent']), self::SCALE);
        }

        return $total;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function month(string $period): array
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) !== 1) {
            throw new CommissionRefused('bad_period');
        }
        $from = CarbonImmutable::createFromFormat('Y-m-d', $period.'-01')->startOfDay();

        return [$from, $from->endOfMonth()];
    }

    private function pct(string $amount, string $percent): string
    {
        return $this->round(bcdiv(bcmul($amount, $percent, 8), '100', 8));
    }

    private function mul(string $a, string $b): string
    {
        return $this->round(bcmul($a, is_numeric($b) ? $b : '1', 8));
    }

    private function round(string $v): string
    {
        $half = bccomp($v, '0', 8) < 0 ? '-0.00005' : '0.00005';

        return bcadd(bcadd($v, $half, 8), '0', self::SCALE);
    }
}
