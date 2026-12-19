<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ নমুনা ফাইলে এখনকার সারিগুলো আগে থেকেই ভরা (MRG, ২১ ডিসেম্বর ২০২৬ — দামের ফাইল): দোকানদার কেবল বদলাবেন, টাইপ করবেন না।
 *
 * ⓘ ছাঁকনি ইমপোর্টারের নিজের ([[templateFilters()]]) — নমুনার লিংক কেবল সেই নামগুলোই পাঠায়, বাকি query ফেলে দেওয়া হয়।
 * ⛔ সারিগুলো লগইন করা মানুষ যা দেখতে পান কেবল তাই — যেমন খরচ দেখার চাবি না থাকলে কেনা দামের ঘর খালি।
 */
interface PrefillsItsTemplate extends Importer
{
    /**
     * নমুনার ছাঁকনি — নাম → লেবেল আর বাছাই।
     *
     * @return array<string, array{label: string, options: array<string, string>}>
     */
    public function templateFilters(): array;

    /**
     * নমুনার সারি, কলামের চাবি ধরে।
     *
     * @param  array<string, string>  $filters
     * @return iterable<array<string, string>>
     */
    public function templateRows(array $filters): iterable;
}
