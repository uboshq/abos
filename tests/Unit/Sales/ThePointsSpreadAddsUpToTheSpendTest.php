<?php

declare(strict_types=1);

namespace Tests\Unit\Sales;

use App\Core\Contracts\CounterGiftCards;
use App\Core\Services\NoCounterGiftCards;
use App\Core\Services\NoSalesOffers;
use App\Modules\Sales\Services\CounterOffers;
use Eris\Generators;
use Eris\TestTrait;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

/**
 * ⭐ পয়েন্টের টাকা সারিগুলোতে ভাগ ([[CounterOffers::spreadPoints()]]) — যোগফল সবসময় ঠিক খরচের টাকা, কোনো ভাগ ঋণাত্মক নয়,
 * আর কোনো সারি তার দামের (হাতের ছাড় বাদে) বেশি পায় না।
 *
 * হাতে মেলানো: ৳100 তিন সমান সারিতে (প্রতিটা 1 × 50) → 33.3333 + 33.3333 + 33.3334 = 100 (বাকি ভগ্নাংশ পেছনের সারিতে)।
 */
final class ThePointsSpreadAddsUpToTheSpendTest extends TestCase
{
    use TestTrait;

    /**
     * ⓘ spreadPoints() গিফট-কার্ডের সারি চেনে কন্টেইনার থেকে ([[CounterGiftCards]]) — এখানে Laravel চালু নেই, তাই Pos-বন্ধের
     *   বাস্তবায়ন (কোনো সারিই কার্ড নয়): ভাগের অঙ্কটাই এই পরীক্ষার বিষয়, কার্ড নয়।
     */
    protected function setUp(): void
    {
        parent::setUp();
        Container::getInstance()->bind(CounterGiftCards::class, NoCounterGiftCards::class);
    }

    protected function tearDown(): void
    {
        Container::getInstance()->offsetUnset(CounterGiftCards::class);
        parent::tearDown();
    }

    public function test_the_hand_worked_three_way_split(): void
    {
        $lines = array_fill(0, 3, ['qty' => '1', 'rate' => '50', 'discount' => '0']);
        $shares = array_column($this->spread('100', $lines), 'points_share');

        $this->assertSame(['33.3333', '33.3333', '33.3334'], $shares);
    }

    public function test_a_hand_discount_takes_its_line_out_of_the_weight(): void
    {
        // ⓘ 2 × 150 = 300 − ছাড় 100 = ওজন 200; 1 × 200 = ওজন 200 → ৳40 সমান: 20 + 20
        $shares = array_column($this->spread('40', [
            ['qty' => '2', 'rate' => '150', 'discount' => '100'],
            ['qty' => '1', 'rate' => '200', 'discount' => '0'],
        ]), 'points_share');

        $this->assertSame(['20.0000', '20.0000'], $shares);
    }

    /**
     * ⓘ বাকি ভগ্নাংশ যখন শেষ সারিতে পুরো ধরে না (Infection q10b-এর ১১টা বেঁচে থাকা mutant, CounterOffers.php:334–337; ১১ ডিসেম্বর)।
     * হাতে মেলানো — ৳40.85 তিন সারিতে, দাম 17.14 + 23.72 + 0.02 = 40.88:
     *   অনুপাতে নিচের দিকে কাটা: 17.1274 · 23.7025 · 0.0199 = 40.8498 → বাকি 0.0002;
     *   শেষ সারির জায়গা কেবল 0.02 − 0.0199 = 0.0001 → সে পায় 0.0001 (0.0200), বাকি 0.0001 মাঝের সারিতে (23.7026)।
     * ⓘ যে ৬টা বেঁচে আছে সেগুলো সমতুল্য (দশমিকের ঘর ৪→৫, `>`→`>=`, `bccomp`→`<=>`, শেষ বিয়োগ float): ২ লাখ এলোমেলো বিলে একবারও ফল বদলায়নি।
     */
    public function test_the_remainder_moves_on_when_the_last_line_has_no_room_for_all_of_it(): void
    {
        $shares = array_column($this->spread('40.85', [
            ['qty' => '1', 'rate' => '17.14', 'discount' => '0'],
            ['qty' => '1', 'rate' => '23.72', 'discount' => '0'],
            ['qty' => '1', 'rate' => '0.02', 'discount' => '0'],
        ]), 'points_share');

        $this->assertSame(['17.1274', '23.7026', '0.0200'], $shares);
    }

    public function test_any_spend_within_the_bill_adds_up_exactly_and_no_line_goes_below_zero(): void
    {
        $this->forAll(
            Generators::seq(Generators::tuple(Generators::choose(1, 50), Generators::choose(1, 100000), Generators::choose(0, 100))),
            Generators::choose(1, 100),
        )->then(function (array $rows, int $percent): void {
            if ($rows === []) {
                return;
            }

            $lines = [];
            $total = '0';

            foreach ($rows as [$qty, $paisa, $discountPercent]) {
                $rate = bcdiv((string) $paisa, '100', 2);
                $value = bcmul((string) $qty, $rate, 4);
                // ⓘ হাতের ছাড় সারির 0–99% — সারির দাম শূন্যের উপরে থাকে
                $discount = bcdiv(bcmul($value, (string) min($discountPercent, 99), 4), '100', 2);
                $lines[] = ['qty' => (string) $qty, 'rate' => $rate, 'discount' => $discount];
                $total = bcadd($total, bcsub($value, $discount, 4), 4);
            }

            $spend = bcdiv(bcmul($total, (string) $percent, 4), '100', 2);

            if (bccomp($spend, '0', 4) <= 0) {
                return;
            }

            $out = $this->spread($spend, $lines);
            $sum = '0';

            foreach ($out as $k => $line) {
                $share = (string) $line['points_share'];
                $room = bcsub(bcmul($lines[$k]['qty'], $lines[$k]['rate'], 4), $lines[$k]['discount'], 4);

                $this->assertGreaterThanOrEqual(0, bccomp($share, '0', 4), "ঋণাত্মক ভাগ: {$share}");
                $this->assertLessThanOrEqual(0, bccomp($share, $room, 4), "সারির দামের বেশি: {$share} > {$room}");
                $sum = bcadd($sum, $share, 4);
            }

            $this->assertSame(0, bccomp($sum, $spend, 4), "যোগফল {$sum} ≠ খরচ {$spend}");
        });
    }

    /**
     * @param  list<array<string, string>>  $lines
     * @return list<array<string, mixed>>
     */
    private function spread(string $worth, array $lines): array
    {
        return (new CounterOffers(new NoSalesOffers))->spreadPoints($worth, $lines);
    }
}
