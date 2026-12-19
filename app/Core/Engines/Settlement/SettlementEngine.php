<?php

declare(strict_types=1);

namespace App\Core\Engines\Settlement;

use App\Core\Engines\Settlement\Contracts\SettlementStore;
use App\Core\Support\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ নিষ্পত্তি ইঞ্জিন — কোম্পানিতে-কোম্পানিতে টাকার হিসাব, এক জায়গায় (মালিক, ১৯ ডিসেম্বর ২০২৬: "ইঞ্জিন দিয়ে চালাও সব কিছু, সেন্ট্রালি"):
 *   · মাসের রয়্যালটি রান (ফ্র্যাঞ্চাইজ) — মাসে একবার, খসড়া থাকলে আবার হিসাব, অনুমোদনের পরে আর বদলায় না;
 *   · অন্য কোম্পানির দোকানে অগ্রিম (প্যাকেজ/গিফট/সদস্যপদ) ব্যবহার — দায় বিক্রেতার, সেবাদাতা চুক্তির হারে পায়;
 *   · মাসের বিবরণী — প্রতিটা জোড়ার নিষ্পত্তি না হওয়া সারিতে এক নম্বর।
 * ⓘ অন্য কোম্পানির খাতা কেবল পড়া ([[Contracts\SettlementStore::netSales()]])। ইঞ্জিন কোনো মডিউলের নাম জানে না;
 *   "না" বললে [[SettlementRefused]] (কারণের কোড), লেখাটা পর্দার।
 */
final class SettlementEngine
{
    public function __construct(private readonly SettlementStore $store, private readonly RoyaltyCalculator $calculator) {}

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function month(string $period): array
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) !== 1) {
            throw new SettlementRefused('bad_period');
        }
        $from = CarbonImmutable::createFromFormat('Y-m-d', $period.'-01')->startOfDay();

        return [$from, $from->endOfMonth()];
    }

    /** মাসের রয়্যালটি বানানো বা (খসড়া হলে) আবার হিসাব। @return int রানের id */
    public function royaltyRun(int $agreementId, string $period, ?int $by): int
    {
        [$from, $to] = self::month($period);
        $terms = $this->store->royaltyTerms($agreementId);
        if (! $terms->live) {
            throw new SettlementRefused('not_live');
        }
        if (($terms->startsOn !== null && $terms->startsOn->gt($to)) || ($terms->endsOn !== null && $terms->endsOn->lt($from))) {
            throw new SettlementRefused('period_outside');
        }
        if ($to->gte(CarbonImmutable::today())) {
            throw new SettlementRefused('month_not_over');
        }
        $rates = $this->store->rates();
        $net = $this->store->netSales($terms->payerCompanyId, $from, $to);
        $calc = $this->calculator->compute($terms, $net, $rates['vat'], $rates['wht']);
        $workings = $calc['workings'];
        // BIDA: বিদেশে পাঠানো রয়্যালটি আগের ১২ মাসের নিট বিক্রির সীমার মাসিক ভাগ পেরোলে সতর্কবার্তা
        if ($terms->abroad) {
            $year = $this->store->netSales($terms->payerCompanyId, $from->subMonthsNoOverflow(12), $from->subSecond());
            $cap = bcdiv(bcmul($year, $rates['bida_cap'], 8), '1200', 4);
            if (bccomp(bcadd($calc['royalty'], $calc['marketing'], 4), $cap, 4) > 0) {
                $workings['bida_warning'] = $cap;
            }
        }
        $figures = ['net_sales' => $net, 'royalty' => $calc['royalty'], 'marketing' => $calc['marketing'], 'master_share' => $calc['master_share'],
            'vat' => $calc['vat'], 'wht' => $calc['wht'], 'total_due' => $calc['total_due'], 'workings' => $workings];

        return DB::transaction(function () use ($agreementId, $period, $figures, $by): int {
            $run = $this->store->lockRun($agreementId, $period);
            if ($run !== null && $run['state'] !== 'draft') {
                throw new SettlementRefused('run_locked');
            }

            return $this->store->saveRun($agreementId, $period, $run['id'] ?? null, $figures, $by);
        });
    }

    public function approveRun(int $runId, ?int $by): void
    {
        DB::transaction(function () use ($runId, $by): void {
            $run = $this->store->lockRunById($runId);
            if ($run === null || $run['state'] !== 'draft') {
                throw new SettlementRefused('run_locked');
            }
            $this->store->markRunApproved($runId, $by);
        });
    }

    /**
     * অনুমোদিত মাসের রয়্যালটি থেকে আন্তঃকোম্পানি চালান — দুই কোম্পানির খাতায় একসাথে (মালিকের পরিকল্পনা ৪.৩); একবারই।
     *
     * @return array{ours: int, theirs: int} দুই ভাউচারের id
     */
    public function invoiceRun(int $runId, ?int $by): array
    {
        return DB::transaction(function () use ($runId, $by): array {
            $run = $this->store->lockRunById($runId);
            if ($run === null || $run['state'] === 'draft') {
                throw new SettlementRefused('not_approved');
            }
            if ($run['state'] !== 'approved') {
                throw new SettlementRefused('already_invoiced');
            }
            $refs = $this->store->postRoyaltyInvoice($runId, $by);
            $this->store->markRunInvoiced($runId, $refs);

            return $refs;
        });
    }

    /** ক্রস-রিডেম্পশনের হার: চুক্তিতে লেখা, নইলে কোম্পানির ডিফল্ট; ০–১০০-এর বাইরে হলে ১০০ */
    public function redemptionRate(int $otherCompanyId): string
    {
        $r = $this->store->redemptionRate((int) CompanyContext::id(), $otherCompanyId) ?? $this->store->rates()['redemption'];

        return ! is_numeric($r) || bccomp($r, '0', 4) < 0 || bccomp($r, '100', 4) > 0 ? '100' : $r;
    }

    /** এই কোম্পানির বিক্রি করা অগ্রিম অন্য কোম্পানির দোকানে ব্যবহার হলো। @return int সারির id */
    public function redeemElsewhere(int $toCompanyId, ?int $toBranchId, string $kind, ?int $sourceId, ?string $reference, string $value, CarbonImmutable $at, ?int $by): int
    {
        if (! in_array($kind, ['package', 'gift', 'membership'], true) || ! is_numeric($value) || bccomp($value, '0', 4) <= 0) {
            throw new SettlementRefused('bad_redemption');
        }
        if ($toCompanyId === (int) CompanyContext::id()) {
            throw new SettlementRefused('same_company');
        }
        // ⓘ চুক্তি ছাড়া কোনো কোম্পানির নামে পাওনা বসে না (Tab2-এর review, CO ১৯ ডিসেম্বর)
        if (! $this->store->inNetwork((int) CompanyContext::id(), $toCompanyId)) {
            throw new SettlementRefused('no_agreement');
        }
        $rate = $this->redemptionRate($toCompanyId);

        return $this->store->addRedemption(['to_company_id' => $toCompanyId, 'to_branch_id' => $toBranchId, 'kind' => $kind, 'source_id' => $sourceId,
            'reference' => $reference, 'value' => $value, 'rate_percent' => $rate, 'payable' => $this->calculator->pct($value, $rate),
            'period' => $at->format('Y-m'), 'redeemed_at' => $at], $by);
    }

    /**
     * এক জোড়ার এক মাসের বিবরণী।
     *
     * @return array{statement_no: string, rows: int, value: string, payable: string}
     */
    public function settleRedemptions(int $toCompanyId, string $period): array
    {
        self::month($period);

        return DB::transaction(function () use ($toCompanyId, $period): array {
            $rows = $this->store->lockOpenRedemptions($toCompanyId, $period);
            if ($rows === []) {
                throw new SettlementRefused('nothing_to_settle');
            }
            $no = 'XR-'.str_replace('-', '', $period).'-'.$toCompanyId.'-'.$this->store->nextStatementSerial($period);
            $this->store->markSettled(array_map(fn (array $r): int => $r['id'], $rows), $no);

            return ['statement_no' => $no, 'rows' => count($rows),
                'value' => array_reduce($rows, fn (string $s, array $r): string => bcadd($s, $r['value'], 4), '0'),
                'payable' => array_reduce($rows, fn (string $s, array $r): string => bcadd($s, $r['payable'], 4), '0')];
        });
    }
}
