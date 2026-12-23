<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Tests\Feature\Core\TheSameOrderPushedTwiceLandsOnceTest;

/**
 * ⭐ যে পরীক্ষা জেনেশুনে পুরনো পথে চলে — ডেমোর বীজ নিজের ভেতরে, প্রতিবার ([[SeedsTheDemoOnce]], CO-র OK, ২৩ ডিসেম্বর ২০২৬)।
 *
 * ⓘ বীজের কপি আগে একবার বসানো থাকে, তাই দুই জিনিস কপিতে আলাদা হয়: সারির বয়স (কপি ১৫ মিনিট পর্যন্ত পুরনো) আর বীজের সময়ের
 *   app-এর গরম অবস্থা। ⛔ যে পরীক্ষা এর কোনো একটার উপর ভর করে, সে এখানে কারণসহ — পরীক্ষা বদলে নয়, আর অনুমানে নয়
 *   (পুরনো পথে সবুজ, নতুন পথে লাল — মাপা রান লিখুন)।
 * ⛔ তালিকা কেবল কমে ([[\Tests\Feature\Architecture\TheSeedOnceOldPathListOnlyShrinksTest]]): কারণটা কপিতে সারানো গেলে
 *   সারিটা মুছুন।
 */
final class SeedOnceOldPath
{
    /** @var array<class-string, string> পরীক্ষার ক্লাস => কেন পুরনো পথে */
    public const LIST = [
        TheSameOrderPushedTwiceLandsOnceTest::class => 'ফোনের সিঙ্কের "শেষ মিনিট আবার পাঠানো" ডেমোর সারি এক মিনিটের '
            .'ভেতরে বানানো ধরে নেয় — কপির সারি ১৫ মিনিট পর্যন্ত পুরনো (nlb0 সবুজ, nL1 লাল, ২৩ ডিসেম্বর ২০২৬)',
    ];
}
