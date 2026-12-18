<?php

declare(strict_types=1);

namespace Tests\Unit\Beauty;

use App\Modules\Beauty\Commission\BeautyCommissionFeed;
use PHPUnit\Framework\TestCase;

/**
 * ⭐ পুরো বিলের ছাড় কমিশনের ভিত্তি থেকে বাদ — লাইনের ভ্যাটের আগের অঙ্কের অনুপাতে, শেষ লাইনে পয়সার বাকি (CO, ১৯ ডিসেম্বর ২০২৬)।
 */
final class BillDiscountIsSpreadOverTheLinesTest extends TestCase
{
    public function test_shares_follow_the_lines_and_add_up_to_the_discount(): void
    {
        $cut = BeautyCommissionFeed::spread('100', [11 => '1000.0000', 12 => '500.0000', 13 => '0']);
        $this->assertSame(['11' => '66.66', '12' => '33.3400'], array_map('strval', $cut + []));
        $this->assertSame(0, bccomp(array_reduce($cut, fn (string $s, string $v): string => bcadd($s, $v, 4), '0'), '100', 4), '⛔ ভাগের যোগ ছাড়ের সমান নয়।');
    }

    public function test_no_discount_or_no_weight_spreads_nothing(): void
    {
        $this->assertSame([], BeautyCommissionFeed::spread('0', [1 => '500']));
        $this->assertSame([], BeautyCommissionFeed::spread('50', [1 => '0']));
    }
}
