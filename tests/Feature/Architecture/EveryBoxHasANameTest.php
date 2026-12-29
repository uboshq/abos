<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * ⛔ প্রতিটা লেখার বা বাছাইয়ের ঘরের একটা নাম আছে, যেটা স্ক্রিন-রিডার পড়তে পারে।
 *
 * পাশে লেখা থাকলেই নাম হয় না: `<label>` ঘরটাকে ঘিরে না রাখলে, `for` দিয়ে না বাঁধলে বা `aria-label` না থাকলে পড়ার যন্ত্র কেবল
 * "লেখার ঘর" বলে, আর placeholder লিখতে শুরু করলেই উধাও (নিরীক্ষা ১৮ অক্টোবর, অংশ ৭; ২৯ ডিসেম্বর ২০২৬: ১০৬টা ঘর)।
 *
 * ⓘ সারির ছাঁচের ঘর [[ARowFieldSaysWhatItIsAndForWhichProductTest]] দেখে। ছাড় কেবল রোবট ধরার ফাঁদ: মানুষের কাছে ওটা নেই,
 * তাই `tabindex="-1"` আর `autocomplete="off"` দুটোই থাকতে হয়।
 */
final class EveryBoxHasANameTest extends TestCase
{
    private const BOX = '/<(input|select|textarea)\b((?:[^>"\']|"[^"]*"|\'[^\']*\'|(?<=[=-])>)*)>/s';

    /** যে ট্যাগগুলো ভেতরের ঘরকে নাম দেয় — `<x-sales::entry-field>` নিজে একটা `<label>` আঁকে */
    private const NAMES_WHAT_IT_WRAPS = '/<(label|x-sales::entry-field)\b.*?<\/\1>/s';

    public function test_every_box_can_be_read_aloud(): void
    {
        $seen = 0;
        $wrong = [];

        foreach ([...File::allFiles(app_path('Modules')), ...File::allFiles(resource_path('views'))] as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            // ⓘ মন্তব্য মোছা একই দৈর্ঘ্যে, লাইন রেখে — যাতে অবস্থান আর লাইন নম্বর না সরে
            $source = (string) preg_replace_callback(['/\{\{--.*?--\}\}/s', '/\/\*.*?\*\//s'],
                fn (array $m): string => (string) preg_replace('/[^\n]/', ' ', $m[0]), $file->getContents());

            preg_match_all('/(?<![\w:-]):?for="([^"]+)"/', $source, $for);
            preg_match_all(self::NAMES_WHAT_IT_WRAPS, $source, $wraps, PREG_OFFSET_CAPTURE);
            preg_match_all(self::BOX, $source, $boxes, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

            foreach ($boxes as $box) {
                [$attributes, $at] = [$box[2][0], $box[0][1]];
                $seen++;

                if ($this->named($attributes, $for[1]) || $this->wrapped($at, $wraps[0])) {
                    continue;
                }

                $wrong[] = str_replace([base_path().DIRECTORY_SEPARATOR, '\\'], ['', '/'], $file->getPathname())
                    .':'.(substr_count(substr($source, 0, $at), "\n") + 1).' '.preg_replace('/\s+/', ' ', substr($box[0][0], 0, 90));
            }
        }

        $this->assertGreaterThan(500, $seen, 'মাত্র '.$seen.'টা ঘর চোখে পড়ল — খোঁজা ভেঙেছে কি না দেখুন।');
        $this->assertSame([], $wrong, "⛔ এই ঘরগুলোর নাম নেই (aria-label দিন, বা <label> দিয়ে ঘিরুন):\n  ".implode("\n  ", $wrong));
    }

    /** @param  list<string>  $for */
    private function named(string $attributes, array $for): bool
    {
        if (preg_match('/\btype="(hidden|submit|button|reset|image)"/', $attributes) === 1
            || preg_match('/(?<![\w-])(aria-label|aria-labelledby|title|aria-hidden)\s*=/', $attributes) === 1
            || str_contains($attributes, '$attributes')
            || preg_match('/(?<![\w-])hidden(?![\w-])/', $attributes) === 1
            || (str_contains($attributes, 'tabindex="-1"') && str_contains($attributes, 'autocomplete="off"'))) {
            return true;
        }

        return preg_match('/(?<![\w-]):?id="([^"]+)"/', $attributes, $id) === 1 && in_array($id[1], $for, true);
    }

    /** @param  list<array{0: string, 1: int}>  $wraps */
    private function wrapped(int $at, array $wraps): bool
    {
        foreach ($wraps as [$text, $start]) {
            if ($at > $start && $at < $start + strlen($text)) {
                return true;
            }
        }

        return false;
    }
}
