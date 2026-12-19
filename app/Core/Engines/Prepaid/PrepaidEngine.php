<?php

declare(strict_types=1);

namespace App\Core\Engines\Prepaid;

use App\Core\Contracts\CustomerGiftCards;
use App\Core\Contracts\SalesOffers;
use App\Core\Engines\Prepaid\Contracts\PrepaidBooks;
use App\Core\Engines\Prepaid\Contracts\PrepaidStore;
use App\Core\Events\PrepaidUseReversed;
use App\Core\Support\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ আগাম-ইঞ্জিন — প্যাকেজ, সদস্যপদ, ওয়ালেট (নকশা §6; মালিক ১৯ ডিসেম্বর ২০২৬: "ইঞ্জিন দিয়ে চালাও সব কিছু, সেন্ট্রালি")।
 *
 * কী করে:
 * - ব্যবহার ([[use()]]) — এক সেশন বা ওয়ালেটের টাকা; দায়ের এক ভাগ আয়ে যায়, সেবা-দেওয়া বা বেচা শাখায় (`revenueBranchRule`)।
 * - ফেরানো ([[reverse()]]) — উল্টো সারি, আগেরটা অক্ষত (insert-only খাতা)।
 * - সময়ের আয় ([[accrue()]]) — সদস্যপদের দাম দিনে দিনে সমান ভাগে আয়ে।
 * - মেয়াদ ([[expire()]]) — বাকি দায় breakage নিয়মে আয়ে বা দায়েই।
 * - এক জায়গায় জের ([[balances()]]) — নিজের আর পরিবারের আগাম জিনিস, গিফট কার্ড আর পয়েন্ট (গিফট কার্ড আর পয়েন্ট যার যার
 *   মডিউলে থাকে — এখানে কেবল পড়া, নতুন করে বানানো নয়: [[CustomerGiftCards]], [[SalesOffers::pointsOf()]])।
 *
 * ⓘ বিক্রি এখানে নয়: প্যাকেজ বা সদস্যপদের বিল বিক্রয়/POS-এর, আর দায়টা সেই বিলই বসায়; মডিউল জিনিসটা লেখে বিলের id সহ।
 * ⓘ ভাগের অঙ্ক সার্ভিস-প্যাকেজের একই নিয়ম (সার্ভিস মডিউলের প্যাকেজ-ডেস্ক): দাম ÷ মোট সেশন,
 *   ২ ঘরে; শেষ সেশন বাকিটা নেয়, যাতে পয়সার ভগ্নাংশ দায়ে পড়ে না থাকে।
 */
final class PrepaidEngine
{
    /** একবারে মেয়াদ/সময়ের কাজে বড়জোর এতগুলো — রাতের ঘড়ি বারবার ডাকে। */
    public const BATCH = 500;

    public const REASONS = ['not_active', 'expired', 'not_yours', 'not_covered', 'wrong_branch', 'nothing_left',
        'too_much', 'already_reversed', 'not_a_use', 'bad_amount', 'wrong_kind', 'reason_needed', 'no_plan', 'price_changed'];

    public function __construct(
        private readonly PrepaidStore $store,
        private readonly PrepaidBooks $books,
    ) {}

    /**
     * একবার ব্যবহার — প্যাকেজে এক সেশন, ওয়ালেটে `$amount` টাকা। একই `$idempotencyKey` দুবার এলে প্রথম সারির id ফেরে।
     * ⭐ `$productId` — প্যাকেজের পণ্য-সারির একটা একক (সেবার বদলে পণ্য; `$serviceId` তখন null)। কেবল প্যাকেজে, ওয়ালেটে নয়।
     *
     * @return int খাতার সারির id
     */
    public function use(string $kind, int $holdingId, int $customerId, int $branchId, ?int $serviceId, string $idempotencyKey,
        ?string $amount = null, ?string $sourceType = null, ?int $sourceId = null, ?int $by = null, ?CarbonImmutable $today = null, ?int $productId = null): int
    {
        $today ??= CarbonImmutable::today();
        $this->mustBe($productId === null || ($serviceId === null && $kind === Holding::PACKAGE), 'not_covered');

        return DB::transaction(function () use ($kind, $holdingId, $customerId, $branchId, $serviceId, $idempotencyKey, $amount, $sourceType, $sourceId, $by, $today, $productId): int {
            $holding = $this->store->lockHolding($kind, $holdingId);

            // ⓘ তালার পরে খোঁজা — দুটো একই চাপ একসাথে এলে দ্বিতীয়টা প্রথমটার সারি দেখে
            if (($done = $this->store->findUse($idempotencyKey)) !== null) {
                return $done;
            }

            $this->mustBe($holding->kind !== Holding::MEMBERSHIP, 'wrong_kind');
            $this->mustBe($holding->state === Holding::ACTIVE, 'not_active');
            $this->mustBe(! $holding->expiredOn($today), 'expired');
            $this->mustBe($this->store->mayUse($holding, $customerId), 'not_yours');
            $this->mustBe($this->store->branchAllowed($holding, $branchId), 'wrong_branch');
            $this->mustBe($productId === null || $holding->kind === Holding::PACKAGE, 'not_covered');
            $this->mustBe($this->store->covers($holding, $serviceId, $productId), 'not_covered');

            [$units, $value] = $holding->kind === Holding::PACKAGE
                ? [1, $this->shareOfOneSession($holding, $this->store->unitShare($holding, $serviceId, $productId))]
                : [0, $this->walletAmount($holding, $amount)];

            $revenueBranch = $this->store->revenueBranchRule() === 'sold' ? $holding->soldBranchId : $branchId;
            $split = $this->books->split($holding, $value, $serviceId);
            $voucher = $this->books->release($holding, $revenueBranch, $value, $holding->label ?? $holding->kind, $serviceId);

            return $this->store->insertUse(new UseLine(
                kind: $holding->kind, holdingId: $holding->id, reason: UseLine::USE, customerId: $customerId,
                branchId: $branchId, revenueBranchId: $revenueBranch, units: $units, value: $value,
                idempotencyKey: $idempotencyKey, serviceId: $serviceId, sourceType: $sourceType, sourceId: $sourceId,
                voucherId: $voucher, by: $by, net: $split['net'], vat: $split['vat'], vatAccountId: $split['vat_account_id'], productId: $productId,
            ));
        });
    }

    /**
     * ⭐ বিক্রির আগের দাম (Commerce-এর অনলাইন বিক্রি আর ডেস্ক — দুই পথে একই) — গ্রাহকের কাছ থেকে নেওয়া হবে `total`।
     * ওয়ালেটে পরিকল্পনা নেই: `$amount` ভরা হয়, ভ্যাট নয় (বহু-কাজের স্টোর-ক্রেডিট — ভ্যাট সেবা দেওয়ার দিনে)।
     *
     * @return array{net: string, vat: string, total: string, vat_account_id: ?int}
     */
    public function quote(string $kind, ?int $planId, int $branchId, ?string $amount = null, ?int $customerId = null): array
    {
        $this->mustBe(in_array($kind, [Holding::PACKAGE, Holding::MEMBERSHIP, Holding::WALLET], true), 'wrong_kind');

        if ($kind === Holding::WALLET) {
            $this->mustBe($amount !== null && is_numeric($amount) && bccomp($amount, '0', 4) > 0, 'bad_amount');
            $amount = bcadd($amount, '0', 4);

            return ['net' => $amount, 'vat' => '0.0000', 'total' => $amount, 'vat_account_id' => null];
        }

        // ⓘ গ্রাহক জানা থাকলে প্রথম সদস্যপদে ভর্তি ফি দোকান নিজে যোগ করে ([[PrepaidStore::quote()]])
        $quote = $planId === null ? null : $this->store->quote($kind, $planId, $branchId, $customerId);
        $this->mustBe($quote !== null, 'no_plan');

        return $quote;
    }

    /**
     * ⭐ বিক্রি — প্যাকেজ বা সদস্যপদ বসে (ওয়ালেটে জের বাড়ে), দায় আর ভ্যাট বিক্রির দিনেই খাতায় (IFRS 15: আগাম টাকা = চুক্তির দায়)।
     *   একই `$idempotencyKey` দুবার এলে প্রথম জিনিসের id ফেরে, নতুন কিছু নয়।
     * ⓘ টাকা আগেই রসিদে গ্রাহকের অগ্রিমে (অনলাইনে পে-লিংক, ডেস্কে রসিদ) — এখানে পাওনা ডেবিট হয়ে সেটা মেলে।
     * ⛔ `$total` পর্দায় যা দেখানো হয়েছিল; এর মধ্যে দাম বদলালে থামে (price_changed) — কম টাকায় বেচা হয় না।
     * ⓘ `$paidQuote` — গ্রাহক আগেই যে দাম দেখে টাকা দিয়েছেন (নবায়নের পে-লিংক; Tab2-এর review ৩): সেই নিট/ভ্যাট/মোটেই বসে,
     *   আজকের দাম বদলালেও থামে না; ভ্যাটের খাত আজকের পরিকল্পনা থেকে (না পেলে ডিফল্ট)।
     *
     * @param  array{net: string, vat: string, total: string}|null  $paidQuote
     * @return int জিনিসের id
     */
    public function issue(string $kind, ?int $planId, int $customerId, int $branchId, string $total, string $sourceType, int $sourceId,
        string $idempotencyKey, ?int $by = null, ?CarbonImmutable $today = null, ?array $paidQuote = null): int
    {
        $today ??= CarbonImmutable::today();

        try {
            return DB::transaction(function () use ($kind, $planId, $customerId, $branchId, $total, $sourceType, $sourceId, $idempotencyKey, $by, $today, $paidQuote): int {
                if (($done = $this->store->findSale($idempotencyKey)) !== null) {
                    return $done;
                }

                $quote = $paidQuote !== null ? $this->paid($kind, $planId, $branchId, $paidQuote) : $this->quote($kind, $planId, $branchId, $kind === Holding::WALLET ? $total : null, $customerId);
                $this->mustBe(is_numeric($total) && bccomp($quote['total'], $total, 4) === 0, 'price_changed');

                $holdingId = $this->store->issueHolding($kind, $planId, $customerId, $branchId, $quote['net'], $today, $by);
                $voucher = $this->books->sold($kind, $customerId, $branchId, $quote, $kind.' #'.$holdingId);
                $this->store->insertSale(new Sale($kind, $planId, $holdingId, $customerId, $branchId, $quote['net'], $quote['vat'],
                    $quote['total'], $sourceType, $sourceId, $idempotencyKey, $voucher, $by));

                return $holdingId;
            });
        } catch (UniqueConstraintViolationException $e) {
            // ⓘ একই চাবি একই মুহূর্তে দুবার — দ্বিতীয়টা পুরোটা ফিরেছে, প্রথমটার জিনিস ফেরে
            return $this->store->findSale($idempotencyKey) ?? throw $e;
        }
    }

    /**
     * @param  array{net: string, vat: string, total: string}  $paid
     * @return array{net: string, vat: string, total: string, vat_account_id: ?int}
     */
    private function paid(string $kind, ?int $planId, int $branchId, array $paid): array
    {
        $this->mustBe(in_array($kind, [Holding::PACKAGE, Holding::MEMBERSHIP], true) && $planId !== null, 'no_plan');
        foreach (['net', 'vat', 'total'] as $k) {
            $this->mustBe(is_numeric($paid[$k] ?? null) && bccomp((string) $paid[$k], '0', 4) >= 0, 'bad_amount');
        }
        $this->mustBe(bccomp(bcadd((string) $paid['net'], (string) $paid['vat'], 4), (string) $paid['total'], 4) === 0, 'bad_amount');

        return ['net' => bcadd((string) $paid['net'], '0', 4), 'vat' => bcadd((string) $paid['vat'], '0', 4), 'total' => bcadd((string) $paid['total'], '0', 4),
            'vat_account_id' => $this->store->quote($kind, $planId, $branchId)['vat_account_id'] ?? null];
    }

    /**
     * ভুল ব্যবহার ফেরানো — উল্টো চিহ্নের নতুন সারি, সেশন আর দায় ফেরে; একবারই।
     *
     * ⓘ ব্যবহারের দিনের নিট আর ভ্যাটই উল্টায় (সারিতে লেখা), আজকের হারে নয়; পুরোনো সারিতে না থাকলে দোকান আজকের ভাগ ধরে।
     * ⭐ জিনিস বন্ধ বা মেয়াদ-পেরোনো হলে (CO, ১৯ ডিসেম্বর ২০২৬): জিনিস আবার খোলে না (সেশন ফেরে না); টাকা আয় থেকে দায়ে ফিরে
     *   সোজা অন্যান্য আয়ে (breakage-এর খাত) — `breakageRule` 'never' হলে দায়েই থাকে, মেয়াদের নিয়মের মতো।
     */
    public function reverse(int $useId, string $reason, ?int $by = null, ?CarbonImmutable $today = null): int
    {
        $reason = trim($reason);
        $this->mustBe($reason !== '', 'reason_needed');
        $today ??= CarbonImmutable::today();

        return DB::transaction(function () use ($useId, $reason, $by, $today): int {
            $use = $this->store->lockUse($useId);
            $this->mustBe($use['reason'] === UseLine::USE, 'not_a_use');
            $this->mustBe(! $use['reversed'], 'already_reversed');

            $holding = $this->store->lockHolding($use['kind'], $use['holding_id']);
            $split = isset($use['net'], $use['vat'])
                ? ['net' => $use['net'], 'vat' => $use['vat'], 'vat_account_id' => $use['vat_account_id'] ?? null]
                : $this->books->split($holding, $use['value'], $use['service_id']);
            $voucher = $this->books->unrelease($holding, $use['revenue_branch_id'], $use['value'], $reason, $use['service_id'], $split);
            $closed = $holding->expiredOn($today) || ! $this->store->stillOpen($holding);

            $reversal = $this->store->insertUse(new UseLine(
                kind: $use['kind'], holdingId: $use['holding_id'], reason: UseLine::REVERSAL, customerId: $use['customer_id'],
                branchId: $use['branch_id'], revenueBranchId: $use['revenue_branch_id'], units: $closed ? 0 : -$use['units'],
                value: bcmul($use['value'], '-1', 4), idempotencyKey: 'reverse:'.$useId, serviceId: $use['service_id'],
                reversalOf: $useId, voucherId: $voucher, by: $by, note: $reason,
                net: bcmul($split['net'], '-1', 4), vat: bcmul($split['vat'], '-1', 4), vatAccountId: $split['vat_account_id'],
                productId: isset($use['product_id']) ? (int) $use['product_id'] : null,
            ));

            if ($closed && $this->store->breakageRule() === 'on_expiry') {
                $broke = $this->books->breakage($holding, $use['value'], $holding->label ?? $holding->kind);
                $this->store->insertUse(new UseLine(
                    kind: $use['kind'], holdingId: $use['holding_id'], reason: UseLine::BREAKAGE, customerId: $holding->customerId,
                    branchId: $holding->soldBranchId, revenueBranchId: $holding->soldBranchId, units: 0, value: $use['value'],
                    idempotencyKey: 'reverse-breakage:'.$useId, voucherId: $broke, by: $by, note: $reason,
                ));
            }

            // ⓘ পাকা হলে তবেই ঘোষণা — কমিশনের মতো শ্রোতারা নিজের দিক ফেরায় ([[PrepaidUseReversed]])
            $companyId = (int) CompanyContext::id();
            DB::afterCommit(fn () => event(PrepaidUseReversed::of($useId, $reversal, $use['source_type'] ?? null,
                isset($use['source_id']) ? (int) $use['source_id'] : null, $use['value'], $companyId, $by)));

            return $reversal;
        });
    }

    /** ওয়ালেটে টাকা ভরা — বিলের দায় বিল বসায়, এখানে কেবল জের। */
    public function topUp(int $walletId, string $amount, ?string $sourceType = null, ?int $sourceId = null): void
    {
        $this->mustBe(is_numeric($amount) && bccomp($amount, '0', 4) > 0, 'bad_amount');

        DB::transaction(function () use ($walletId, $amount, $sourceType, $sourceId): void {
            $holding = $this->store->lockHolding(Holding::WALLET, $walletId);
            $this->mustBe($holding->kind === Holding::WALLET, 'wrong_kind');
            $this->mustBe($holding->state === Holding::ACTIVE, 'not_active');
            $this->store->addValue(Holding::WALLET, $walletId, bcadd($amount, '0', 4), $sourceType, $sourceId);
        });
    }

    /**
     * ⭐ সদস্যপদের সময়ের আয় — শুরু থেকে আজ পর্যন্ত দিনের ভাগে যা আয় হওয়ার কথা, তার যতটা এখনো দায়ে, ততটা আয়ে (বেচা শাখায়)।
     * দিনে একবারই (চাবি = জিনিস + দিন), শেষ দিনে বাকিটা।
     *
     * @return int কয়টা জিনিসে আয় গেল
     */
    public function accrue(?CarbonImmutable $today = null): int
    {
        $today = ($today ?? CarbonImmutable::today())->startOfDay();
        $n = 0;
        $after = 0;

        // ⓘ ভাগে ভাগে সবাই (id-র ক্রমে) — সীমার পরের জিনিস আর বাদ পড়ে না
        do {
            $ids = $this->store->accruing($today, self::BATCH, $after);
            foreach ($ids as $id) {
                $after = max($after, (int) $id);
                $n += $this->accrueOne((int) $id, $today);
            }
        } while (count($ids) >= self::BATCH);

        return $n;
    }

    private function accrueOne(int $id, CarbonImmutable $today): int
    {
        return DB::transaction(function () use ($id, $today): int {
            $holding = $this->store->lockHolding(Holding::MEMBERSHIP, $id);
            $key = 'accrue:'.Holding::MEMBERSHIP.':'.$id.':'.$today->toDateString();

            if ($holding->state !== Holding::ACTIVE || $holding->startsOn === null || $holding->expiresOn === null
                || $this->store->findUse($key) !== null) {
                return 0;
            }

            $due = bcsub($this->earnedBy($holding, $today), $holding->released, 4);

            if (bccomp($due, '0', 4) <= 0) {
                return 0;
            }

            $voucher = $this->books->release($holding, $holding->soldBranchId, $due, $holding->label ?? $holding->kind);
            $this->store->insertUse(new UseLine(
                kind: Holding::MEMBERSHIP, holdingId: $id, reason: UseLine::ACCRUAL, customerId: $holding->customerId,
                branchId: $holding->soldBranchId, revenueBranchId: $holding->soldBranchId, units: 0, value: $due,
                idempotencyKey: $key, voucherId: $voucher,
            ));

            return 1;
        });
    }

    /**
     * ⭐ মেয়াদ — পেরোনো চালু জিনিস বন্ধ; বাকি দায় `breakageRule` ধরে: 'on_expiry' হলে অন্যান্য আয়ে (বেচা শাখায়),
     * 'never' হলে দায়েই থাকে (ফেরতযোগ্য বা আইনে বাধ্য হলে)।
     *
     * @return int কয়টা বন্ধ হলো
     */
    public function expire(?CarbonImmutable $today = null): int
    {
        $today = ($today ?? CarbonImmutable::today())->startOfDay();
        $rule = $this->store->breakageRule();
        $n = 0;
        $after = [];

        // ⓘ ভাগে ভাগে সবাই — প্রতি ধরনে id-র ক্রমে
        do {
            $batch = $this->store->dueToExpire($today, self::BATCH, $after);
            foreach ($batch as [$kind, $id]) {
                $after[$kind] = max($after[$kind] ?? 0, (int) $id);
                $n += $this->expireOne($kind, (int) $id, $today, $rule);
            }
        } while (count($batch) >= self::BATCH);

        return $n;
    }

    private function expireOne(string $kind, int $id, CarbonImmutable $today, string $rule): int
    {
        return DB::transaction(function () use ($kind, $id, $today, $rule): int {
            $holding = $this->store->lockHolding($kind, $id);

            if ($holding->state !== Holding::ACTIVE || ! $holding->expiredOn($today)) {
                return 0;
            }

            $left = $holding->left();

            if ($rule === 'on_expiry' && bccomp($left, '0', 4) > 0) {
                $voucher = $this->books->breakage($holding, $left, $holding->label ?? $holding->kind);
                $this->store->insertUse(new UseLine(
                    kind: $kind, holdingId: $id, reason: UseLine::BREAKAGE, customerId: $holding->customerId,
                    branchId: $holding->soldBranchId, revenueBranchId: $holding->soldBranchId, units: 0, value: $left,
                    idempotencyKey: 'breakage:'.$kind.':'.$id, voucherId: $voucher,
                ));
            }

            $this->store->close($kind, $id, 'expired');

            return 1;
        });
    }

    /**
     * ⭐ একজন গ্রাহকের সব আগাম — নিজের আর পরিবারের অনুমতি-দেওয়া জিনিস, গিফট কার্ডের জের আর পয়েন্ট।
     *
     * @return array{holdings: list<Holding>, gift_cards: string, points: string, points_worth: string}
     */
    public function balances(int $customerId): array
    {
        $points = app(SalesOffers::class)->pointsOf($customerId);

        return [
            'holdings' => $this->store->holdingsFor($customerId),
            'gift_cards' => app(CustomerGiftCards::class)->balanceOf($customerId),
            'points' => (string) ($points['points'] ?? '0'),
            'points_worth' => (string) ($points['worth'] ?? '0'),
        ];
    }

    /** এক সেশনের দাম — দাম ÷ মোট সেশন (২ ঘর), শেষ সেশনে বাকিটা, কখনো বাকির বেশি নয়। */
    public function shareOfOneSession(Holding $holding, ?string $unit = null): string
    {
        $this->mustBe($holding->unitsLeft > 0, 'nothing_left');
        $left = $holding->left();

        if ($holding->unitsLeft === 1) {
            return $left;
        }

        // ⭐ সারির নিজের ভাগ (বিক্রির দিনে বসা) থাকলে সেটাই; নইলে সমান ভাগ — শেষ সেশনে বাকি পুরোটা, তাই যোগফল দামেই মেলে
        $share = $unit !== null && is_numeric($unit) && bccomp($unit, '0', 4) >= 0
            ? bcadd($unit, '0', 4)
            : bcadd(bcdiv($holding->price, (string) max(1, $holding->unitsTotal), 2), '0', 4);

        return bccomp($share, $left, 4) > 0 ? $left : $share;
    }

    /** শুরু থেকে `$day` পর্যন্ত যতটা আয় হওয়ার কথা — দিনের সমান ভাগ (শুরুর দিন গোনা), শেষ দিনে পুরোটা। */
    public function earnedBy(Holding $holding, CarbonImmutable $day): string
    {
        $start = $holding->startsOn?->startOfDay();
        $end = $holding->expiresOn?->startOfDay();

        if ($start === null || $end === null || $day->lt($start)) {
            return '0.0000';
        }

        if ($day->gte($end)) {
            return bcadd($holding->price, '0', 4);
        }

        $total = (int) $start->diffInDays($end) + 1;
        $gone = (int) $start->diffInDays($day) + 1;

        return bcdiv(bcmul($holding->price, (string) $gone, 4), (string) $total, 4);
    }

    private function walletAmount(Holding $holding, ?string $amount): string
    {
        $this->mustBe($amount !== null && is_numeric($amount) && bccomp($amount, '0', 4) > 0, 'bad_amount');
        $amount = bcadd((string) $amount, '0', 4);
        $this->mustBe(bccomp($amount, $holding->left(), 4) <= 0, 'too_much');

        return $amount;
    }

    private function mustBe(bool $ok, string $reason): void
    {
        if (! $ok) {
            throw new PrepaidRefused($reason);
        }
    }
}
