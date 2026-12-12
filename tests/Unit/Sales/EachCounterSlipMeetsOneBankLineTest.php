<?php

declare(strict_types=1);

namespace Tests\Unit\Sales;

use App\Modules\Sales\Support\SettlementMatch;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * ⭐ কাউন্টারের প্রতিটা কার্ড/MFS/QR-এর টাকা ব্যাংকের একটা সারির সাথে — নমুনা পর্দা ১২-এর সংখ্যা হুবহু ([[SettlementMatch]])।
 *
 * হাতের উদাহরণ (পর্দা ১২, ১১-১২-২০২৬):
 *   EBL কার্ড ১.৫% — 3307 ৳৪৪,৮৩৯ → চার্জ ৬৭২.৫৮৫ → ৬৭২.৫৯, জমা ৪৪,১৬৬.৪১ ✓ · 3311 ৳১২,৫০০ → ১৮৭.৫০ / ১২,৩১২.৫০ ✓ ·
 *     3318 ৳৮,২৫০ (হাতে, ম্যানেজার) → ব্যাংকে নেই।
 *   বিকাশ ১.৫% — 3309 ৳৩০,০০০ → ৪৫০ / ২৯,৫৫০ ✓ · 3314 ৳২,৪৫০ → ৩৬.৭৫ / ২,৪১৩.২৫ ✓।
 *   ইসলামী QR ০% — 3312 ৳১৮,৫০০ ✓ · IBL2612110044 ৳৭০০ → আমাদের খাতায় নেই।
 *   মোট: মিলেছে ৫ = ৳১,০৮,২৮৯.০০, চার্জ ৳১,৩৪৬.৮৪, জমা ৳১,০৬,৯৪২.১৬।
 *
 * ভাঙার উপায় (প্রতিটা একটা পরীক্ষা লাল করে):
 * - চার্জে অর্ধেক-উপরে না করে কেটে দিলে — ৬৭২.৫৮ হয়, হাতের উদাহরণ আর ধর্ম লাল।
 * - এক সারি দুবার মিলতে দিলে — "এক সারি এক টাকায়" লাল।
 * - নম্বর পুরো শব্দ না দেখে অংশে মেলালে — 4829-এর পরীক্ষা লাল।
 * - হিসাব না মেলালে — অন্য হিসাবের সারির পরীক্ষা লাল।
 */
final class EachCounterSlipMeetsOneBankLineTest extends TestCase
{
    private const EBL = 11;

    private const BKASH = 12;

    private const ISLAMI = 13;

    public function test_the_sample_screens_day_matches_by_hand(): void
    {
        $ours = [
            $this->ours('3307', self::EBL, '482913', '44839', '1.5'),
            $this->ours('3311', self::EBL, '7Q2KD1', '12500', '1.5'),
            $this->ours('3318', self::EBL, 'A1B2C3', '8250', '1.5'),
            $this->ours('3309', self::BKASH, 'BK7A3XQ9LM', '30000', '1.5'),
            $this->ours('3314', self::BKASH, 'BK8C1ZZ2QP', '2450', '1.5'),
            $this->ours('3312', self::ISLAMI, 'IBL2612110001', '18500', '0'),
        ];
        $lines = [
            $this->line(1, self::EBL, 'STL 1211 · 482913', '44166.41', '2026-12-12'),
            $this->line(2, self::EBL, 'STL 1211 · 7Q2KD1', '12312.50', '2026-12-12'),
            // ⓘ ব্যাংকের চার্জের আলাদা সারি — জমা নয়, তাই "খাতায় নেই" নয়
            $this->line(3, self::EBL, 'MDR 1211', '0', '2026-12-12'),
            $this->line(4, self::BKASH, 'BK7A3XQ9LM', '29550', '2026-12-11'),
            $this->line(5, self::BKASH, 'BK8C1ZZ2QP', '2413.25', '2026-12-11'),
            $this->line(6, self::ISLAMI, 'IBL2612110001', '18500', '2026-12-11'),
            $this->line(7, self::ISLAMI, 'IBL2612110044', '700', '2026-12-11'),
        ];

        $result = SettlementMatch::match($ours, $lines);

        $this->assertSame(['3318'], $result['not_in_bank']);
        $this->assertSame([7], $result['not_in_books']);

        $byKey = array_column($result['matched'], null, 'key');
        // ⓘ সরাসরি `key` ঘর — array_keys() সংখ্যার মতো চাবি ('3307') int বানায় (Mac run settle)
        $this->assertSame(['3307', '3311', '3309', '3314', '3312'], array_column($result['matched'], 'key'));
        $this->assertSame(['44839.00', '672.59', '44166.41', true], [$byKey['3307']['gross'], $byKey['3307']['charge'], $byKey['3307']['net'], $byKey['3307']['bank_kept_charge']]);
        $this->assertSame(['187.50', '12312.50'], [$byKey['3311']['charge'], $byKey['3311']['net']]);
        $this->assertSame(['450.00', '29550.00'], [$byKey['3309']['charge'], $byKey['3309']['net']]);
        $this->assertSame(['36.75', '2413.25'], [$byKey['3314']['charge'], $byKey['3314']['net']]);
        $this->assertSame(['0.00', '18500.00', false], [$byKey['3312']['charge'], $byKey['3312']['net'], $byKey['3312']['bank_kept_charge']]);

        $sum = fn (string $field) => array_reduce($result['matched'], fn (string $s, array $p) => bcadd($s, $p[$field], 2), '0');
        $this->assertSame(['108289.00', '1346.84', '106942.16'], [$sum('gross'), $sum('charge'), $sum('net')]);
    }

    /** ⓘ ব্যাংক পুরো অঙ্ক জমা দিয়ে চার্জ আলাদা কাটলেও মেলে */
    public function test_a_bank_that_credits_the_whole_amount_also_matches(): void
    {
        $result = SettlementMatch::match(
            [$this->ours('A', self::EBL, '482913', '44839', '1.5')],
            [$this->line(1, self::EBL, '482913', '44839', '2026-12-13')],
        );

        $this->assertSame([false, '672.59'], [$result['matched'][0]['bank_kept_charge'], $result['matched'][0]['charge']]);
    }

    /** ⛔ এক সারি এক টাকাতেই — একই নম্বর আর অঙ্কের দুই স্লিপ, ব্যাংকে এক সারি → একটা "ব্যাংকে নেই" */
    public function test_one_bank_line_pays_one_slip_only(): void
    {
        $result = SettlementMatch::match(
            [$this->ours('A', self::EBL, '482913', '1000', '0'), $this->ours('B', self::EBL, '482913', '1000', '0')],
            [$this->line(1, self::EBL, '482913', '1000', '2026-12-11')],
        );

        $this->assertSame(['A'], array_column($result['matched'], 'key'));
        $this->assertSame(['B'], $result['not_in_bank']);
    }

    /** @return array<string, array{0: string, 1: int, 2: string, 3: string}> */
    public static function nearMisses(): array
    {
        return [
            'part of a longer number' => ['4829', self::EBL, '44166.41', '2026-12-12'],
            'another account' => ['482913', self::BKASH, '44166.41', '2026-12-12'],
            'one paisa off' => ['482913', self::EBL, '44166.40', '2026-12-12'],
            'before our day' => ['482913', self::EBL, '44166.41', '2026-12-10'],
            'after the window' => ['482913', self::EBL, '44166.41', '2026-12-15'],
        ];
    }

    /** ⛔ প্রায়-মিল মিল নয় */
    #[DataProvider('nearMisses')]
    public function test_a_near_miss_is_not_a_match(string $ref, int $account, string $credit, string $date): void
    {
        $result = SettlementMatch::match(
            [$this->ours('3307', self::EBL, $ref, '44839', '1.5')],
            [$this->line(1, $account, 'STL 1211 · 482913', $credit, $date)],
        );

        $this->assertSame([], $result['matched']);
        $this->assertSame(['3307'], $result['not_in_bank']);
        $this->assertSame([1], $result['not_in_books']);
    }

    /** ধর্ম: চার্জ অর্ধেক-উপরে, ০ ≤ চার্জ ≤ অঙ্ক, চার্জ + জমা = অঙ্ক, হার বাড়লে চার্জ কমে না — ২,০০০টা এলোমেলো অঙ্কে */
    public function test_the_charge_property_holds_for_random_amounts(): void
    {
        mt_srand(20261212);

        for ($i = 0; $i < 2000; $i++) {
            $paisa = mt_rand(1, 999_999_99);
            $amount = bcdiv((string) $paisa, '100', 2);
            $rateBp = mt_rand(0, 500); // ০–৫% , ০.০১%-এর ধাপে
            $rate = bcdiv((string) $rateBp, '100', 2);

            $charge = SettlementMatch::charge($amount, $rate);

            // পূর্ণসংখ্যায় হিসাব: চার্জ (পয়সা) = ⌊(পয়সা × bp + ৫,০০০) / ১০,০০০⌋ — অর্ধেক হলে উপরে
            $expected = intdiv($paisa * $rateBp + 5000, 10000);
            $this->assertSame(bcdiv((string) $expected, '100', 2), $charge, "{$amount} × {$rate}%");

            $this->assertGreaterThanOrEqual(0, bccomp($charge, '0', 2));
            $this->assertLessThanOrEqual(0, bccomp($charge, $amount, 2));
            $this->assertSame($amount, bcadd(bcsub($amount, $charge, 2), $charge, 2));
            $this->assertLessThanOrEqual(0, bccomp($charge, SettlementMatch::charge($amount, bcadd($rate, '0.01', 2)), 2));
        }
    }

    /** ধর্ম: প্রতিটা টাকা ঠিক এক দলে, প্রতিটা জমার সারি ঠিক এক দলে, আর কোনো সারি দুবার নয় — ৩০০টা এলোমেলো দিনে */
    public function test_every_slip_and_every_line_lands_in_exactly_one_group(): void
    {
        mt_srand(1211);

        for ($day = 0; $day < 300; $day++) {
            $ours = [];
            $lines = [];

            for ($i = 0; $i < mt_rand(0, 8); $i++) {
                $ref = 'R'.mt_rand(1, 6);
                $amount = (string) (mt_rand(1, 50) * 100);
                $ours[] = $this->ours("k{$i}", mt_rand(1, 2), $ref, $amount, '1.5');

                if (mt_rand(0, 2) > 0) {
                    $net = bcsub($amount, SettlementMatch::charge($amount, '1.5'), 2);
                    $lines[] = $this->line(count($lines) + 1, mt_rand(1, 2), 'STL '.$ref, mt_rand(0, 1) ? $net : $amount, '2026-12-1'.mt_rand(1, 4));
                }
            }

            $result = SettlementMatch::match($ours, $lines);

            $keys = array_merge(array_column($result['matched'], 'key'), $result['not_in_bank']);
            sort($keys);
            $all = array_column($ours, 'key');
            sort($all);
            $this->assertSame($all, $keys);

            $usedLines = array_column($result['matched'], 'line');
            $this->assertSame(count($usedLines), count(array_unique($usedLines)), 'এক সারি দুবার মিলেছে');

            $seen = array_merge($usedLines, $result['not_in_books']);
            sort($seen);
            $this->assertSame(array_column($lines, 'id'), $seen, 'একটা জমার সারি কোনো দলে নেই, বা দুই দলে');
        }
    }

    public function test_a_rate_outside_zero_to_hundred_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SettlementMatch::charge('100', '100.01');
    }

    /** @return array{key: string, account: int, ref: string, amount: string, date: string, rate: string} */
    private function ours(string $key, int $account, string $ref, string $amount, string $rate): array
    {
        return ['key' => $key, 'account' => $account, 'ref' => $ref, 'amount' => $amount, 'date' => '2026-12-11', 'rate' => $rate];
    }

    /** @return array{id: int, account: int, reference: string, description: string, credit: string, date: string} */
    private function line(int $id, int $account, string $reference, string $credit, string $date): array
    {
        return ['id' => $id, 'account' => $account, 'reference' => $reference, 'description' => '', 'credit' => $credit, 'date' => $date];
    }
}
