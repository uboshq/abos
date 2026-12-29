<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * ⛔ মোছার ফর্ম এক চাপে কাজ করে না — আগে জিজ্ঞেস করে (`data-confirm`), নয়তো কারণ বা পাসওয়ার্ড চায়।
 *
 * ৩৭টা ফর্ম এক চাপেই মুছত বা বন্ধ করত: পণ্য, ছুটির দিন, ব্যাকআপের গন্তব্য, খোলা লগইন (নিরীক্ষা ১৮ অক্টোবর, অংশ ৭; ২৯ ডিসেম্বর
 * ২০২৬)।
 */
final class ADeleteAsksFirstTest extends TestCase
{
    public function test_every_delete_form_asks_before_it_acts(): void
    {
        $silent = [];
        $seen = 0;

        foreach ([app_path('Modules'), resource_path('views')] as $root) {
            foreach (File::allFiles($root) as $file) {
                if (! str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }

                $source = $file->getContents();
                preg_match_all('/<form\b.*?<\/form>/s', $source, $forms, PREG_OFFSET_CAPTURE);

                foreach ($forms[0] as [$form, $at]) {
                    if (! str_contains($form, "@method('DELETE')")) {
                        continue;
                    }
                    $seen++;
                    if (preg_match('/confirm|data-ask|reason|x-ui\.danger|askFirst|password/', $form) !== 1) {
                        $silent[] = $file->getRelativePathname().':'.(substr_count($source, "\n", 0, $at) + 1);
                    }
                }
            }
        }

        $this->assertGreaterThan(40, $seen, 'ফর্ম খোঁজাটাই ভেঙেছে।');
        $this->assertSame([], $silent, "⛔ এক চাপেই মুছে যায় — ফর্মে `data-confirm=\"{{ __('core.sure.remove') }}\"` দিন:\n  ".implode("\n  ", $silent));
    }
}
