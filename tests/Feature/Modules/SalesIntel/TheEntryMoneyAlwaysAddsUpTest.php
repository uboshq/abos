<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel;

use App\Modules\SalesIntel\Services\EntryCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * এন্ট্রির টাকার সূত্র — হাতে মেলানো উদাহরণ আর সূত্রের বৈশিষ্ট্য-পরীক্ষা (property test, CLAUDE.md-এর মান-যন্ত্র #4)।
 *
 * সূত্র: amount = (qty − returned) × rate; gross = Σ qty × rate; return = Σ returned × rate; net = gross − return − discount।
 * বৈশিষ্ট্য (যেকোনো সারির জন্য সত্যি):
 *  ১. Σ সারির টাকা = gross − return  (পণ্যের রিপোর্ট আর মোট মেলে)
 *  ২. net = gross − return − discount, আর net ≥ 0
 *  ৩. ফ্রি মাল টাকা বদলায় না
 *  ৪. সারির ক্রম বদলালে মোট বদলায় না
 */
final class TheEntryMoneyAlwaysAddsUpTest extends TestCase
{
    /** নমুনা v2-এর পর্দা ২ (মালিক "ok"): 228×45 + 96×160 + 456×30 + 360×20 = ৳46,500; গেল ৳47,760, ফেরত ৳1,260 */
    public function test_the_secondary_entry_of_the_approved_sample_by_hand(): void
    {
        $r = EntryCalculator::byProduct([
            ['qty' => 240, 'qty_returned' => 12, 'qty_free' => 12, 'rate' => '45'],
            ['qty' => 96, 'qty_returned' => 0, 'rate' => '160'],
            ['qty' => 480, 'qty_returned' => 24, 'rate' => '30'],
            ['qty' => 360, 'qty_returned' => 0, 'rate' => '20'],
        ]);

        $this->assertSame(['10260.0000', '15360.0000', '13680.0000', '7200.0000'], $r['lines']);
        $this->assertSame('47760.0000', $r['gross']);
        $this->assertSame('1260.0000', $r['return']);
        $this->assertSame('46500.0000', $r['net']);
    }

    /** নমুনা v2-এর পর্দা ৩: 1,200×38 + 360×136 + 960×25.50 = ৳1,19,040; ছাড় 2% = ৳2,380.80; নিট ৳1,16,659.20 */
    public function test_the_primary_entry_of_the_approved_sample_by_hand_both_ways(): void
    {
        $byProduct = EntryCalculator::byProduct([
            ['qty' => 1200, 'qty_free' => 48, 'rate' => '38'],
            ['qty' => 360, 'rate' => '136'],
            ['qty' => 960, 'rate' => '25.50'],
        ], '2380.80');
        $byValue = EntryCalculator::byValue('119040', '0', '2380.80');

        $this->assertSame('119040.0000', $byProduct['gross']);
        $this->assertSame('116659.2000', $byProduct['net']);
        $this->assertSame($byProduct['net'], $byValue['net'], '⛔ একই ইনভয়েস দুই পথে দুই নিট');
    }

    /** @return iterable<string, array{0: int}> */
    public static function seeds(): iterable
    {
        foreach (range(1, 200) as $seed) {
            yield "seed {$seed}" => [$seed];
        }
    }

    #[DataProvider('seeds')]
    public function test_the_formula_holds_for_any_lines(int $seed): void
    {
        mt_srand($seed);
        $lines = [];
        foreach (range(1, mt_rand(1, 12)) as $_) {
            $qty = mt_rand(0, 500000) / 1000;
            $lines[] = [
                'qty' => (string) $qty,
                'qty_returned' => (string) (mt_rand(0, (int) ($qty * 1000)) / 1000),
                'qty_free' => (string) (mt_rand(0, 50000) / 1000),
                'rate' => (string) (mt_rand(1, 2_000_000) / 100),
            ];
        }

        $base = EntryCalculator::byProduct($lines);
        $afterReturn = bcsub($base['gross'], $base['return'], 4);
        $discount = bcdiv(bcmul($afterReturn, (string) mt_rand(0, 100), 4), '100', 4);
        $r = EntryCalculator::byProduct($lines, $discount);

        $sum = array_reduce($r['lines'], fn (string $c, string $a) => bcadd($c, $a, 4), '0');
        $this->assertSame(bcadd($afterReturn, '0', 4), $sum, "⛔ seed {$seed}: সারির যোগফল ≠ gross − return");
        $this->assertSame(bcsub($afterReturn, $r['discount'], 4), $r['net'], "⛔ seed {$seed}: net ≠ gross − return − discount");
        $this->assertGreaterThanOrEqual(0, bccomp($r['net'], '0', 4), "⛔ seed {$seed}: নিট ঋণাত্মক");

        $noFree = array_map(fn (array $l) => array_replace($l, ['qty_free' => '0']), $lines);
        $this->assertSame($r['net'], EntryCalculator::byProduct($noFree, $discount)['net'], "⛔ seed {$seed}: ফ্রি মাল টাকা বদলাল");

        $this->assertSame($r['net'], EntryCalculator::byProduct(array_reverse($lines), $discount)['net'], "⛔ seed {$seed}: সারির ক্রমে মোট বদলাল");
    }

    /** @return iterable<string, array{0: callable}> */
    public static function impossible(): iterable
    {
        yield 'returned more than went' => [fn () => EntryCalculator::byProduct([['qty' => 10, 'qty_returned' => 11, 'rate' => 5]])];
        yield 'negative quantity' => [fn () => EntryCalculator::byProduct([['qty' => -1, 'rate' => 5]])];
        yield 'negative rate' => [fn () => EntryCalculator::byProduct([['qty' => 1, 'rate' => -5]])];
        yield 'no lines' => [fn () => EntryCalculator::byProduct([])];
        yield 'discount above net' => [fn () => EntryCalculator::byValue('100', '20', '81')];
        yield 'return above gross' => [fn () => EntryCalculator::byValue('100', '101')];
        yield 'not a number' => [fn () => EntryCalculator::byValue('১০০')];
    }

    #[DataProvider('impossible')]
    public function test_an_impossible_entry_is_refused(callable $make): void
    {
        $this->expectException(InvalidArgumentException::class);
        $make();
    }
}
