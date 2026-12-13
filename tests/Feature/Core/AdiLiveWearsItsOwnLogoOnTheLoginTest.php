<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ আদি কর্পোরেশনের লাইভে লগইন পাতা নিজের লোগো পরে — মালিক, ১১ ডিসেম্বর ২০২৬ (নমুনা ok):
 * "শুধু আদি কর্পোরেশনের জন্য আদি কর্পোরেশনের লোগোটা … বাকি কোথাও ABOS-এর লোগো সরবে না।"
 *
 *   abos (ডিফল্ট; ডেমো, অন্য গ্রাহক) — জীবন্ত ABOS লোগো, পুরনো favicon, কোণের বাক্স নেই: হুবহু আগের মতো
 *   adi  (কেবল লাইভের .env) — Adi Corporation লোগো (কালো দেয়ালে সাদা রূপ), চার-ফোঁটার favicon,
 *        চওড়া পর্দার জন্য দুই কোণের পাদটীকা; কার্ডের ভিতরের পাদটীকাও থাকে (ছোট পর্দায় সেটাই দেখা যায়)
 *   অচেনা মান — abos ধরা হয়, ভুল বানানে লাইভ ভেঙে যায় না
 */
final class AdiLiveWearsItsOwnLogoOnTheLoginTest extends TestCase
{
    use RefreshDatabase;

    private function loginPage(): TestResponse
    {
        return $this->get(route('login'))->assertOk();
    }

    public function test_abos_is_the_default_and_wears_the_three_bottom_boxes(): void
    {
        $html = $this->loginPage()->getContent();

        $this->assertSame('abos', config('abos.login_brand'));
        $this->assertStringContainsString('abos-live', $html, 'ABOS-এর জীবন্ত লোগো থাকতে হবে');
        $this->assertStringNotContainsString('brand/adi/', $html, 'ABOS-এর পাতায় আদির কোনো ফাইল আসবে না');
        // ⭐ ABOS রয়্যাল ব্লু (মালিক, ১৪ ডিসেম্বর ২০২৬, নমুনা "১-ABOS-ডেমো-রয়্যাল-ব্লু"): আদির মতোই নিচে তিন কাচের বাক্স —
        //    চওড়া পর্দায় কোণে, ছোট পর্দায় কার্ডের ভিতরের পাদটীকা; তাই সংস্করণ-লাইন দুইবার, দেখা যায় একটাই
        $this->assertStringContainsString('data-sig-corners', $html);
        $this->assertStringContainsString('data-sig-foot-narrow', $html);
        $this->assertSame(2, substr_count($html, 'data-release-line'), 'কার্ডে একবার (ছোট পর্দা), কোণে একবার (চওড়া পর্দা)');
        $this->assertStringContainsString('A product of', $html, 'মাঝের বাক্স — A product of UBOS');
        $this->assertMatchesRegularExpression('#<link rel="icon" href="[^"]*/favicon\.ico"#', $html);
    }

    public function test_adi_shows_the_adi_corporation_logo_icon_and_corner_footers(): void
    {
        config(['abos.login_brand' => 'adi']);

        $html = $this->loginPage()->getContent();

        $this->assertStringContainsString('brand/adi/adi-corporation.svg', $html);
        $this->assertStringContainsString('alt="Adi Corporation"', $html);
        $this->assertStringContainsString('brand/adi/adi-corporation-white.svg', $html, 'কালো দেয়ালের সাদা রূপ');
        $this->assertStringContainsString('brand/adi/favicon.ico', $html);
        $this->assertStringContainsString('brand/adi/apple-touch-icon.png', $html);
        $this->assertStringNotContainsString('href="'.asset('favicon.ico').'"', $html, 'ABOS-এর favicon আদিতে থাকবে না');

        // ⓘ কার্ডের লোগোর জায়গায় আর ABOS-এর জীবন্ত লোগো নেই (সেটা এখন কেবল বাঁ কোণে আর লোড-পর্দায়)
        $card = substr($html, 0, (int) strpos($html, 'data-sig-corners'));
        $this->assertStringNotContainsString('abos-live', $card, 'কার্ডে ABOS লোগো থাকবে না');

        $this->assertStringContainsString('data-sig-corners', $html);
        $this->assertStringContainsString('data-sig-credit', $html);
        $this->assertStringContainsString('data-sig-release', $html);
        $this->assertStringContainsString('data-sig-foot-narrow', $html);
        $this->assertSame(2, substr_count($html, 'data-release-line'), 'কার্ডে একবার (ছোট পর্দা), কোণে একবার (চওড়া পর্দা)');
        // ⭐ ট্যাবের নাম "লগইন করুন — আদি কর্পোরেশন" (মালিক, ১১ ডিসেম্বর ২০২৬ সন্ধ্যা)
        $this->assertMatchesRegularExpression('#<title>[^<]*— '.preg_quote(e(__('core.brand.adi_name')), '#').'</title>#u', $html);
        $this->assertStringNotContainsString('— ABOS</title>', $html);
    }

    public function test_corner_boxes_split_credit_right_and_release_left(): void
    {
        config(['abos.login_brand' => 'adi']);

        $html = $this->loginPage()->getContent();
        $corners = substr($html, (int) strpos($html, 'data-sig-corners'));
        $credit = (int) strpos($corners, 'data-sig-credit');
        $release = (int) strpos($corners, 'data-sig-release');

        $this->assertGreaterThan(0, $credit);
        $this->assertGreaterThan($credit, $release);
        $creditBox = substr($corners, $credit, $release - $credit);
        $releaseBox = substr($corners, $release);

        // ⭐ ডানে: উপরে "Powered by", নিচে UNIVER — "Developed by" কোণে নেই (মালিক, ১১ ডিসেম্বর ২০২৬ সন্ধ্যা)
        $this->assertStringContainsString(e(__('core.brand.powered_by')), $creditBox);
        $this->assertLessThan(strpos($creditBox, 'data-sig-name'), strpos($creditBox, e(__('core.brand.powered_by'))), '"Powered by" নামের উপরে');
        $this->assertStringNotContainsString(e(__('core.brand.developed_by')), $creditBox);
        $this->assertStringNotContainsString('data-release-line', $creditBox, 'সংস্করণ বাঁ কোণের বাক্সে, ক্রেডিটের সাথে নয়');

        // ⭐ বাঁয়ে তিন লাইন: জীবন্ত ABOS লোগো → সংস্করণ → তারিখ
        $logo = (int) strpos($releaseBox, 'data-abos-live');
        $version = (int) strpos($releaseBox, 'data-release-line');
        $dates = (int) strpos($releaseBox, 'data-release-dates');
        $this->assertGreaterThan(0, $logo);
        $this->assertGreaterThan($logo, $version);
        $this->assertGreaterThan($version, $dates);
    }

    public function test_the_card_footer_for_small_screens_keeps_developed_by(): void
    {
        config(['abos.login_brand' => 'adi']);

        $html = $this->loginPage()->getContent();
        $card = substr($html, 0, (int) strpos($html, 'data-sig-corners'));

        $this->assertStringContainsString(e(__('core.brand.developed_by')), $card, 'মোবাইল-ট্যাবলেটে পাদটীকা আগের মতোই');
    }

    public function test_an_unknown_value_falls_back_to_abos(): void
    {
        $config = file_get_contents(config_path('abos.php'));

        $this->assertIsString($config);
        $this->assertMatchesRegularExpression(
            "#'login_brand' => in_array\\(env\\('ABOS_LOGIN_BRAND', 'abos'\\), \\['abos', 'adi', 'managio'\\], true\\) \\? env\\('ABOS_LOGIN_BRAND', 'abos'\\) : 'abos'#",
            $config,
            'অচেনা মান (বানান ভুল) abos-এ ফিরবে'
        );
    }
}
