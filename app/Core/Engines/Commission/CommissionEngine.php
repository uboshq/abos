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
            $line = $this->saleLine($sale, (int) $professionalId, (string) $share);
            if ($line !== null && $this->store->addLine(['branch_id' => $sale->branchId, 'professional_id' => (int) $professionalId, 'source' => $line['source'],
                'source_ref' => $sale->ref, 'base' => $line['base'], 'amount' => $line['amount'], 'period' => $sale->period])) {
                $made++;
            }
        }

        return $made;
    }

    /**
     * Correction: a sale row written at nothing (still open, not accrued, not paid) is counted again from the same facts -
     * e.g. a member's free session from before the session's value reached the commission (Abos CO, 19 Dec 2026). Rows with
     * any value, or already approved, are never touched; nothing new is added. @return int rows corrected
     */
    public function recountSale(SaleFacts $sale): int
    {
        self::month($sale->period);
        $made = 0;
        foreach ($sale->shares as $professionalId => $share) {
            $line = $this->saleLine($sale, (int) $professionalId, (string) $share);
            if ($line !== null && bccomp($line['base'], '0', self::SCALE) !== 0
                && $this->store->fillZeroLine($sale->ref, (int) $professionalId, $line['source'], $line['base'], $line['amount'])) {
                $made++;
            }
        }

        return $made;
    }

    /** @return array{source: string, base: string, amount: string}|null one person's row of a sale; null = no row (chair rental) */
    private function saleLine(SaleFacts $sale, int $professionalId, string $share): ?array
    {
        $terms = $this->store->terms($professionalId);
        if ($terms === null || $terms['model'] === 'chair_rental') {
            return null;
        }
        $source = $terms['model'] === 'freelance' ? 'freelance' : $sale->kind;
        if ($sale->prepaid && ($terms['rules']['prepaid_sessions'] ?? 'price') === 'zero') {
            return ['source' => $source, 'base' => '0.0000', 'amount' => '0.0000'];
        }
        // ⓘ মালের খরচ (চালু থাকলে) ভাগের আগে কাটে, তারপর কর্মীর ভাগ
        $base = $this->pct($this->netOfMaterial($sale, $terms['rules']), $share);
        $rule = $this->rule($terms['rules'], $sale);
        if ($terms['model'] === 'freelance') {
            // ⓘ ফ্রিল্যান্স: পরিকল্পনার/নিজের/সেবার নিয়ম থাকলে সেটা, নইলে নিজের শতাংশ
            $amount = $rule !== null ? $this->ruleAmount($rule, $sale, $base, $share)
                : $this->pct($base, (string) ($terms['freelance_percent'] ?? '0'));
        } else {
            $amount = $rule !== null ? $this->ruleAmount($rule, $sale, $base, $share) : '0.0000';
        }

        return ['source' => $source, 'base' => $base, 'amount' => $amount];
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

    /**
     * শাখার এক দিনের পুলের টিপ কাজের মিনিট ধরে ভাগ (শেষ জনের ভাগে পয়সার বাকি, যাতে যোগ মেলে)।
     * ⓘ আবার ডাকলে (পরে আসা টিপ, পরে বসা শিফট) আগের ভাগ বাদ দিয়ে কেবল তফাতটা নতুন সারি ("pool:…:r<n>") — কর্মী ধরে মোট ভাগ
     *   সবসময় নতুন হিসাবের সমান, দিনের মোট সবসময় পুলের টিপের সমান (Tab2-এর review, CO ১৯ ডিসেম্বর)। তালা দিয়ে, এক লেনদেনে।
     *
     * @return array<int, string> কর্মী ধরে এবার যোগ হওয়া তফাত
     */
    public function tipPool(int $branchId, CarbonImmutable $day): array
    {
        return DB::transaction(function () use ($branchId, $day): array {
            ['shares' => $before, 'rounds' => $rounds] = $this->store->poolShares($branchId, $day);
            $tips = $this->store->pooledTips($branchId, $day);
            $minutes = array_filter($this->store->minutesWorked($branchId, $day), fn (int $m): bool => $m > 0);
            $want = [];
            if (bccomp($tips, '0', self::SCALE) > 0 && $minutes !== []) {
                $all = (string) array_sum($minutes);
                $left = $tips;
                $ids = array_keys($minutes);
                foreach ($ids as $i => $pro) {
                    $share = $i === count($ids) - 1 ? $left : self::round2(bcdiv(bcmul($tips, (string) $minutes[$pro], 8), $all, 8));
                    $left = bcsub($left, $share, self::SCALE);
                    $want[$pro] = $share;
                }
            }
            $ref = 'pool:'.$branchId.':'.$day->toDateString().($rounds > 0 ? ':r'.($rounds + 1) : '');
            $out = [];
            foreach (array_unique([...array_keys($before), ...array_keys($want)]) as $pro) {
                $delta = bcsub($want[$pro] ?? '0', $before[$pro] ?? '0', self::SCALE);
                if (bccomp($delta, '0', self::SCALE) === 0) {
                    continue;
                }
                if ($this->store->addLine(['branch_id' => $branchId, 'professional_id' => (int) $pro, 'source' => 'tip', 'source_ref' => $ref,
                    'base' => $tips, 'amount' => $delta, 'period' => $day->format('Y-m')])) {
                    $out[(int) $pro] = $delta;
                }
            }

            return $out;
        });
    }

    /** দুই ঘরে গোল — অর্ধেক হলে শূন্য থেকে দূরে (bcmath নিজে কাটে, গোল করে না) */
    public static function round2(string $amount): string
    {
        return bcadd($amount, bccomp($amount, '0', 8) < 0 ? '-0.005' : '0.005', 2);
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
            if (! in_array($terms['model'], ['staff', 'freelance'], true)) {
                continue;
            }
            $rules = $terms['rules'];
            // ⓘ ফ্রিল্যান্সারের ধাপ/লক্ষ্য/আবার-বুকিংও তাঁর নিজের উৎসে — বেতনে নয়, নিষ্পত্তিতে যায়
            $freelance = $terms['model'] === 'freelance';
            $service = $this->store->sums($pro, $period, $freelance ? 'freelance' : 'service');
            if ($freelance) {
                $add = fn (string $source, string $base, string $amount, ?string $note = null): bool => bccomp($amount, '0', self::SCALE) !== 0
                    && $this->store->addLine(['branch_id' => null, 'professional_id' => $pro, 'source' => 'freelance', 'source_ref' => $source.':'.$period,
                        'base' => '0', 'amount' => $amount, 'period' => $period, 'note' => $note ?? $source]); // ⓘ ভিত্তি ০ — বিক্রির ভিত্তির যোগে দুবার নয়
            }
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

        // ⓘ ফ্রিল্যান্সের পাওনা খাতায়: ডেবিট ফি / ক্রেডিট প্রাপ্য (আবার ডাকলে কেবল নতুন সারি)
        $this->accrueFreelance($period);
        // ⓘ চেয়ার-ভাড়া খাতায়: ডেবিট ১১২৫ ভাড়া প্রাপ্য / ক্রেডিট ৪৩২০ ভাড়া আয় (আবার ডাকলে কেবল নতুন সারি)
        $this->accrueRent($period);

        return $made;
    }

    /** মাসের ফ্রিল্যান্স সারি খাতায় তোলা (এখনো না তোলা সারির যোগ; ফেরতে ঋণাত্মক হলে উল্টো দাখিলা)। @return string যোগ */
    public function accrueFreelance(string $period): string
    {
        self::month($period);

        return DB::transaction(function () use ($period): string {
            ['ids' => $ids, 'total' => $total] = $this->store->unaccruedFreelance($period);
            if ($ids !== []) {
                $this->store->postAccrual($period, $total, $ids);
            }

            return $total;
        });
    }

    /**
     * ফ্রিল্যান্সারের নিষ্পত্তি — কর্মচারী নন, তাই বেতনে নয়: নিষ্পত্তির পালা (প্রতি কাজে / দিন / সপ্তাহ / মাস) পর্যন্ত জমা পাওনা,
     *   উৎসে কর কেটে টাকা দেওয়ার ভাউচার। ফেরতের ঋণাত্মক সারি পরের নিষ্পত্তিতে কাটে।
     *
     * @return array{gross: string, wht: string, net: string, ref: string, lines: int}
     */
    public function settleFreelance(int $professionalId, CarbonImmutable $asOf, int $moneyAccountId, ?int $by): array
    {
        $terms = $this->store->terms($professionalId);
        if ($terms === null || $terms['model'] !== 'freelance') {
            throw new CommissionRefused('not_freelance');
        }
        $upTo = match ($this->store->freelanceCadence()) {
            'weekly' => $asOf->startOfWeek()->subSecond(),
            'monthly' => $asOf->startOfMonth()->subSecond(),
            default => $asOf->endOfDay(), // per_job, daily — আজ পর্যন্ত সব
        };

        return DB::transaction(function () use ($professionalId, $upTo, $moneyAccountId, $by): array {
            ['ids' => $ids, 'gross' => $gross] = $this->store->lockFreelanceDue($professionalId, $upTo);
            if ($ids === [] || bccomp($gross, '0', self::SCALE) <= 0) {
                throw new CommissionRefused('nothing_due');
            }
            $wht = $this->pct($gross, $this->store->freelanceWhtPercent());
            $net = bcsub($gross, $wht, self::SCALE);
            $ref = $this->store->payout($professionalId, $gross, $wht, $net, $moneyAccountId, $ids, $by);

            return ['gross' => $gross, 'wht' => $wht, 'net' => $net, 'ref' => $ref, 'lines' => count($ids)];
        });
    }

    /** মাসের চেয়ার-ভাড়া খাতায় তোলা (এখনো না তোলা ভাড়ার সারি)। @return string যোগ (ধনাত্মক — পাওনা) */
    public function accrueRent(string $period): string
    {
        self::month($period);

        return DB::transaction(function () use ($period): string {
            ['ids' => $ids, 'total' => $total] = $this->store->unaccruedRent($period);
            $owed = bcmul('-1', $total, self::SCALE);
            if ($ids !== [] && bccomp($owed, '0', self::SCALE) > 0) {
                $this->store->postRentCharge($period, $owed, $ids);
            }

            return $ids === [] ? '0' : $owed;
        });
    }

    /**
     * চেয়ার-ভাড়াটের কাছ থেকে ভাড়া আদায় — খাতায় তোলা বাকির বেশি নয় (ভাগে ভাগেও)।
     *
     * @return array{amount: string, due_after: string, ref: string}
     */
    public function collectRent(int $professionalId, string $amount, int $moneyAccountId, ?int $by): array
    {
        $terms = $this->store->terms($professionalId);
        if ($terms === null || $terms['model'] !== 'chair_rental') {
            throw new CommissionRefused('not_chair_rental');
        }
        if (! is_numeric($amount) || bccomp($amount, '0', self::SCALE) <= 0) {
            throw new CommissionRefused('bad_amount');
        }

        return DB::transaction(function () use ($professionalId, $amount, $moneyAccountId, $by): array {
            $due = $this->store->lockRentDue($professionalId);
            if (bccomp($due, '0', self::SCALE) <= 0) {
                throw new CommissionRefused('nothing_due');
            }
            if (bccomp($amount, $due, self::SCALE) > 0) {
                throw new CommissionRefused('too_much', ['due' => $due]);
            }
            $ref = $this->store->rentReceipt($professionalId, bcadd($amount, '0', self::SCALE), $moneyAccountId, $by);

            return ['amount' => bcadd($amount, '0', self::SCALE), 'due_after' => bcsub($due, $amount, self::SCALE), 'ref' => $ref];
        });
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
     * ⭐ মাসের লক্ষ্য কতটা হলো (পরিকল্পনা §13-64, CO ১৯ ডিসেম্বর ২০২৬) — মাস বন্ধের লক্ষ্য-বোনাসের ঠিক একই মাপ: মাসের সেবার ভিত্তি
     *   (ফ্রিল্যান্সারের নিজের উৎস) বনাম পরিকল্পনার লক্ষ্য। লক্ষ্য না থাকলে, বা ভাড়ার চেয়ার হলে null।
     *
     * @return array{target: string, bonus: string, base: string, left: string, percent: string, met: bool}|null
     */
    public function target(int $professionalId, string $period): ?array
    {
        self::month($period);
        $terms = $this->store->terms($professionalId);
        if ($terms === null || ! in_array($terms['model'], ['staff', 'freelance'], true)) {
            return null;
        }
        $t = (array) ($terms['rules']['target'] ?? []);
        if (! is_numeric($t['amount'] ?? null) || bccomp((string) $t['amount'], '0', self::SCALE) <= 0) {
            return null;
        }
        $target = bcadd((string) $t['amount'], '0', self::SCALE);
        $base = bcadd($this->store->sums($professionalId, $period, $terms['model'] === 'freelance' ? 'freelance' : 'service')['base'], '0', self::SCALE);
        $left = bcsub($target, $base, self::SCALE);

        return ['target' => $target, 'bonus' => bcadd(is_numeric($t['bonus'] ?? null) ? (string) $t['bonus'] : '0', '0', self::SCALE), 'base' => $base,
            'left' => bccomp($left, '0', self::SCALE) > 0 ? $left : '0.0000', 'percent' => bcdiv(bcmul($base, '100', self::SCALE), $target, 1),
            'met' => bccomp($base, $target, self::SCALE) >= 0];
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

    /**
     * কোন নিয়ম — সবচেয়ে নির্দিষ্টটা জেতে: সেবা ধরে (per_service) > সেবা/পণ্যের সাধারণ নিয়ম। কর্মীর নিজের নিয়ম পরিকল্পনার ওপরে
     *   বসানো থাকে আগেই ([[Contracts\CommissionStore::terms()]] মিলিয়ে দেয়)। নিয়ম না থাকলে null।
     */
    private function rule(array $rules, SaleFacts $sale): ?array
    {
        if ($sale->itemId !== null && is_array($rules['per_service'][$sale->itemId] ?? null)) {
            return $rules['per_service'][$sale->itemId];
        }

        return is_array($rules[$sale->kind] ?? null) && is_numeric($rules[$sale->kind]['value'] ?? null) ? $rules[$sale->kind] : null;
    }

    /** নিয়মের টাকা: শতাংশ ভিত্তির ওপর; নির্দিষ্ট হলে প্রতি কাজে × কয়টা কাজ × ভাগ। */
    private function ruleAmount(array $rule, SaleFacts $sale, string $base, string $share): string
    {
        $value = is_numeric($rule['value'] ?? null) ? (string) $rule['value'] : '0';

        return ($rule['type'] ?? 'percent') === 'fixed' ? $this->pct($this->mul($value, $sale->quantity), $share) : $this->pct($base, $value);
    }

    /**
     * ভিত্তি থেকে মালের খরচ (পরিকল্পনায় material.on): recipe = বিলের দেওয়া রেসিপির খরচ, fixed = প্রতি কাজে নির্দিষ্ট × কয়টা কাজ।
     *   সেবা ছাড়া (পণ্য বিক্রি) কাটে না; শূন্যের নিচে নয়।
     */
    private function netOfMaterial(SaleFacts $sale, array $rules): string
    {
        $m = (array) ($rules['material'] ?? []);
        if ($sale->kind !== 'service' || empty($m['on'])) {
            return $sale->base();
        }
        $cost = ($m['mode'] ?? 'recipe') === 'fixed'
            ? $this->mul(is_numeric($m['value'] ?? null) ? (string) $m['value'] : '0', $sale->quantity)
            : (is_numeric($sale->materialCost) ? $sale->materialCost : '0');
        $left = bcsub($sale->base(), $cost, self::SCALE);

        return bccomp($left, '0', self::SCALE) < 0 ? '0.0000' : $left;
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
