<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Support;

use App\Modules\Commerce\Models\Storefront;

/**
 * ⭐ গ্যাপ ২৫ — দোকানপ্রতি robots.txt।
 *
 * ⛔ খোলা (LIVE) নয়, "সার্চে নয়" চালু, বা কেবল নিজের ক্রেতার দোকান (গ্যাপ ৩৮) — কেবল `Disallow: /`, দোকানের লেখা যা-ই থাকুক।
 * ⓘ দোকানের লেখা খালি হলে নিরাপদ ডিফল্ট: দোকান খোলা, কিন্তু ক্রেতার খাতা, লগইন, তুলনা আর পেমেন্ট লিংক নয়; শেষে sitemap।
 * ⛔ দোকানের লেখা থেকে কেবল চেনা নির্দেশ (User-agent, Allow, Disallow, Crawl-delay, Sitemap) — অন্য লাইন বাদ, মোট ৫০ লাইন।
 */
final class ShopRobots
{
    public const MAX_LINES = 50;

    public static function text(Storefront $shop, string $sitemap): string
    {
        if ($shop->status !== StorefrontStatus::LIVE || (bool) $shop->noindex || (bool) $shop->buyers_only) {
            return "User-agent: *\nDisallow: /\n";
        }

        $own = self::clean((string) $shop->robots_txt);
        if ($own !== '') {
            return $own."\n";
        }

        $base = '/store/'.$shop->public_id;

        return implode("\n", [
            'User-agent: *',
            'Allow: '.$base.'/',
            'Disallow: '.$base.'/account',
            'Disallow: '.$base.'/login',
            'Disallow: '.$base.'/compare',
            'Disallow: '.$base.'/checkout',
            'Disallow: /pay/',
            'Sitemap: '.$sitemap,
        ])."\n";
    }

    /** দোকানের লেখা থেকে কেবল চেনা নির্দেশ */
    public static function clean(string $raw): string
    {
        $out = [];
        foreach (preg_split('/\R/', $raw) ?: [] as $line) {
            $line = trim($line);
            if (preg_match('/^(User-agent|Allow|Disallow|Crawl-delay|Sitemap)\s*:\s*([\x21-\x7E ]{0,200})$/i', $line, $m) === 1) {
                $out[] = ucfirst(strtolower($m[1])).': '.trim($m[2]);
            }
            if (count($out) >= self::MAX_LINES) {
                break;
            }
        }

        return implode("\n", $out);
    }
}
