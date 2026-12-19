<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ এক ফাইলে কয়টা সারি চলে — ইমপোর্টার নিজে বলে (MRG, ২১ ডিসেম্বর ২০২৬): দোকানে ~২,৭৫৮ পণ্য, আর ২,০০০-এর সাধারণ সীমায় পুরো
 *   দামের তালিকা একবারে নামানো-তোলা যেত না। যে ইমপোর্টার এটা বলে না, তার সীমা [[ImportRunner::MAX_ROWS]]।
 *
 * ⓘ বড় সীমা কেবল স্ট্রিমে পড়া যায় বলে নিরাপদ ([[ImportRunner::check()]] / [[ImportRunner::run()]])।
 */
interface SetsItsOwnRowLimit extends Importer
{
    public static function maxRows(): int;
}
