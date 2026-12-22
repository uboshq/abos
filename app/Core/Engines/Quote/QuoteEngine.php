<?php

declare(strict_types=1);

namespace App\Core\Engines\Quote;

use App\Core\Engines\Quote\Contracts\QuoteStore;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ কোটেশন আর কিস্তিতে জমা (পরিকল্পনা §13 সারি 52 — ব্রাইডাল): বড় অনুষ্ঠানের বুকিংয়ের দামের কাগজ, মেয়াদসহ,
 * আর অনুষ্ঠানের আগে কয়েক কিস্তিতে জমার সূচি; প্রতিটা কিস্তির টাকা পে-লিংকে আসে।
 *
 * নিয়ম:
 * - কোটেশনের মোট = বুকিংয়ের এখনকার দাম থেকে আগে জমা বাদ (দুবার চাওয়া নয়); কিস্তির যোগফল ঠিক ততটাই;
 * - কিস্তি 1 থেকে [[MAX_INSTALLMENTS]]টা, তারিখ ক্রমে, আজ বা পরে, অনুষ্ঠানের দিন বা তার আগে;
 * - মেয়াদ আজ থেকে অনুষ্ঠানের দিন পর্যন্ত; মেয়াদ পেরোলে "রাজি" লেখা যায় না;
 * - কোনো কিস্তির টাকা এলে নতুন কোটেশন বসে না (টাকা-পাওয়া কাগজ বদলানো যায় না);
 * - লিংক কেবল "রাজি" কোটেশনের, টাকা-না-পাওয়া কিস্তির, আর যার খোলা লিংক নেই তার।
 */
final class QuoteEngine
{
    public const MAX_INSTALLMENTS = 6;

    public const OPEN = 'open';

    public const ACCEPTED = 'accepted';

    public const REPLACED = 'replaced';

    public function __construct(private readonly QuoteStore $store) {}

    /**
     * অনুষ্ঠানের আগে সমান কিস্তির প্রস্তাব — প্রথমটা আজ, শেষটা অনুষ্ঠানের 7 দিন আগে (না হলে অনুষ্ঠানের দিন), মাঝেরগুলো সমান ফাঁকে;
     * শেষ কিস্তিতে পয়সার বাকিটা।
     *
     * @return list<array{due_on: string, amount: string}>
     */
    public static function suggest(string $total, int $count, CarbonImmutable $today, CarbonImmutable $eventOn): array
    {
        $count = max(1, min(self::MAX_INSTALLMENTS, $count));
        $last = $eventOn->subDays(7)->greaterThan($today) ? $eventOn->subDays(7) : $eventOn;
        $span = max(0, (int) $today->diffInDays($last));
        $each = bcadd(bcdiv($total, (string) $count, 8), '0', 2);
        $left = bcadd($total, '0', 2);
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $amount = $i === $count - 1 ? $left : $each;
            $left = bcsub($left, $amount, 2);
            $day = $count === 1 ? $today : $today->addDays(intdiv($span * $i, $count - 1));
            $out[] = ['due_on' => $day->toDateString(), 'amount' => $amount];
        }

        return $out;
    }

    /** যা এখনো চাওয়ার — বুকিংয়ের দাম থেকে আগে জমা বাদ */
    public function owed(int $bookingId): string
    {
        $b = $this->store->booking($bookingId) ?? throw new QuoteRefused('no_booking', 'booking');
        $left = bcsub($b['total'], $b['paid_before'], 2);

        return bccomp($left, '0', 2) > 0 ? $left : '0.00';
    }

    /**
     * @param  list<array{due_on?: mixed, amount?: mixed}>  $installments
     */
    public function draft(int $bookingId, string $validUntil, array $installments, ?string $terms, CarbonImmutable $today, ?int $by): int
    {
        $b = $this->store->booking($bookingId) ?? throw new QuoteRefused('no_booking', 'booking');
        if (! $b['open']) {
            throw new QuoteRefused('closed', 'booking');
        }
        if (! $b['has_party']) { // ⓘ কোর পক্ষের ধরন জানে না — বুকিংয়ে কেউ বাঁধা আছে কিনা, এটুকুই (TheDealerPaidTheCompanyNotMeTest)
            throw new QuoteRefused('no_customer', 'booking');
        }
        // ⓘ টাকা-পাওয়া কাগজ আর বদলায় না — সারি মেলানোর আগেই এই কারণ (bq2, 20 Dec 2026); লেনদেনের ভেতরের পরীক্ষা দৌড়ের পাহারা
        if ($this->store->hasPaidInstallment($bookingId)) {
            throw new QuoteRefused('has_paid', 'booking');
        }
        $total = $this->owed($bookingId);
        if (bccomp($total, '0', 2) <= 0) {
            throw new QuoteRefused('nothing_owed', 'booking');
        }
        $eventOn = $b['event_on'];
        $until = self::date($validUntil) ?? throw new QuoteRefused('valid_until', 'valid_until');
        if ($until < $today->toDateString() || $until > $eventOn) {
            throw new QuoteRefused('valid_until', 'valid_until');
        }

        $rows = [];
        foreach ($installments as $row) {
            if (! filled($row['due_on'] ?? null) && ! filled($row['amount'] ?? null)) {
                continue;
            }
            $due = self::date((string) ($row['due_on'] ?? '')) ?? throw new QuoteRefused('due_on');
            $amount = (string) ($row['amount'] ?? '');
            if (! is_numeric($amount) || bccomp($amount, '0', 2) <= 0 || ! preg_match('/^\d+(\.\d{1,2})?$/', $amount)) {
                throw new QuoteRefused('amount');
            }
            $rows[] = ['due_on' => $due, 'amount' => bcadd($amount, '0', 2)];
        }
        if ($rows === [] || count($rows) > self::MAX_INSTALLMENTS) {
            throw new QuoteRefused('count');
        }
        $prev = $today->toDateString();
        $sum = '0';
        foreach ($rows as $r) {
            if ($r['due_on'] < $prev || $r['due_on'] > $eventOn) {
                throw new QuoteRefused('due_order');
            }
            $prev = $r['due_on'];
            $sum = bcadd($sum, $r['amount'], 2);
        }
        if (bccomp($sum, $total, 2) !== 0) {
            throw new QuoteRefused('sum');
        }
        $terms = $terms === null ? null : (trim($terms) === '' ? null : mb_substr(trim($terms), 0, 2000));

        return DB::transaction(function () use ($bookingId, $total, $until, $terms, $rows, $by): int {
            if ($this->store->hasPaidInstallment($bookingId)) {
                throw new QuoteRefused('has_paid', 'booking');
            }

            return $this->store->write($bookingId, $total, $until, $terms, $rows, $by);
        });
    }

    /** গ্রাহক রাজি — কাউন্টারে লেখা; মেয়াদ পেরোলে বা অন্য কাগজে বদলে গেলে নয় */
    public function accept(int $quoteId, CarbonImmutable $today, ?int $by): void
    {
        DB::transaction(function () use ($quoteId, $today, $by): void {
            $this->store->lock($quoteId);
            $q = $this->store->quote($quoteId) ?? throw new QuoteRefused('no_quote', 'quote');
            if ($q['state'] !== self::OPEN) {
                throw new QuoteRefused('not_open', 'quote');
            }
            if ($q['valid_until'] < $today->toDateString()) {
                throw new QuoteRefused('expired', 'quote');
            }
            $this->store->markAccepted($quoteId, $by);
        });
    }

    /** এক কিস্তির পে-লিংক গ্রাহকের ফোনে — ঠিকানা ফেরে */
    public function sendInstallment(int $quoteId, int $seq, ?int $by): string
    {
        return DB::transaction(function () use ($quoteId, $seq, $by): string {
            $this->store->lock($quoteId);
            $q = $this->store->quote($quoteId) ?? throw new QuoteRefused('no_quote', 'quote');
            if ($q['state'] !== self::ACCEPTED) {
                throw new QuoteRefused('not_accepted', 'quote');
            }
            $row = collect($q['installments'])->firstWhere('seq', $seq) ?? throw new QuoteRefused('no_installment', 'quote');
            if ($row['paid']) {
                throw new QuoteRefused('already_paid', 'quote');
            }
            if ($row['link_open']) {
                throw new QuoteRefused('link_open', 'quote');
            }

            return $this->store->sendLink($quoteId, $seq, $row['amount'], $row['due_on'], $by);
        });
    }

    /** কিস্তির টাকা ডেস্কে — লিংক ছাড়া; রাজি কোটেশনের, টাকা-না-পাওয়া কিস্তির। খোলা লিংক থাকলে সেটা বন্ধ হয় (দুবার নয়)। */
    public function takeAtDesk(int $quoteId, int $seq, int $moneyAccountId, ?int $by): void
    {
        DB::transaction(function () use ($quoteId, $seq, $moneyAccountId, $by): void {
            $this->store->lock($quoteId);
            $q = $this->store->quote($quoteId) ?? throw new QuoteRefused('no_quote', 'quote');
            if ($q['state'] !== self::ACCEPTED) {
                throw new QuoteRefused('not_accepted', 'quote');
            }
            $row = collect($q['installments'])->firstWhere('seq', $seq) ?? throw new QuoteRefused('no_installment', 'quote');
            if ($row['paid']) {
                throw new QuoteRefused('already_paid', 'quote');
            }

            $this->store->takeAtDesk($quoteId, $seq, $row['amount'], $moneyAccountId, $by);
        });
    }

    private static function date(string $raw): ?string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return null;
        }
        try {
            $d = CarbonImmutable::createFromFormat('!Y-m-d', $raw);
        } catch (\Throwable) {
            return null;
        }

        return $d !== false && $d->format('Y-m-d') === $raw ? $raw : null;
    }
}
