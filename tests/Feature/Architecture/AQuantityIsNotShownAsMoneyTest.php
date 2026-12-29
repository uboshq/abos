<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use App\Core\Support\Money;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * ⛔ পর্দায় পরিমাণ কখনো টাকার নিয়মে নয় (লাইভ অডিট ১৭ নভেম্বর, খ-১৬; ২৯ ডিসেম্বর ২০২৬)।
 *
 * টাকা দুই ঘরে গোল হয়, পরিমাণ হয় না: 2.125 কেজির বিল পর্দায় "2.13" বলত, আর মাল মেলাতে গিয়ে কেউ মিল পেতেন না।
 */
final class AQuantityIsNotShownAsMoneyTest extends TestCase
{
    public function test_no_screen_prints_a_quantity_with_the_money_formatter(): void
    {
        $found = [];
        $seen = 0;
        $views = Finder::create()->files()->name('*.blade.php')->in([resource_path('views'), ...glob(app_path('Modules/*/Resources/views')) ?: []]);

        foreach ($views as $file) {
            $text = $file->getContents();
            $seen += preg_match_all('/Money::quantity\(/', $text);
            preg_match_all('/Money::format\(\s*(\$[\w>?\-]*qty\b|\$\w+\[\'\w*qty\'\]|\$[\w>?\-]*packedQty\()/', $text, $m, PREG_OFFSET_CAPTURE);
            foreach ($m[0] as [$hit, $at]) {
                $found[] = $file->getRelativePathname().':'.(substr_count($text, "\n", 0, $at) + 1).' '.$hit;
            }
        }

        $this->assertGreaterThan(20, $seen, 'প্রস্তুতিটাই ভুল — পর্দাগুলো পড়া হয়নি');
        $this->assertSame([], $found, '⛔ পরিমাণ টাকার নিয়মে — Money::quantity() লিখুন');
    }

    public function test_a_quantity_keeps_its_third_decimal_and_drops_empty_ones(): void
    {
        $this->assertSame('2.125', Money::quantity('2.1250'));
        $this->assertSame('12', Money::quantity('12.0000'));
        $this->assertSame('1,200', Money::quantity('1200.0000'));
    }
}
