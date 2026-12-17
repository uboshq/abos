<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Sales\Http\Controllers\PosController;
use PHPUnit\Framework\TestCase;

/**
 * ⭐ কোম্পানির বিলে কোম্পানির ভাগ = মোট − বিলে যা শোধ হল (টাকা + পুরনো ফোন + গিফট কার্ড) — [[PosController::companyShare()]]।
 * ⛔ আগে কেবল টাকা বাদ যেত: গিফট কার্ড বা পুরনো ফোনে শোধ হওয়া অংশও কোম্পানির ঘাড়ে উঠত (Apollo রিভিউ, ১৮ ডিসেম্বর ২০২৬)।
 */
final class ACompanyShareCountsGiftCardAndTradeInTest extends TestCase
{
    public function test_cash_only_leaves_the_rest_to_the_company(): void
    {
        $this->assertSame('1500.0000', PosController::companyShare('2000.0000', ['paid' => '500']));
        $this->assertSame('2000.0000', PosController::companyShare('2000.0000', ['paid' => '0']));
    }

    public function test_a_gift_card_and_a_trade_in_are_paid_too(): void
    {
        $this->assertSame('1000.0000', PosController::companyShare('2000.0000', ['paid' => '500', 'gift_card' => ['code' => 'GC-1', 'amount' => '500']]));
        $this->assertSame('300.0000', PosController::companyShare('2000.0000', ['paid' => '500', 'gift_card' => ['code' => 'GC-1', 'amount' => '200'], 'trade_in' => ['price' => '1000']]));
    }

    public function test_an_empty_gift_code_counts_nothing_and_change_owed_means_no_share(): void
    {
        $this->assertSame('1500.0000', PosController::companyShare('2000.0000', ['paid' => '500', 'gift_card' => ['code' => '', 'amount' => '900']]));
        $this->assertSame('0', PosController::companyShare('2000.0000', ['paid' => '2500']));
    }
}
