<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * ⭐ Managio-র ভিতরে ABOS-এর লোগো নয়, Managio-র চার বিন্দু আর নাম (মালিক, ১৪ ডিসেম্বর ২০২৬: "এবছর লোগোগুলো চেঞ্জ করে
 * ম্যানেজিও লোগো বসাও, ম্যানেজিও আইকন বসাও")। ⓘ রেল, বার, পাদটীকা, কাউন্টার, লোড-পর্দা — সবাই [[x-brand.live-logo]] ডাকে।
 */
final class ManagioWearsItsOwnMarkInsideTest extends TestCase
{
    public function test_managio_draws_its_four_dots_and_name_not_the_abos_mark(): void
    {
        config(['abos.login_brand' => 'managio']);

        $full = Blade::render('<x-brand.live-logo class="h-[36px] w-auto" />');
        $icon = Blade::render('<x-brand.live-logo icon-only class="h-7 w-auto" />');

        foreach ([$full, $icon] as $html) {
            $this->assertStringContainsString('data-managio-mark', $html);
            $this->assertStringContainsString('aria-label="Managio"', $html);
            $this->assertStringNotContainsString('data-abos-live', $html);
            $this->assertStringNotContainsString('brand/live/', $html, 'ABOS-এর লোগোর কোনো ছবি নয়');
            $this->assertStringContainsString('brand/managio/favicon.svg', $html, 'চার বিন্দু — Managio-র আইকন');
        }
        $this->assertStringContainsString('managio-wordmark.png', $full);
        $this->assertStringNotContainsString('managio-wordmark.png', $icon, 'আইকনে কেবল চার বিন্দু');
    }

    public function test_abos_and_adi_keep_the_live_abos_mark(): void
    {
        foreach (['abos', 'adi'] as $brand) {
            config(['abos.login_brand' => $brand]);
            $html = Blade::render('<x-brand.live-logo class="h-7" />');

            $this->assertStringContainsString('data-abos-live', $html, $brand);
            $this->assertStringNotContainsString('data-managio-mark', $html, $brand);
        }
    }
}
