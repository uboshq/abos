<?php

declare(strict_types=1);

namespace Tests\Unit\Sales;

use App\Modules\Sales\Support\EmiCharge;
use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;

/**
 * ⭐ EMI-র চার্জের সূত্র যেকোনো অঙ্ক আর হারে (property test, eris — মান-যাচাইয়ের যন্ত্র ৪; ১২ ডিসেম্বর ২০২৬)।
 *
 *   · চার্জ + ব্যাংকের ভাগ = অঙ্ক, পয়সায় পয়সায় (দুইটা আলাদা গোল নয়);
 *   · চার্জ ঠিক দুই ঘর, আর অঙ্ক × হার ÷ ১০০ থেকে আধা পয়সার বেশি দূরে নয়;
 *   · চার্জ কখনো ঋণাত্মক নয়, অঙ্কের বেশি নয়; ০% = চার্জ ০; হার বাড়লে চার্জ কমে না।
 * ⛔ ডেটাবেস নয় — খাঁটি PHPUnit, তাই Infection দ্রুত চলে।
 */
final class TheEmiChargeAndTheBankShareAddUpTest extends TestCase
{
    use TestTrait;

    private static function amount(int $whole, int $paisa): string
    {
        return $whole.'.'.str_pad((string) $paisa, 2, '0', STR_PAD_LEFT);
    }

    /** ⓘ হার ০.০০০০% থেকে ১০০.০০০০%, চার ঘর পর্যন্ত */
    private static function rate(int $basis): string
    {
        return bcdiv((string) $basis, '10000', 4);
    }

    /** ⭐ সমন্বয়কারীর হাতে মেলানো: ৳44,839 × 4.5% → ৳2,017.76, ব্যাংকে ৳42,821.24 */
    public function test_the_hand_case(): void
    {
        $this->assertSame('2017.76', EmiCharge::charge('44839', '4.5'));
        $this->assertSame('42821.24', EmiCharge::net('44839', '4.5'));
        $this->assertSame('2017.76', EmiCharge::charge('44839.0000', '4.5000'), 'খাতার চার-ঘরের রূপেও একই।');
    }

    /** ⓘ ঠিক আধা পয়সা উপরে যায়, তার নিচে নিচে */
    public function test_half_a_paisa_goes_up_and_less_goes_down(): void
    {
        $this->assertSame('0.01', EmiCharge::charge('1', '0.5'), '0.005 → 0.01');
        $this->assertSame('0.00', EmiCharge::charge('1', '0.4999'), '0.004999 → 0.00');
        $this->assertSame('0.00', EmiCharge::charge('44839', '0'), '০% — চার্জ নেই।');
        $this->assertSame('44839.00', EmiCharge::net('44839', '0'));
        $this->assertSame('100.00', EmiCharge::charge('100', '100'), '১০০% — পুরোটাই চার্জ।');
        $this->assertSame('0.00', EmiCharge::net('100', '100'));
    }

    public function test_charge_and_bank_share_always_make_the_amount(): void
    {
        $this->forAll(Generators::choose(0, 50_000_000), Generators::choose(0, 99), Generators::choose(0, 1_000_000))
            ->then(function (int $whole, int $paisa, int $basis) {
                $amount = self::amount($whole, $paisa);
                $rate = self::rate($basis);
                $charge = EmiCharge::charge($amount, $rate);
                $net = EmiCharge::net($amount, $rate);

                $this->assertSame(0, bccomp(bcadd($charge, $net, 2), $amount, 2), "⛔ {$amount} @ {$rate}%: {$charge} + {$net} ≠ অঙ্ক।");
                $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $charge, "⛔ {$amount} @ {$rate}%: চার্জ {$charge} দুই ঘর নয় বা ঋণাত্মক।");
                $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $net, "⛔ {$amount} @ {$rate}%: ব্যাংকের ভাগ {$net} দুই ঘর নয় বা ঋণাত্মক।");

                $exact = bcdiv(bcmul($amount, $rate, 8), '100', 8);
                $this->assertLessThanOrEqual(0, bccomp(ltrim(bcsub($charge, $exact, 8), '-'), '0.005', 8),
                    "⛔ {$amount} @ {$rate}%: {$charge} আসল {$exact} থেকে আধা পয়সার বেশি দূরে।");
                $this->assertLessThanOrEqual(0, bccomp($charge, $amount, 2), "⛔ {$amount} @ {$rate}%: চার্জ অঙ্কের বেশি।");
            });
    }

    public function test_a_higher_rate_never_charges_less(): void
    {
        $this->forAll(Generators::choose(0, 50_000_000), Generators::choose(0, 999_999), Generators::choose(1, 1000))
            ->then(function (int $whole, int $basis, int $more) {
                $amount = (string) $whole;
                $low = EmiCharge::charge($amount, self::rate($basis));
                $high = EmiCharge::charge($amount, self::rate(min($basis + $more, 1_000_000)));

                $this->assertGreaterThanOrEqual(0, bccomp($high, $low, 2), "⛔ {$amount}: বেশি হারে কম চার্জ ({$high} < {$low})।");
            });
    }
}
