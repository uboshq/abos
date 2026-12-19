<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Support\LabelText;
use PHPUnit\Framework\TestCase;

/**
 * ⛔ MRG, ২০ ডিসেম্বর ২০২৬ (মালিকের ছাপা ছবি): QR স্টিকারের সরু ঘরে "MR. GADGET CITY" দুই লাইনে ভেঙেছিল। এখন দোকানের নাম এক লাইনে —
 *   মাপ নিজে ছোট হয় (নকশার মাপ সবচেয়ে বড়, ৫pt সবচেয়ে ছোট), তারপর অক্ষরের ফাঁক, তারপর শেষ থেকে ছাঁটা। চওড়াগুলো HindSiliguri Bold-এর
 *   আসল মাপ — mPDF-এর `GetStringWidth`-এ "MR. GADGET CITY" ১০pt-এ ২৯.০৮mm।
 */
final class AShopNameStaysOnOneLineOfTheStickerTest extends TestCase
{
    /** ⓘ ৩৮×২৫ QR স্টিকারের ডানের লেখার ঘর: ৩৬ − QR ১৫.১২ − ১ − ১ (বাঁয়ের ফাঁক) */
    private const QR_TEXT_WIDTH = 18.88;

    public function test_the_width_matches_what_mpdf_measures(): void
    {
        $this->assertEqualsWithDelta(29.08, LabelText::width('MR. GADGET CITY', 10), 0.01);
        $this->assertEqualsWithDelta(29.08 * 0.8 + 14 * 0.2, LabelText::width('MR. GADGET CITY', 8, 0.2), 0.01, 'অক্ষরের ফাঁক প্রতিটা ফাঁকে একবার');
        $this->assertSame(0.0, LabelText::width('', 8));
    }

    public function test_a_name_that_fits_keeps_the_approved_size(): void
    {
        $this->assertSame(['pt' => 8.0, 'spacing' => 0.2, 'text' => 'MR. GADGET CITY'], LabelText::fit('MR. GADGET CITY', 34.2, 8.0));
    }

    public function test_the_qr_sticker_shrinks_the_name_onto_one_line(): void
    {
        $fit = LabelText::fit('MR. GADGET CITY', self::QR_TEXT_WIDTH, 8.0);

        $this->assertSame('MR. GADGET CITY', $fit['text'], 'কিছু ছাঁটা নয়');
        $this->assertSame(5.5, $fit['pt']);
        $this->assertLessThanOrEqual(self::QR_TEXT_WIDTH, LabelText::width($fit['text'], $fit['pt'], $fit['spacing']));
    }

    public function test_a_very_long_name_stops_at_5pt_tightens_then_cuts(): void
    {
        $fit = LabelText::fit('THE BIG MOBILE AND GADGET SUPERSTORE', self::QR_TEXT_WIDTH, 8.0);

        $this->assertSame(5.0, $fit['pt'], '৫pt-এর নিচে নয়');
        $this->assertSame(-0.1, $fit['spacing'], 'অক্ষর গায়ে লাগার আগে থামে');
        $this->assertStringStartsWith('THE BIG MOBILE', $fit['text']);
        $this->assertLessThanOrEqual(self::QR_TEXT_WIDTH, LabelText::width($fit['text'], $fit['pt'], $fit['spacing']));
    }

    public function test_bengali_letters_are_measured_too(): void
    {
        $fit = LabelText::fit('মিস্টার গ্যাজেট সিটি লিমিটেড', self::QR_TEXT_WIDTH, 8.0);

        $this->assertLessThanOrEqual(self::QR_TEXT_WIDTH, LabelText::width($fit['text'], $fit['pt'], $fit['spacing']));
    }
}
