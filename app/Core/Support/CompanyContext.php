<?php

declare(strict_types=1);

namespace App\Core\Support;

use Spatie\Permission\PermissionRegistrar;

/**
 * এই রিকোয়েস্টটা কোন কোম্পানির — একটাই জায়গায় জানা।
 *
 * সেশনে না রেখে এখানে রাখার কারণ: কনসোল কমান্ড, কিউ-জব ও টেস্টেও একই প্রশ্নের
 * উত্তর লাগে, আর ওখানে সেশন নেই। মিডলওয়্যার ওয়েব রিকোয়েস্টে এটা বসায়,
 * টেস্ট নিজে বসায়, আর কনসোলে সাধারণত কিছুই বসে না — তখন null থাকে এবং
 * BelongsToCompany সেটা আলাদা করে সামলায়।
 *
 * ব্যবহারকারীর *পছন্দ* কোন কোম্পানি — সেটা users.current_company_id-তে,
 * ডাটাবেজে। এটা সেই পছন্দের এই-রিকোয়েস্টের প্রতিফলন মাত্র।
 */
final class CompanyContext
{
    private static ?int $companyId = null;

    private static ?int $branchId = null;

    private static ?int $financialYearId = null;

    /** @var (\Closure(int): void)|null অতিথি পাতার পাহারা — কোম্পানি চেনামাত্র ([[gateGuestCompany()]]) */
    private static ?\Closure $guestGate = null;

    /**
     * ⭐ লগইন ছাড়া পাতা (`picks_its_company`) কোম্পানি চেনে নিজের কন্ট্রোলারে — ঠিকানার কোড বা লিংকের চিহ্ন থেকে, তারপর `set()`।
     *   ⓘ তাই স্থগিত/বন্ধ কোম্পানির পাহারা বসে ঠিক এই মুহূর্তে, এক জায়গায় ([[RefuseSwitchedOffScreens::handle()]] অনুরোধের জন্য বসায়,
     *   শেষে তোলে) — প্রতিটা কন্ট্রোলারে আলাদা করে নয়, পরের নতুন অতিথি পাতাও আপনিই ঢাকা পড়ে।
     *
     * @param  (\Closure(int): void)|null  $gate  কোম্পানির id পায়; বন্ধ হলে নিজেই abort করে। `null` = পাহারা তোলা।
     */
    public static function gateGuestCompany(?\Closure $gate): void
    {
        self::$guestGate = $gate;
    }

    /**
     * ⭐ প্রসঙ্গ না বসিয়েই পাহারা — যে অতিথি দরজা কোম্পানির সারি সরাসরি ছোঁয় (অফিসের SMS ফোন: চাবি থেকে ফোন, ফোন থেকে কোম্পানি),
     *   `set()` ডাকে না, সে নিজে এটা ডাকে (১৯ ডিসেম্বর ২০২৬)। পাহারা না থাকলে (লগইন-করা পথ, কনসোল) কিছুই করে না।
     */
    public static function checkGuestCompany(int $companyId): void
    {
        if (self::$guestGate !== null) {
            (self::$guestGate)($companyId);
        }
    }

    public static function set(?int $companyId, ?int $branchId = null, ?int $financialYearId = null): void
    {
        if ($companyId !== null && self::$guestGate !== null) {
            (self::$guestGate)($companyId); // ⛔ আগে পাহারা — বন্ধ কোম্পানির প্রসঙ্গ বসেই না
        }

        self::$companyId = $companyId;
        self::$branchId = $branchId;
        self::$financialYearId = $financialYearId;

        /*
         * ── ⛔ পারমিশনের টিমটাও এখানেই, ৭ সেপ্টেম্বর ২০২৬ ────────────────
         *
         * spatie-র teams চালু হওয়ার পর **প্রতিটা পথে** টিম-প্রসঙ্গ বসাতে
         * হয়। ⚠️ একটা পথে ভুলে গেলে পারমিশন **নীরবে ভুল উত্তর দেয়** — হয়
         * সবাই তালাবন্ধ, নয় সবাই খোলা — আর কোনো ত্রুটিবার্তা আসে না।
         *
         * ── যেসব পথ সহজেই বাদ পড়ে ───────────────────────────────────────
         *     HTTP মিডলওয়্যার      ← সবাই এটা মনে রাখে
         *     কনসোল কমান্ড         ⚠️ books-check · sync-permissions · ব্যাকআপ
         *     কিউ/জব               ⚠️ রিকোয়েস্ট নেই
         *     টেস্টের setUp         ⚠️ এখানে ভুল হলে সুইট মিথ্যা সবুজ দেখায়
         *     কোম্পানি সুইচার       ⚠️ সুইচের **পরে**, আগে নয়
         *
         * ⭐ তাই তালিকাটা মনে রাখার বদলে **ভুলে যাওয়ার পথটাই বন্ধ**: যে
         * কোনো কোড কোম্পানি বদলাতে হলে এই একটা পদ্ধতিতেই আসে
         * (`forCompany()`-ও এখান দিয়েই যায়), তাই টিমটা এখানে বসালে
         * কোনো পথ বাদ পড়তে পারে না।
         *
         * ⓘ এটাই `core/common/`-এর গার্ডগুলোর যুক্তি: **নিয়ম কোডে, মনে
         * রাখার উপর নয়**।
         *
         * ⚠️ `function_exists` — spatie-র হেল্পারটা কেবল প্যাকেজ থাকলে
         * থাকে, আর এই ক্লাসটা এতই নিচে যে প্যাকেজ ছাড়াও লোড হতে পারে
         * (মাইগ্রেশন, কনসোল বুট)। ⛔ শর্ত ছাড়া লিখলে সেখানে fatal হত।
         */
        if (function_exists('setPermissionsTeamId')) {
            setPermissionsTeamId($companyId);

            /*
             * ── ⛔ ক্যাশটাও ছাড়তে হয়, ৭ সেপ্টেম্বর ২০২৬ ──────────────────
             *
             * spatie পারমিশনের তালিকা ক্যাশ করে, আর ওই ক্যাশ **টিম চেনে
             * না**। ⚠️ কোম্পানি বদলানোর পরেও সে আগের কোম্পানির উত্তরই
             * ফেরত দিত।
             *
             * ⓘ ধরা পড়েছে [[ScheduledReportRunner]]-এ: ক্রন পরপর দুই
             * কোম্পানির রিপোর্ট বানায়, আর দ্বিতীয়টা প্রথমটার অনুমতি নিয়ে
             * চলত। ⛔ ফল — কলাম বাদ পড়া বা বাড়তি কলাম ফাইলে চলে যাওয়া,
             * **আর কোথাও কিছু ভাঙত না**।
             *
             * ⚠️ এটাই আমার নিজের পরিকল্পনায় লেখা বিপদটা, হুবহু: *"কিউ/জব —
             * রিকোয়েস্ট নেই, তাই প্রসঙ্গ খালি"*। প্রসঙ্গটা বসানো হয়েছিল,
             * ক্যাশটা ছাড়া হয়নি।
             *
             * ⓘ খরচ নগণ্য: প্রতি অনুরোধে একবার-দুইবার, আর কোম্পানি
             * বদলানো এমনিতেই বিরল।
             */
            $fr = [];
            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10) as $f) {
                if (isset($f['class']) && str_starts_with($f['class'], 'App\\')) { $fr[] = class_basename($f['class']).'::'.$f['function']; }
            }
            fwrite(STDERR, 'DBGFORGET co='.var_export($companyId, true).' '.implode(' < ', array_slice($fr, 0, 6)).PHP_EOL);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public static function id(): ?int
    {
        return self::$companyId;
    }

    public static function branchId(): ?int
    {
        return self::$branchId;
    }

    public static function financialYearId(): ?int
    {
        return self::$financialYearId;
    }

    public static function has(): bool
    {
        return self::$companyId !== null;
    }

    public static function clear(): void
    {
        self::$companyId = null;
        self::$branchId = null;
        self::$financialYearId = null;

        /*
         * ⚠️ পারমিশনের টিমটাও ছাড়তে হয়, নাহলে প্রসঙ্গ মুছে ফেলার পরেও
         * spatie আগের কোম্পানির রোলগুলো দেখাত।
         *
         * ⛔ [[ScheduledReportRunner]] প্রতিটা সময়সূচির পর `clear()` করে
         * তারপর পরেরটার প্রসঙ্গ বসায়। ⓘ টিমটা না ছাড়লে দুইটার মাঝখানে
         * একটা মুহূর্ত থাকত যেখানে কোম্পানি নেই অথচ রোল আছে — আর সেটাই
         * ঠিক সেই ফাঁক যা বন্ধ করার জন্য পুরো কাজটা।
         */
        if (function_exists('setPermissionsTeamId')) {
            setPermissionsTeamId(null);
        }
    }

    /**
     * ⭐ কাগজের নিজের শাখায় কাজ — কোম্পানি আর অর্থবছর একই, কেবল শাখা কাগজের (পুরো-ERP পুনঃঅডিট, ৯ অক্টোবর ২০২৬, বিক্রয় ১;
     * [[AHeldSaleFinishesInItsOwnBranchTest]])।
     *
     * ⓘ সইয়ের পরে কাউন্টারের বিক্রি বা অফিসের চালান বানানেওয়ালার নামে পাকা হয়, আর শাখার দেয়াল দেখে "এই মুহূর্তের" শাখা — সইকারীর
     * হেডারের শাখা, বা বানানেওয়ালার। অন্য শাখার কাগজ তখন "নেই" হত। ⚠️ এটা কারও দেখার সীমা বাড়ায় না: দেখার শাখা নাগালের বাইরে
     * হলে [[DataScope]] আগের মতোই ছাঁকে। `null` শাখা মানে কিছু বদলায় না।
     */
    public static function inBranch(?int $branchId, callable $callback): mixed
    {
        if ($branchId === null || self::$companyId === null) {
            return $callback();
        }

        $previous = [self::$companyId, self::$branchId, self::$financialYearId];

        self::set(self::$companyId, $branchId, self::$financialYearId);

        try {
            return $callback();
        } finally {
            self::set(...$previous);
        }
    }

    /**
     * সাময়িকভাবে অন্য কোম্পানির প্রসঙ্গে কাজ — শেষে আগেরটা ফিরে আসে।
     *
     * finally ছাড়া লিখলে ভেতরে একটা এক্সসেপশন হলে প্রসঙ্গ ভুল কোম্পানিতে
     * আটকে থাকত, আর পরের কোয়েরিগুলো নীরবে ভুল ডাটা দিত — ঠিক যে জিনিসটা
     * এই পুরো ব্যবস্থাটা ঠেকানোর জন্য।
     */
    public static function forCompany(int $companyId, callable $callback): mixed
    {
        $previous = [self::$companyId, self::$branchId, self::$financialYearId];

        self::set($companyId);

        try {
            return $callback();
        } finally {
            self::set(...$previous);
        }
    }
}
