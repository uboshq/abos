<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⭐ ব্রেডক্রাম্বের ডান প্রান্ত — পাতা `@push('crumb-end')` দিয়ে ছোট লিংক রাখে (মালিক, ১৬ ডিসেম্বর ২০২৬: খোলা মজুদের
 *   "প্রিন্সিপাল বসান", "Excel থেকে আনুন")। যে রূপের পথ-বার আঁকে সে `mark()` করে; কেউ না আঁকলে লেআউট নিজে ডানে বসায়।
 */
final class CrumbEnd
{
    /** ⓘ অনুরোধ-ধরে (স্থির চলক নয়) — এক প্রক্রিয়ায় পরপর কয়েকটা অনুরোধ চললেও আগেরটার দাগ পরেরটায় যায় না */
    public static function mark(): string
    {
        request()->attributes->set('crumb_end_shown', true);

        return '';
    }

    public static function shown(): bool
    {
        return (bool) request()->attributes->get('crumb_end_shown', false);
    }
}
