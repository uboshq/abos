<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use Tests\TestCase;

/**
 * বিক্রির কাউন্টারে ⋯ → সম্পাদনা চাপলে পণ্যের ঘরটাই পর্দার মাঝে পপআপ হয় (`.entry-as-popup`)।
 *
 * মালিকের ছবি, ২৪ ডিসেম্বর ২০২৬: পপআপটা স্বচ্ছ — পেছনের বিলের সারি (1, 0, ৳179.73) ভেতর দিয়ে দেখা যাচ্ছিল, মাথার রঙিন
 * পটি বাঁয়ে কেটে গিয়েছিল, নিচে আড়াআড়ি স্ক্রল। কারণ counter-v2.css-এর একটা নিয়ম পাতার ভেতরের ঘরটাকে স্বচ্ছ আর ফাঁকা-শূন্য
 * করে (`background: transparent !important; padding: 0 !important`), আর পপআপ হলেও সেই নিয়ম লেগে থাকত — `.entry-as-popup`-এর
 * নিজের পটভূমি আর ফাঁকা হেরে যেত। ক্রয়ের পাতায় একই নিয়ম আগে থেকেই `:not(.entry-as-popup)` দিয়ে পপআপ বাদ দিত।
 *
 * পাহারা: যে নিয়ম কাউন্টারের এই ঘরটাকেই (section[data-boxed] বা [data-direct-entry]) স্বচ্ছ করে বা তার ফাঁকা শূন্য করে,
 * সে পপআপকে বাদ দেবে।
 */
class TheLinePopupWasSeeThroughTest extends TestCase
{
    public function test_no_rule_makes_the_line_popup_see_through_or_paddingless(): void
    {
        $offenders = [];
        $checked = 0;

        foreach (glob(resource_path('css/*.css')) ?: [] as $file) {
            $css = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($file));

            foreach (explode('}', $css) as $block) {
                if (! str_contains($block, '{')) {
                    continue;
                }
                [$selectors, $body] = array_map('trim', explode('{', $block, 2) + [1 => '']);
                $selectors = (string) preg_replace('~^.*@[a-z-]+[^{]*$~m', '', $selectors);

                $clears = preg_match('~background(-color)?\s*:\s*(transparent|none)~i', $body)
                    || preg_match('~(^|;)\s*padding\s*:\s*0(px)?\s*!important~i', $body);
                if (! $clears) {
                    continue;
                }

                foreach (explode(',', $selectors) as $selector) {
                    $selector = trim($selector);
                    if (! str_contains($selector, 'form[data-abos-counter]') && ! str_contains($selector, 'form[data-abos-purchase]')) {
                        continue;
                    }
                    // শুধু সেই নিয়ম, যার লক্ষ্য পণ্যের ঘরটা নিজেই (শেষ অংশ) — ঘরের ভেতরের input/বোতাম বা ক্রয়ের মাথার বাক্স নয়
                    if (! preg_match('~(\.ds-row2\b.*section\[data-boxed\]|\[data-direct-entry\])(:[a-z-]+\([^)]*\))*$~', $selector)) {
                        continue;
                    }
                    $checked++;
                    if (! str_contains($selector, ':not(.entry-as-popup)')) {
                        $offenders[] = basename($file).': '.$selector;
                    }
                }
            }
        }

        $this->assertGreaterThan(0, $checked, 'একটা নিয়মও পাওয়া যায়নি — পাহারাটা কিছুই দেখছে না।');
        $this->assertSame([], $offenders,
            "এই নিয়মগুলো কাউন্টারের পণ্যের ঘর স্বচ্ছ বা ফাঁকা-শূন্য করে, পপআপ বাদ না দিয়ে — ⋯ → সম্পাদনার পপআপ ভেতর দিয়ে দেখা যাবে:\n  "
            .implode("\n  ", $offenders)."\nসমাধান: নির্বাচকে :not(.entry-as-popup) যোগ করুন।");
    }

    public function test_the_sales_entry_box_still_becomes_the_popup(): void
    {
        $view = (string) file_get_contents(app_path('Modules/Sales/Resources/views/direct/partials/entry.blade.php'));

        $this->assertMatchesRegularExpression('~<section data-boxed[^>]*entry-as-popup~', $view,
            'পণ্যের ঘরটা আর পপআপ হয় না — উপরের পাহারা তাহলে ভুল ঘর দেখছে।');

        $app = (string) file_get_contents(resource_path('css/app.css'));
        $this->assertMatchesRegularExpression('~\.entry-as-popup\s*\{[^}]*background:\s*var\(--color-surface-card\)~', $app,
            'পপআপের নিজের পটভূমি নেই — তাহলে পেছনের বিল দেখা যাবে।');
    }
}
