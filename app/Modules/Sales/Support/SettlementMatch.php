<?php

declare(strict_types=1);

namespace App\Modules\Sales\Support;

use InvalidArgumentException;

/**
 * ⭐ কাউন্টারের কার্ড/MFS/QR-এর টাকা ব্যাংকের সারির সাথে জোড়া — নমুনা পর্দা ১২ (১২ ডিসেম্বর ২০২৬; Nexus CO: "স্লিপের নম্বর
 *   আছে, ব্যাংকের সারি নেই — পরের দিন ক্যাশিয়ারের নামে")।
 *
 * ⓘ খাঁটি হিসাব — ডাটাবেস নেই, খাতায় কিছু লেখে না। টাকা কোথায় বসবে (মালিকের ক/খ/গ) তা পরের ধাপ; এটা কেবল বলে কোনটা মিলল।
 *
 * ── জোড়ার নিয়ম ────────────────────────────────────────────────────
 *   · একই ব্যাংক/MFS হিসাব।
 *   · আমাদের নম্বর (অনুমোদন নম্বর, TrxID, ব্যাংকের ref) ব্যাংকের সারির reference বা বিবরণে আছে — বড়-ছোট হাতের ভেদ নেই,
 *     পুরো শব্দ হিসেবে (482913 মেলে "STL 1211 · 482913"-এ, কিন্তু 4829 মেলে না)।
 *   · ব্যাংকের জমা = পুরো অঙ্ক, অথবা পুরো অঙ্ক − চার্জ (চার্জ = অঙ্ক × হার%, দুই ঘরে, অর্ধেক হলে উপরে)।
 *   · ব্যাংকের তারিখ আমাদের তারিখের দিন থেকে [[DAYS]] দিনের মধ্যে।
 *   · এক সারি এক টাকাতেই — দুবার নয়। প্রথম যোগ্য সারি, তারিখ আর id-এর ক্রমে।
 *
 * ── ফল ──────────────────────────────────────────────────────────────
 *   প্রতিটা টাকা ঠিক একটা দলে — মিলেছে বা ব্যাংকে নেই; প্রতিটা সারি ঠিক একটা দলে — মিলেছে বা খাতায় নেই।
 *
 * @phpstan-type Ours array{key: string, account: int, ref: string, amount: string, date: string, rate: string}
 * @phpstan-type Line array{id: int, account: int, reference: string, description: string, credit: string, date: string}
 * @phpstan-type Pair array{key: string, line: int, gross: string, charge: string, net: string, bank_kept_charge: bool}
 */
final class SettlementMatch
{
    /** ব্যাংক কত দিন পরে পর্যন্ত জমা দিতে পারে */
    public const DAYS = 3;

    /**
     * চার্জ — অঙ্ক × হার% , দুই ঘরে, অর্ধেক হলে উপরে (৬৭২.৫৮৫ → ৬৭২.৫৯)।
     */
    public static function charge(string $amount, string $ratePercent): string
    {
        if (bccomp($amount, '0', 4) < 0 || bccomp($ratePercent, '0', 4) < 0 || bccomp($ratePercent, '100', 4) > 0) {
            throw new InvalidArgumentException('settlement.bad_charge_input');
        }

        $exact = bcdiv(bcmul($amount, $ratePercent, 10), '100', 10);

        return bcadd(bcadd($exact, '0.005', 10), '0', 2);
    }

    /**
     * @param  list<Ours>  $ours
     * @param  list<Line>  $lines
     * @return array{matched: list<Pair>, not_in_bank: list<string>, not_in_books: list<int>}
     */
    public static function match(array $ours, array $lines): array
    {
        usort($lines, fn (array $a, array $b) => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);

        $used = [];
        $matched = [];
        $missing = [];

        foreach ($ours as $item) {
            $gross = bcadd($item['amount'], '0', 2);
            $charge = self::charge($item['amount'], $item['rate']);
            $net = bcsub($gross, $charge, 2);
            $found = null;

            foreach ($lines as $line) {
                if (isset($used[$line['id']]) || $line['account'] !== $item['account'] || ! self::inWindow($item['date'], $line['date'])) {
                    continue;
                }

                if (! self::carries($line, $item['ref'])) {
                    continue;
                }

                $credit = bcadd($line['credit'], '0', 2);

                if (bccomp($credit, $gross, 2) === 0 || bccomp($credit, $net, 2) === 0) {
                    $found = [$line, bccomp($credit, $net, 2) === 0 && bccomp($charge, '0', 2) > 0];
                    break;
                }
            }

            if ($found === null) {
                $missing[] = $item['key'];

                continue;
            }

            [$line, $kept] = $found;
            $used[$line['id']] = true;
            $matched[] = [
                'key' => $item['key'],
                'line' => $line['id'],
                'gross' => $gross,
                'charge' => $charge,
                'net' => $net,
                'bank_kept_charge' => $kept,
            ];
        }

        $orphans = [];

        foreach ($lines as $line) {
            if (! isset($used[$line['id']]) && bccomp($line['credit'], '0', 4) > 0) {
                $orphans[] = $line['id'];
            }
        }

        return ['matched' => $matched, 'not_in_bank' => $missing, 'not_in_books' => $orphans];
    }

    /** @param  Line  $line */
    private static function carries(array $line, string $ref): bool
    {
        $ref = trim($ref);

        if ($ref === '') {
            return false;
        }

        $pattern = '/(?<![A-Za-z0-9])'.preg_quote($ref, '/').'(?![A-Za-z0-9])/i';

        return preg_match($pattern, $line['reference']) === 1 || preg_match($pattern, $line['description']) === 1;
    }

    private static function inWindow(string $ours, string $bank): bool
    {
        $from = strtotime($ours);
        $at = strtotime($bank);

        return $from !== false && $at !== false && $at >= $from && $at <= $from + self::DAYS * 86400;
    }
}
