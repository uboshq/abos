<?php

declare(strict_types=1);

namespace App\Core\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ কাগজের ভাষা — যাঁর জন্য কাগজ তাঁর ভাষায়, যিনি ছাপছেন তাঁর নয় (চেকলিস্ট ভা-১৬; a5-র পরিকল্পনা
 * মালিকের-ফাইল/ছাপার-ভাষা-পরিকল্পনা-২৪-অক্টোবর.md; মালিকের পাঁচ উত্তর, ২৪ অক্টোবর ২০২৬; SAP-এর partner print language, Odoo-র partner lang)।
 *
 * ক্রম: ছাপার মেনুতে এবারের বাছাই (`?lang=bn|en`) → কোম্পানির "ছাপার ভাষা" → পক্ষের "কাগজের ভাষা" → পর্দার ভাষা।
 * ⭐ কোম্পানির "ছাপার ভাষা" (Control Panel → ছাপার নিয়ন্ত্রণ; মালিক, ২০ ডিসেম্বর ২০২৬): বসানো থাকলে প্রতিটা কাগজ, প্রতিটা নকশা, প্রতিটা মাপ
 *   সেই ভাষায় — যে নকশা নিজের ভাষা বেঁধে রাখে (ইংরেজি `mono_light`, বাংলা `mono_light_bn`…) সেও ([[pin()]])। খালি = আগের মতো।
 * ⓘ এবারের বাছাই পক্ষের master বদলায় না। ⓘ "দুই ভাষা" নকশার কাজ — যে নকশা দুই ভাষা জানে সে নিজেই আঁকে; এখানে বাংলা আর ইংরেজি।
 * ⓘ বাংলা কাগজেও টাকা আর সংখ্যা ইংরেজি অঙ্কে (মালিক, ২৪ অক্টোবর) — কেবল কথায় লেখা টাকা আর লেখা বাংলায়।
 */
final class PaperLanguage
{
    public const BN = 'bn';

    public const EN = 'en';

    public const BOTH = 'both';

    /** @var list<string> */
    public const ALL = [self::BN, self::EN, self::BOTH];

    /** কোম্পানির সেটিং — Control Panel → ছাপার নিয়ন্ত্রণ → "ছাপার ভাষা" */
    public const SETTING = 'print.language';

    /** কোম্পানির ছাপার ভাষা — খালি বা অচেনা হলে কিছুই নয় (আগের মতো) */
    public static function company(): ?string
    {
        try {
            $lang = app(\App\Core\Services\SettingsService::class)->get(self::SETTING, '');
        } catch (\Throwable) {
            return null;
        }

        return is_string($lang) && in_array($lang, [self::BN, self::EN], true) ? $lang : null;
    }

    /** ⭐ এই কাগজে কেউ ভাষা বলে দিয়েছেন কি না — ছাপার মেনুর বাছাই, নয়তো কোম্পানির ছাপার ভাষা */
    public static function override(): ?string
    {
        return self::asked() ?? self::company();
    }

    /**
     * ⭐ নকশার বাঁধা ভাষা, যদি না কেউ ভাষা বলে দিয়ে থাকেন — মালিক, ২০ ডিসেম্বর ২০২৬: "বাংলা বাছলেও ইংরেজি ছাপে, আর উল্টোটাও"।
     *
     * ⛔ কারণ: বহু নকশা নিজের ভাষা বেঁধে রাখত — ইংরেজি নকশা `__(…, [], 'en')`, `$v->en()`, বাংলা রূপ `'lang' => 'bn'` — তাই ছাপার
     *   মেনুর বাছাই বা কোম্পানির ভাষা সেখানে পৌঁছাত না। ⭐ এখন প্রতিটা বাঁধা জায়গা এখান দিয়ে যায়: বাছাই বা কোম্পানির ভাষা থাকলে
     *   সেটা, নাহলে নকশার নিজেরটা (আগের মতো, কোনো চমক নয়)। ⓘ দুই-ভাষার রূপ (`both`) — ভাষা বলা থাকলে সেই এক ভাষা।
     */
    public static function pin(string $design): string
    {
        if (! in_array($design, self::ALL, true)) {
            return $design;
        }

        return self::override() ?? $design;
    }

    /** ছাপার মেনুতে এবারের বাছাই — চেনা না হলে কিছুই নয় */
    public static function asked(): ?string
    {
        $lang = request()?->query('lang');

        return is_string($lang) && in_array($lang, [self::BN, self::EN], true) ? $lang : null;
    }

    /** এই কাগজের ভাষা — এবারের বাছাই, নয়তো কোম্পানির ছাপার ভাষা, নয়তো পক্ষের, নয়তো পর্দার */
    public static function for(?Model $party = null): string
    {
        return self::asked() ?? self::defaultFor($party);
    }

    /** বাছাই ছাড়া কাগজের ভাষা — ছাপার মেনুতে কোনটা আগে থেকে বাছা থাকবে */
    public static function defaultFor(?Model $party = null): string
    {
        // ⭐ কোম্পানির ছাপার ভাষা বসানো থাকলে সেটাই — এক সেটিং সব কাগজ চালায় (মালিক, ২০ ডিসেম্বর ২০২৬); খালি হলে আগের ক্রম
        $company = self::company();
        if ($company !== null) {
            return $company;
        }

        $own = $party?->getAttribute('paper_language');

        if (is_string($own) && in_array($own, [self::BN, self::EN], true)) {
            return $own;
        }

        /*
         * ⓘ ধাপ ১: পক্ষের ভাষা না থাকলে আজকের মতোই পর্দার ভাষা। ⚠️ কোম্পানির ভাষায় যাওয়া পরের ধাপে — নতুন কোম্পানির ডিফল্ট ইংরেজি
         * (মালিকের উত্তর ৩) আর Control Panel-এ কোম্পানির ভাষা দেখানোর সাথে; আজ তিন কোম্পানিই বাংলা, আর ইংরেজি পর্দায় কাজ করা কেউ
         * হঠাৎ বাংলা কাগজ পেতেন।
         */
        return (string) app()->getLocale();
    }
}
