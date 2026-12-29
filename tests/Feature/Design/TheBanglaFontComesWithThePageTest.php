<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/** বাংলা পর্দায় বাংলা ফন্ট পাতার সাথেই নামতে শুরু করে; ইংরেজিতে নামে না — অডিট ২৭ সেপ্টেম্বর খ D-02 (৩০ ডিসেম্বর ২০২৬)। */
final class TheBanglaFontComesWithThePageTest extends TestCase
{
    public function test_a_bangla_page_asks_for_the_very_files_the_stylesheet_uses(): void
    {
        app()->setLocale('bn');
        preg_match_all('/<link rel="preload" href="([^"]+)" as="font" type="font\/woff2" crossorigin>/', Blade::render('<x-bangla-font />'), $m);

        $this->assertCount(2, $m[1]);
        $css = (string) file_get_contents(resource_path('css/app.css'));

        foreach ($m[1] as $href) {
            $this->assertStringContainsString("url('{$href}')", $css, '⛔ CSS অন্য ঠিকানা চায় — ফাইলটা দুইবার নামত।');
            $this->assertFileExists(public_path(ltrim($href, '/')));
        }
    }

    public function test_an_english_page_does_not_pay_for_it(): void
    {
        app()->setLocale('en');

        $this->assertStringNotContainsString('preload', Blade::render('<x-bangla-font />'));
    }

    public function test_the_login_page_carries_it(): void
    {
        app()->setLocale('bn');

        $this->get(route('login'))->assertOk()->assertSee('/fonts/hind-siliguri-400-bengali.woff2', false);
    }
}
