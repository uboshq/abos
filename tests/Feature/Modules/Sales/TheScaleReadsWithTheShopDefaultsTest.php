<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Modules\Sales\Services\ScaleBarcode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সেটিং না ছুঁলে কাউন্টার বাজারের সাধারণ গড়নে পড়ে ([[ScaleBarcode::read()]]) — সংকেত 2, পণ্যের ৬ অঙ্ক, ওজন, ৩ দশমিক।
 *
 * হাতে মেলানো: চিনির লেবেল 2030005012508 → পণ্য 030005, ওজন 1.250 কেজি; 203000500250 + 9 → 0.250 কেজি।
 * ⛔ যা ভাঙলে লাল: কোনো একটা না-দেওয়া সেটিংয়ের মান বদলালে (৬-এর জায়গায় ৫ অঙ্ক, ৩-এর জায়গায় ২ দশমিক, অন্য সংকেত বা রূপ)।
 */
final class TheScaleReadsWithTheShopDefaultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_untouched_shop_reads_the_common_scale_label(): void
    {
        $scale = app(ScaleBarcode::class);

        $this->assertSame(['plu' => '030005', 'kind' => 'weight', 'value' => '1.250'], $scale->read('2030005012508'));
        $this->assertSame(['plu' => '030005', 'kind' => 'weight', 'value' => '0.250'], $scale->read('2030005002509'));
        // ⓘ অন্য সংকেতের (8) সাধারণ পণ্য — ওজনের লেবেল নয়
        $this->assertNull($scale->read('8941100500018'));
    }
}
