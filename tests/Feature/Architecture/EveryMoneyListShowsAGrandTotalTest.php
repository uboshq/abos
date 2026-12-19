<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Tests\TestCase;

/**
 * টাকার প্রতিটা তালিকার নিচে সর্বমোট আর সারিতে "দেখুন" — মালিক, ১ অক্টোবর ২০২৬:
 * *"kono list er niche grand total nai keno"*।
 *
 * ── কী দেখা হয় ─────────────────────────────────────────────────────────
 * মডিউলের প্রতিটা `index.blade.php` যা [[x-ui.table]] আঁকে আর টাকা দেখায় (`Money::format` বা `ui.amount-link`),
 * তাকে `:grand` আর `:view-url` দিতে হয় — নয়তো নিচের PENDING তালিকায় থাকতে হয়।
 *
 * ⚠️ PENDING কেবল **ছোট হয়**: নতুন টাকার তালিকা এখানে ঢোকে না (লাল হয়, সর্বমোট দিয়ে আসতে হয়); আর তালিকায় সর্বমোট
 * বসলে নামটা এখান থেকে সরাতে হয় — নইলে লাল, যাতে "বাকি" খাতাটা কখনো মিথ্যা না বলে।
 * ⓘ আচরণের দাবি (সব পাতার যোগ, ছাঁকনি, রপ্তানি, দেখুন): [[EveryDocumentListShowsAGrandTotalAndAViewButtonTest]]।
 */
final class EveryMoneyListShowsAGrandTotalTest extends TestCase
{
    /** ধাপে ধাপে আসছে (সমন্বয়কের তালিকা, ১ অক্টোবর ২০২৬) — প্রতিটা সর্বমোট পেলে এখান থেকে নাম কাটা */
    private const PENDING = [
        'Sales/Resources/views/route/index.blade.php',
        // ⓘ সুযোগের তালিকা বেরোল — সর্বমোট আগেই ছিল, "দেখুন" এল সারির "অ্যাকশন ▾" দিয়ে (মালিক, ৯ নভেম্বর ২০২৬: সব তালিকা)
    ];

    /** টাকা দেখায়, কিন্তু যোগটা মিথ্যা বা অর্থহীন হত — কারণসহ; সর্বমোট এখানে ইচ্ছাকৃতভাবে নেই */
    private const NOT_A_SUM = [
        'Accounts/Resources/views/coa/index.blade.php' => 'খাতের গাছ — মাথার স্থিতিতে নিচের খাতগুলো আগেই ধরা, যোগ করলে দুইবার গোনা',
        'Accounts/Resources/views/year-end/index.blade.php' => 'বছর-শেষের পূর্বরূপ — তালিকা নয়, একটা হিসাব',
        'Approval/Resources/views/limit/index.blade.php' => 'সইয়ের সীমা — প্রতিটা একটা দেয়াল, দেয়ালের যোগ অর্থহীন',
        // ⓘ ba3 (CO-র সিদ্ধান্ত, 20 Dec 2026): দামের আর সীমার তালিকা — দামের যোগ আন্তর্জাতিকভাবেও অর্থহীন (Inventory-র পণ্য তালিকার একই কারণ)
        'Commerce/Resources/views/flash/index.blade.php' => 'ফ্ল্যাশ সেলের তালিকা — প্রতিটা সেলের পণ্যের বিক্রির দাম, দামের যোগ অর্থহীন',
        'Commerce/Resources/views/free_delivery/index.blade.php' => 'ফ্রি ডেলিভারির নিয়ম — ন্যূনতম পণ্যমূল্য একটা দেয়াল, দেয়ালের যোগ অর্থহীন (সইয়ের সীমার একই কারণ)',
        'Commerce/Resources/views/trade/index.blade.php' => 'প্রতিষ্ঠানের লোকের অর্ডার-সীমা — প্রতিটা একটা দেয়াল, দেয়ালের যোগ অর্থহীন (সইয়ের সীমার একই কারণ)',
        'Finance/Resources/views/account-analysis/index.blade.php' => 'মাসের প্রারম্ভিক/সমাপনী স্থিতি — স্থিতির যোগ অর্থহীন',
        'Finance/Resources/views/carrier-labour/index.blade.php' => 'চলমান স্থিতির খতিয়ান — শেষ সারিটাই মোট',
        'Finance/Resources/views/hand-loan/index.blade.php' => 'উপরে নিজের স্থিতির ঘর (আমাদের পাওনা · আমাদের দেনা) — দুই দিকের টাকা এক যোগে মেলানো যায় না',
        'Inventory/Resources/views/product/index.blade.php' => 'দামের তালিকা — দামের যোগ অর্থহীন',
        'Restaurant/Resources/views/production/index.blade.php' => 'একক খরচ — দরের যোগ অর্থহীন',
        'Sales/Resources/views/overview/index.blade.php' => 'ড্যাশবোর্ড — প্রতিটা ঘর নিজেই একটা মোট',
        'Sales/Resources/views/price_list/index.blade.php' => 'দামের তালিকা — দামের যোগ অর্থহীন',
        'SalesIntel/Resources/views/product/index.blade.php' => 'SI পণ্যের দামের তালিকা (DP/TP/MRP) — দামের যোগ অর্থহীন',
        'Service/Resources/views/loaner/index.blade.php' => 'ধারের যন্ত্রের তালিকা — জামানতের হার (প্রতিটা দিলে কত রাখা হয়), জমা টাকা নয়; হারের যোগ অর্থহীন',
        'Service/Resources/views/price/index.blade.php' => 'সার্ভিসের মজুরির দামের তালিকা — দামের যোগ অর্থহীন',
    ];

    /** সারির নিজের পাতা নেই — "দেখুন" দেওয়ার জায়গা নেই, সর্বমোট তবু লাগে */
    private const NO_PAGE = [
        // ⓘ চেকের কাজ (জমা, পাস, ফেরত) সারিতেই; আলাদা পাতা কখনো ছিল না
        'Accounts/Resources/views/cheque/index.blade.php',
        // ⓘ কর জমা আর মূসক-৬.৬-এর দায়িত্ব — "জমা হয়েছে" সারিতেই; দায়িত্বের নিজের পাতা নেই ([[ComplianceObligationController]])
        'Accounts/Resources/views/obligation/index.blade.php',
        // ⓘ কমিশনের দাবি — পাস/বাতিল সারিতেই, আলাদা পাতা নেই
        'Sales/Resources/views/commission/index.blade.php',
        // ⓘ আজকের বন্ধ শিফট — সারির নিজের "দেখুন" আগে থেকেই আছে ([[shift/partials/view]])
        'Sales/Resources/views/shift/index.blade.php',
        // ⓘ CRM-এর মাসের কৃতিত্ব আর পূর্বাভাস (ba3, 20 Dec 2026) — সারি মানুষ, রেকর্ড নয়; খোলার পাতা নেই, দলের সর্বমোট আছে
        'Crm/Resources/views/credit/index.blade.php',
        'Crm/Resources/views/forecast/index.blade.php',
    ];

    public function test_every_money_list_has_a_grand_total_or_is_named_pending(): void
    {
        $lists = $this->moneyLists();

        $this->assertGreaterThanOrEqual(15, count($lists), '⛔ টাকার তালিকাই প্রায় পাওয়া যায়নি — খোঁজটা অন্ধ।');

        foreach ($lists as $rel => $src) {
            $pending = in_array($rel, self::PENDING, true) || array_key_exists($rel, self::NOT_A_SUM);
            $has = $this->hasGrand($src, in_array($rel, self::NO_PAGE, true), $this->eyeInActions($src));

            // ⛔ সারি খোলার পথ একটাই — টেবিলের "দেখুন" আর সারির কাজের চোখ দুটোই থাকলে একই সারিতে চোখ দুবার (মালিক, ২৪ অক্টোবর ২০২৬)
            $this->assertFalse(str_contains($this->code($src), ':view-url=') && $this->eyeInActions($src),
                "⛔ {$rel}: সারিতে চোখ দুবার — টেবিলের `:view-url` আর কাজের কলামের চোখ দুটোই; একটা রাখুন।");

            $this->assertFalse(! $has && ! $pending,
                "⛔ {$rel} টাকা দেখায়, অথচ নিচে সর্বমোট বা সারিতে \"দেখুন\" নেই — `:grand` দিন, আর `:view-url` বা কাজের কলামে চোখ ([[GrandTotals]])।");
            $this->assertFalse($has && $pending,
                "{$rel}-এ সর্বমোট বসেছে — PENDING থেকে নামটা কাটুন, যাতে বাকির খাতা সত্যি থাকে।");
        }

        foreach ([...self::PENDING, ...array_keys(self::NOT_A_SUM)] as $rel) {
            // ⓘ পাশের লোকের এখনো-না-আসা ফাইল (যেমন নতুন পর্দা) — থাকলে তবেই টাকার তালিকা হতে হবে
            if (is_file(app_path('Modules/'.$rel))) {
                $this->assertArrayHasKey($rel, $lists, "তালিকায় লেখা {$rel} আর টাকার তালিকা নয় — নামটা কাটুন।");
            }
        }
    }

    public function test_the_net_sees_a_planted_money_list(): void
    {
        $bare = "<x-ui.table :rows=\"\$rows\" :columns=\"[['key' => 'total', 'render' => fn (\$r) => \\App\\Core\\Support\\Money::format(\$r->total)]]\" />";
        $done = "<x-ui.table\n    :grand=\"\$grand ?? []\"\n    :view-url=\"fn (\$d) => route('x.show', \$d)\"\n    :rows=\"\$rows\" />";

        $this->assertTrue($this->showsMoney($bare), '⛔ টাকার তালিকা চোখে পড়ল না — জালটা ছেঁড়া।');
        $this->assertFalse($this->hasGrand($bare));
        $this->assertTrue($this->hasGrand($done));
        // ⚠️ মন্তব্যে লেখা নামটা সর্বমোট নয়
        $this->assertFalse($this->hasGrand('{{-- :grand="$grand" :view-url="x" --}}'.$bare));
    }

    /** @return array<string, string> মডিউলের পথ => উৎস (মন্তব্য বাদে) */
    private function moneyLists(): array
    {
        $found = [];
        $root = str_replace('\\', '/', app_path('Modules')).'/';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Modules')));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getFilename() !== 'index.blade.php') {
                continue;
            }

            $src = (string) file_get_contents($file->getPathname());

            if (str_contains($src, '<x-ui.table') && $this->showsMoney($src)) {
                $found[substr(str_replace('\\', '/', $file->getPathname()), strlen($root))] = $src;
            }
        }

        return $found;
    }

    private function showsMoney(string $src): bool
    {
        $code = $this->code($src);

        return str_contains($code, 'Money::format') || str_contains($code, 'ui.amount-link');
    }

    /**
     * ⭐ নিয়ম ২-এর মানে "প্রতিটা সারি তার কাগজ খোলে" (fe, ২৪ অক্টোবর ২০২৬) — টেবিলের `:view-url`, নয়তো সারির কাজের কলামে চোখ
     * ([[eyeInActions()]]): মালিকের ২১ সেপ্টেম্বরের ছকে সরবরাহকারীর "Action" কলামে দেখা আর সম্পাদনা, গ্রাহকের চোখে এক নজরের সারাংশ।
     */
    private function hasGrand(string $src, bool $noPage = false, bool $eye = false): bool
    {
        $code = $this->code($src);

        /* ⓘ `:row-menu` — "অ্যাকশন ▾"-এর প্রথম সারিই "দেখুন" (`data-row-view`, মালিক ৮ নভেম্বর ২০২৬) */
        return str_contains($code, ':grand=') && ($noPage || str_contains($code, ':view-url=') || str_contains($code, ':row-menu=') || $eye);
    }

    /**
     * সারির কাজের কলামে চোখ — তালিকা যে `…row-actions` অংশ আঁকে, তাতে সরাসরি একটা লিংক (`<a href="{{ route(...) }}"`) যার ভিতরে
     * চোখের ছবি (একই রেখা, `M12 5c-5 0-9 4.5-10 7`)। ⓘ "⋯" মেনুর "দেখুন" সারি (বিক্রয়ের বিল, বীমা) চোখ নয় — সেখানে টেবিলের
     * `:view-url`-ই চোখ, তাই দুটো একসাথে থাকা চলে।
     */
    private function eyeInActions(string $src): bool
    {
        preg_match_all('/view\(\s*\'([a-z_]+)::([a-z0-9_.\-]*(?:row-actions|open-it))\'/', $this->code($src), $views, PREG_SET_ORDER);

        foreach ($views as [, $ns, $name]) {
            $path = app_path('Modules/'.\Illuminate\Support\Str::studly($ns).'/Resources/views/'.str_replace('.', '/', $name).'.blade.php');
            if (! is_file($path)) {
                continue;
            }

            $part = $this->code((string) file_get_contents($path));

            // ⓘ পুরনো চোখের লিংক, বা ৯ নভেম্বর ২০২৬ থেকে "অ্যাকশন ▾" মেনুর "দেখুন" (মালিক: "Abos er sokol list") — নিজে বসানো
            //   (`'opens' => true`) বা [[RowMenu::dress]]-কে দেওয়া কোনো `.show` ঠিকানা
            if (preg_match('/<a\s+href="\{\{\s*route\(\'[a-z0-9_.]+\'[^>]*>(?:(?!<\/a>).)*M12 5c-5 0-9 4\.5-10 7/s', $part) === 1
                || preg_match("/'opens'\s*=>\s*true/", $part) === 1
                || preg_match("/RowMenu::dress\((?:(?!\/>).)*?route\('[a-z0-9_.]+\.show'/s", $part) === 1) {
                return true;
            }
        }

        return false;
    }

    private function code(string $src): string
    {
        return (string) preg_replace('/\{\{--.*?--\}\}/s', '', $src);
    }
}
