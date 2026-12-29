<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Finance;

use App\Modules\Finance\Support\FinancePlan;
use Tests\TestCase;

/**
 * অর্থের মানচিত্রের প্রতিটা লেখা দুই ভাষাতেই আছে — অডিট ২৭ সেপ্টেম্বর ক §৮ (৩০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ আগে লেখাগুলো ক্লাসের ভেতরে বাংলায় বসানো ছিল, তাই ইংরেজি পর্দাতেও মানচিত্রটা বাংলা দেখাত।
 */
final class TheFinanceMapSpeaksBothLanguagesTest extends TestCase
{
    public function test_the_english_map_has_no_bangla_and_no_bare_key(): void
    {
        $words = $this->words('en');

        $this->assertSame([], array_values(array_filter($words, fn (string $w): bool => preg_match('/\p{Bengali}/u', $w) === 1)));
        $this->assertSame([], $this->bare($words));
    }

    public function test_the_bangla_map_is_bangla_with_english_digits(): void
    {
        $words = $this->words('bn');

        $this->assertSame([], $this->bare($words));
        $this->assertSame([], array_values(array_filter($words, fn (string $w): bool => preg_match('/[০-৯]/u', $w) === 1)));
        $this->assertContains('খতিয়ান', $words);
    }

    /** ⓘ দুই ভাষায় একই বিভাগ, একই ঠিকানা, একই "পরের ধাপ"-এর সংখ্যা। */
    public function test_the_language_changes_the_words_and_nothing_else(): void
    {
        $shape = function (string $locale): array {
            app()->setLocale($locale);
            $sections = FinancePlan::sections();

            return [
                array_map(fn (array $s): array => array_column($s['items'], 1), $sections),
                array_map(fn (array $s): array => array_map(FinancePlan::isLater(...), $s['items']), $sections),
            ];
        };

        $bn = $shape('bn');
        $this->assertSame($bn, $shape('en'));
        $this->assertContains(true, array_merge(...$bn[1]), 'একটাও "পরের ধাপ" চেনা গেল না — মাপটাই ভেঙেছে।');
    }

    public function test_no_two_sections_share_a_number(): void
    {
        app()->setLocale('bn');
        $numbers = array_column(FinancePlan::sections(), 'no');

        $this->assertSame($numbers, array_values(array_unique($numbers)));
    }

    /** @return list<string> */
    private function words(string $locale): array
    {
        app()->setLocale($locale);
        $words = [];

        foreach (FinancePlan::sections() as $section) {
            array_push($words, $section['no'], $section['title']);

            foreach ($section['items'] as [$label, , $note]) {
                $words[] = $label;

                if ($note !== null) {
                    $words[] = $note;
                }
            }
        }

        $this->assertGreaterThan(200, count($words), 'মানচিত্র পড়াই হয়নি।');

        return $words;
    }

    /**
     * @param  list<string>  $words
     * @return list<string>
     */
    private function bare(array $words): array
    {
        return array_values(array_filter($words, fn (string $w): bool => str_contains($w, 'finance::')));
    }
}
