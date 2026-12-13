<?php

declare(strict_types=1);

namespace Tests\Unit\Core\Dashboard;

use App\Core\Dashboard\Viz\Svg;
use PHPUnit\Framework\TestCase;

/**
 * আড়াআড়ি দাগের নাম নিজের ঘরে ধরে — বাঁয়ে কাটা পড়ে না।
 *
 * ⓘ check3 (১৩ ডিসেম্বর ২০২৬, dash-accounts): "সবচেয়ে বেশি বকেয়া যাদের" কার্ডে "QA সীমা দোকান ৩…" নামের প্রথম অক্ষর ছবির
 *   বাইরে চলে গিয়ে "ꞏA সীমা…" দেখাচ্ছিল — নাম ডান-প্রান্তে বাঁধা (x=130), আর 16 অক্ষর সেই 130 এককে ধরে না।
 */
final class ABarsNameFitsItsRoomTest extends TestCase
{
    public function test_a_long_name_is_cut_with_an_ellipsis(): void
    {
        $this->assertSame('QA সীমা দোকান…', Svg::fitLabel('QA সীমা দোকান ৩০০০ · QA'));
        // ⓘ ইংরেজি সরু — বাংলার চেয়ে বেশি অক্ষর ধরে: 13টা আর "…"
        $this->assertSame('abcdefghijklm…', Svg::fitLabel('abcdefghijklmnopqrstuvwxyz'));
    }

    public function test_a_bengali_name_is_cut_sooner_than_an_english_one(): void
    {
        // ⓘ যে নাম ছবিতে কাটা পড়েছিল (16 কোড-পয়েন্ট, 12টা চোখে-দেখা অক্ষর) — এখন ঘরের ভেতরে
        $this->assertSame('QA সীমা দোকান…', Svg::fitLabel('QA সীমা দোকান ৩…'));
        $this->assertSame('রহিম শাহ · H…', Svg::fitLabel('রহিম শাহ · Head Office'));
    }

    public function test_a_short_name_stays_as_it_is(): void
    {
        $this->assertSame('রহিম স্টোর', Svg::fitLabel('রহিম স্টোর'));
        $this->assertSame('abcdefghijklm', Svg::fitLabel('abcdefghijklm'));
    }

    public function test_the_drawn_bar_carries_the_cut_name(): void
    {
        $svg = (string) Svg::render('hbars', ['v' => ['8125.5', '175'], 'l' => ['রহিম স্টোর', 'QA সীমা দোকান ৩০০০ · QA'], 'top' => ['8,125.5', '175.00']]);

        $this->assertStringContainsString('QA সীমা দোকান…', $svg);
        $this->assertStringNotContainsString('৩০০০ · QA', $svg);
    }
}
