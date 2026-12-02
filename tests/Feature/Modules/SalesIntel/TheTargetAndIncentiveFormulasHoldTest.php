<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Modules\SalesIntel\Services\IncentiveCalculator;
use App\Modules\SalesIntel\Services\TargetPace;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * লক্ষ্য আর ইনসেনটিভের সূত্র — নমুনা v3-এর হাতে মেলানো উদাহরণ, আর সূত্রের বৈশিষ্ট্য-পরীক্ষা (property test, CLAUDE.md-এর মান-যন্ত্র #4)।
 *
 * বৈশিষ্ট্য (যেকোনো সংখ্যার জন্য সত্যি):
 *  ১. মাস শেষে × পেরোনো দিন = এ পর্যন্ত × মাসের দিন (গোলের ভিতরে); শেষ দিনে মাস শেষে = এ পর্যন্ত
 *  ২. গুচ্ছ × মাপ ≤ পরিমাণ < (গুচ্ছ + ১) × মাপ — কেবল পূর্ণ গুচ্ছ; পাওনা = গুচ্ছ × হার
 *  ৩. পাওনা কখনো সীমার বেশি নয়; সীমার নিচে হলে যা হল তাই
 *  ৪. ধাপের নিয়মে অর্জন বাড়লে পাওনা কখনো কমে না, আর ধাপের ক্রম বদলালে ফল বদলায় না
 */
final class TheTargetAndIncentiveFormulasHoldTest extends TestCase
{
    /** নমুনা v3 পর্দা ১০: ৳1,16,659.20 এ পর্যন্ত (১ ডিসেম্বর), ৩১ দিনের মাস → ৳36,16,435.20; লক্ষ্য ৳25,00,000 → 4.7% */
    public function test_the_target_rows_of_the_approved_sample_by_hand(): void
    {
        $this->assertSame('3616435.2000', TargetPace::monthEnd('116659.20', 1, 31));
        $this->assertSame('4.6663', TargetPace::achievement('116659.20', '2500000'));
        $this->assertSame('1441500.0000', TargetPace::monthEnd('46500', 1, 31));
        $this->assertSame('3.8750', TargetPace::achievement('46500', '1200000'));
        $this->assertNull(TargetPace::achievement('100', '0'), '⛔ শূন্য লক্ষ্যে অর্জন বানানো হল');
    }

    /** নমুনা v3 পর্দা ১১: 2,280 পিস, প্রতি ১০০-তে ৳200, সীমা ৳10,000 → 22 গুচ্ছ, ৳4,400; ধাপ ১০০%=৳5,000, ১২০%=৳8,000 */
    public function test_the_incentive_example_of_the_approved_sample_by_hand(): void
    {
        $r = IncentiveCalculator::perGroup(2280, 100, 200, 10000);
        $this->assertSame('22', $r['groups']);
        $this->assertSame('4400.0000', $r['paid']);
        $this->assertFalse($r['capped']);

        $steps = [[100, 5000], [120, 8000]];
        $this->assertSame('0.0000', IncentiveCalculator::byTargetSteps('99.99', $steps, 8000)['paid']);
        $this->assertSame('5000.0000', IncentiveCalculator::byTargetSteps('110', $steps, 8000)['paid']);
        $this->assertSame('8000.0000', IncentiveCalculator::byTargetSteps('120', $steps, 8000)['paid']);
        $this->assertSame('8000.0000', IncentiveCalculator::byTargetSteps('180', $steps, 8000)['paid']);
    }

    public function test_the_cap_stops_the_payout_and_says_so(): void
    {
        $r = IncentiveCalculator::perGroup(9999, 100, 200, 10000);
        $this->assertSame('99', $r['groups']);
        $this->assertSame('19800.0000', $r['earned']);
        $this->assertSame('10000.0000', $r['paid']);
        $this->assertTrue($r['capped']);
    }

    public function test_impossible_numbers_are_refused(): void
    {
        foreach ([
            fn () => IncentiveCalculator::perGroup(10, 0, 5),
            fn () => IncentiveCalculator::perGroup(-1, 10, 5),
            fn () => TargetPace::monthEnd('10', 0, 31),
            fn () => TargetPace::monthEnd('10', 32, 31),
            fn () => TargetPace::achievement('-5', '100'),
        ] as $i => $call) {
            try {
                $call();
                $this->fail("⛔ অসম্ভব সংখ্যা #{$i} মেনে নেওয়া হল");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** @return iterable<string, array{0: int}> */
    public static function seeds(): iterable
    {
        foreach (range(1, 200) as $seed) {
            yield "seed {$seed}" => [$seed];
        }
    }

    #[DataProvider('seeds')]
    public function test_the_pace_turns_back_into_the_sales_so_far(int $seed): void
    {
        mt_srand($seed);
        $days = [28, 29, 30, 31][mt_rand(0, 3)];
        $passed = mt_rand(1, $days);
        $soFar = mt_rand(0, 50_000_000).'.'.str_pad((string) mt_rand(0, 9999), 4, '0', STR_PAD_LEFT);

        $end = TargetPace::monthEnd($soFar, $passed, $days);
        $back = bcdiv(bcmul($end, (string) $passed, 4), (string) $days, 4);

        // ⓘ ৪ দশমিকে একবার ভাগ — ফেরার পথে পার্থক্য সর্বোচ্চ ০.০০০১ × মাসের দিন
        $this->assertLessThanOrEqual(0, bccomp(ltrim(bcsub($back, $soFar, 4), '-'), bcmul('0.0001', (string) $days, 4), 4), "seed {$seed}");
        if ($passed === $days) {
            $this->assertSame(bcadd($soFar, '0', 4), $end, "⛔ শেষ দিনে মাস শেষে ≠ এ পর্যন্ত (seed {$seed})");
        }
        $this->assertGreaterThanOrEqual(0, bccomp($end, $soFar, 4), "⛔ মাস শেষের অনুমান এ পর্যন্তর চেয়ে কম (seed {$seed})");
    }

    #[DataProvider('seeds')]
    public function test_only_whole_groups_are_paid_and_never_above_the_cap(int $seed): void
    {
        mt_srand($seed);
        $qty = (string) mt_rand(0, 100_000);
        $size = (string) mt_rand(1, 500);
        $rate = mt_rand(0, 50_000).'.'.str_pad((string) mt_rand(0, 99), 2, '0', STR_PAD_LEFT);
        $cap = mt_rand(0, 1) === 1 ? (string) mt_rand(0, 1_000_000) : null;

        $r = IncentiveCalculator::perGroup($qty, $size, $rate, $cap);

        $this->assertLessThanOrEqual(0, bccomp(bcmul($r['groups'], $size, 4), $qty, 4), "⛔ ভগ্নাংশ গুচ্ছ (seed {$seed})");
        $this->assertSame(1, bccomp(bcmul(bcadd($r['groups'], '1', 0), $size, 4), $qty, 4), "⛔ একটা পূর্ণ গুচ্ছ বাদ পড়ল (seed {$seed})");
        $this->assertSame(bcmul($r['groups'], $rate, 4), $r['earned']);
        if ($cap !== null) {
            $this->assertLessThanOrEqual(0, bccomp($r['paid'], $cap, 4), "⛔ সীমার বেশি (seed {$seed})");
        }
        $this->assertSame($r['capped'] ? ($cap === null ? 'x' : bcadd($cap, '0', 4)) : $r['earned'], $r['paid']);
    }

    #[DataProvider('seeds')]
    public function test_more_pieces_never_pay_less(int $seed): void
    {
        mt_srand($seed);
        $size = (string) mt_rand(1, 500);
        $rate = (string) mt_rand(0, 5_000);
        $cap = mt_rand(0, 1) === 1 ? (string) mt_rand(0, 200_000) : null;
        $low = mt_rand(0, 50_000);
        $high = $low + mt_rand(0, 50_000);

        $this->assertLessThanOrEqual(0, bccomp(
            IncentiveCalculator::perGroup($low, $size, $rate, $cap)['paid'],
            IncentiveCalculator::perGroup($high, $size, $rate, $cap)['paid'], 4), "⛔ বেশি বিক্রিতে কম ইনসেনটিভ (seed {$seed})");
    }

    #[DataProvider('seeds')]
    public function test_more_achievement_never_pays_less_and_step_order_does_not_matter(int $seed): void
    {
        mt_srand($seed);
        $steps = [];
        foreach (range(1, mt_rand(1, 5)) as $i) {
            $steps[] = [mt_rand(50, 200), mt_rand(0, 20_000)];
        }
        // ⓘ ধাপের টাকা ধাপের সাথে বাড়ে — নিয়মের ফর্ম এভাবেই নেয়; বৈশিষ্ট্যটা সেই নিয়মের উপর
        usort($steps, fn ($a, $b) => $a[0] <=> $b[0]);
        $sorted = $steps;
        foreach ($sorted as $i => $s) {
            $sorted[$i][1] = $i === 0 ? $s[1] : max($s[1], $sorted[$i - 1][1]);
        }
        $shuffled = $sorted;
        shuffle($shuffled);

        $low = mt_rand(0, 250);
        $high = $low + mt_rand(0, 100);

        $a = IncentiveCalculator::byTargetSteps($low, $sorted)['paid'];
        $b = IncentiveCalculator::byTargetSteps($high, $sorted)['paid'];
        $this->assertLessThanOrEqual(0, bccomp($a, $b, 4), "⛔ বেশি অর্জনে কম টাকা (seed {$seed})");
        $this->assertSame($b, IncentiveCalculator::byTargetSteps($high, $shuffled)['paid'], "⛔ ধাপের ক্রমে ফল বদলাল (seed {$seed})");
    }
}
