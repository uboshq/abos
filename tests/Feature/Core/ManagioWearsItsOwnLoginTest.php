<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ Managio-র লগইন (মালিক, ১৩ ডিসেম্বর ২০২৬, নমুনা ৯ ok; managio.ubosbd.com) — ABOS_LOGIN_BRAND=managio।
 *
 * দাবি: টিল জমিনের `html.mg`, Managio-র লোগো আর চার বিন্দুর ফেভিকন (কেবল কাজের সময় নড়ে — [[signin-watermarks.js]]),
 * ট্যাবে "— Managio", নিচে তিনটা সমান বাক্স (ABOS সংস্করণ · UBOS · UNIVER), কার্ডের পাদটীকা লুকানো, পাসওয়ার্ডের ঘরে
 * "পাসওয়ার্ড লিখুন", ⋮-এ চার ধাপ। ABOS আর আদির পাতায় এর কিছুই আসে না।
 */
final class ManagioWearsItsOwnLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_managio_wears_its_own_logo_icon_wall_and_three_boxes(): void
    {
        config(['abos.login_brand' => 'managio']);

        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<html[^>]*class="mg"#', $html, 'টিল জমিনের ক্লাস নেই');
        $this->assertMatchesRegularExpression('#<title>[^<]*— Managio</title>#u', $html);
        $this->assertStringContainsString('brand/managio/favicon.svg', $html);
        $this->assertStringContainsString('data-mg-favicon', $html, 'কাজের সময় নড়া ফেভিকনের চিহ্ন নেই');
        $this->assertStringNotContainsString('href="'.asset('favicon.ico').'"', $html, 'ABOS-এর favicon Managio-তে থাকবে না');
        $this->assertStringContainsString('brand/managio/managio-wordmark.png', $html);
        $this->assertStringContainsString('class="mg-tag"', $html);

        $boxes = substr($html, (int) strpos($html, 'class="mg-boxes"'));
        $this->assertSame(3, substr_count($boxes, 'class="mg-box '), 'নিচে তিনটা বাক্স চাই');
        $this->assertStringContainsString('brand/managio/ubos.png', $boxes);
        $this->assertStringContainsString('Univer Business Operating System', $boxes);
        $this->assertStringContainsString(e(__('core.brand.powered_by_slogan')), $boxes);
        $this->assertStringContainsString('data-sig-foot-narrow', $html, 'কার্ডের ভিতরের পাদটীকা লুকানোর চিহ্ন');

        $this->assertStringContainsString(e(__('auth.card.password_write')), $html);
        $this->assertSame(4, preg_match_all('#data-preset="mg[1-4]"#', $html), '⋮-এ চার ধাপ চাই');
        $this->assertStringNotContainsString('brand/adi/', $html);

        // ⭐ টিল জমিনে লোগোর চার রঙের বল আর একটাই পাওয়ার-সুইচ, মাথা লাল (মালিক, ১৪ ডিসেম্বর ২০২৬)
        $this->assertSame(4, substr_count($html, 'data-mg-ball'), 'চার রঙের চারটা বল চাই');
        $this->assertSame(1, substr_count($html, 'data-mg-switch'), 'সুইচ একটাই');
        $this->assertStringContainsString('stroke="url(#mg-switch-red)"', $html, 'সুইচের মাথা লাল');
        $this->assertStringNotContainsString('data-sig-circle', $html, 'ABOS-এর হালকা বৃত্ত Managio-তে নয়');
    }

    public function test_abos_and_adi_pages_carry_nothing_of_managio(): void
    {
        foreach (['abos', 'adi'] as $brand) {
            config(['abos.login_brand' => $brand]);
            $html = $this->get(route('login'))->assertOk()->getContent();

            $this->assertStringNotContainsString('brand/managio/', $html, $brand.'-এর পাতায় Managio-র ফাইল');
            $this->assertStringNotContainsString('mg-boxes', $html, $brand);
            $this->assertDoesNotMatchRegularExpression('#<html[^>]*class="mg"#', $html, $brand);
            $this->assertStringNotContainsString('data-preset="mg1"', $html, $brand);
            $this->assertStringNotContainsString('data-mg-ball', $html, $brand);
            $this->assertStringNotContainsString('data-mg-switch', $html, $brand);

            // ⭐ ABOS-এর নিজের পাতা রয়্যাল ব্লু, পাঁচটা রঙিন বল (মালিক, ১৪ ডিসেম্বর ২০২৬); আদির পাতা নিজের রঙেই
            $blue = str_contains($html, 'style="background: #1f47d1;"');
            $this->assertSame($brand === 'abos', $blue, $brand.': রয়্যাল ব্লু কেবল ABOS-এর');
            if ($brand === 'abos') {
                $this->assertSame(5, substr_count($html, 'data-sig-circle'), 'ABOS-এর পাতায় পাঁচটা বল');
                $this->assertStringContainsString('#9b30ff', $html, 'ডান-নিচের বল বেগুনি');
            }
        }
    }
}
