<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * দশটা চেহারা — ব্যবহারকারী যেটা বাছেন, গোটা ERP সেটাই হয়ে যায়।
 *
 * ── এটা "স্কিন" নয় ──────────────────────────────────────────────────
 * পর্দার রং বদলানো নয়। Apps বাছলে দুইশো বাহান্নটা পর্দাই Odoo-র মতো
 * দেখায়; Tiles বাছলে সবগুলোই SAP Fiori-র মতো। ব্যবহারকারী তাঁর চেনা
 * ERP-তে বসেন, কেবল ডাটাটা ABOS-এর।
 *
 * ── কেন এই তালিকাটা কোড, ডাটাবেস নয় ─────────────────────────────────
 * প্রতিটা চেহারার সাথে একগাদা CSS টোকেন আর একটা শেল জড়ানো। ডাটাবেসে
 * সারি হিসেবে রাখলে কেউ নবমটা যোগ করতে পারতেন — আর তার কোনো টোকেন
 * থাকত না, কোনো শেল থাকত না, ফলে পর্দা ফাঁকা আসত। "খোলা তালিকা"
 * নিয়মটা (দলের ধরন, পক্ষের ধরন) ওইসব জিনিসের জন্য যেগুলো কেবল সারি;
 * এটা সারি নয়, এটা কোড।
 *
 * ── সাতটা হুবহু নকল ─────────────────────────────────────────────────
 * Tiles · Suite · Apps · Dynamic · Redwood · Salesforce · Linear —
 * সাতটাই সত্যিকারের পণ্যের নকল, আন্দাজে নয়। কোনটা কার, সেটা প্রতিটার
 * `imitates`-এ লেখা, আর নকলটা যাচাই করা যায় বলেই নামটা এখানে থাকা
 * দরকার।
 *
 * ── "যাচাই করা যায়" কথাটা ২৭ অগাস্ট ২০২৬ পর্যন্ত সত্যি ছিল না ────────
 * `imitates`-এ নাম লেখা থাকত, কিন্তু কোনো পরীক্ষা মিলিয়ে দেখত না যে
 * নকলটা সত্যিই আঁকা হচ্ছে। টোকেন সবসময় উপস্থিত, তাই একটা রূপ
 * প্রতিশ্রুতি দিয়ে অন্য জিনিস এঁকেও সবুজ থাকত।
 *
 * এখন দেখে: [[AClonePromisedAShapeAndDrewAnotherTest]]।
 */
final class Ui
{
    /*
       ডিফল্ট — ABOS-এর নিজেরটা।

       ── কেন ক্লাসিক নয় ──────────────────────────────────────────────
       প্রথমে ক্লাসিক রাখা হয়েছিল, যুক্তি ছিল "কারও পর্দা যেন নিজে
       থেকে না বদলায়"। যুক্তিটা ঠিক, কিন্তু প্রশ্নটা আলাদা: একজন নতুন
       ব্যবহারকারী প্রথম দিন কোনটা দেখবেন?

       ক্লাসিক দেখালে ABOS নিজের কাজটাই লুকিয়ে রাখত — আর যিনি কোনোদিন
       চেহারার পাতা খুলবেন না (বেশিরভাগই খুলবেন না), তিনি কোনোদিন
       ABOS-এর নিজের নকশা দেখতেনই না।

       ── আর অচেনা মান এলে? ───────────────────────────────────────────
       `clean()` এখানেই ফেরত আসে। অর্থাৎ ভুল বা মুছে ফেলা চেহারার
       উত্তরও ABOS-এর নিজেরটা, কোনো নকল নয়।
    */
    /*
       ⭐ ১৮ নভেম্বর ২০২৬ থেকে ডিফল্ট `blue` — "নীল প্যানেল", মালিকের অনুমোদিত নমুনা (claude.ai artifact BTey3zZ3nnwspGzPMDVfMd v5)।
       ⓘ ABOS-এর নিজের রূপই, কেবল জামা বদল: খোলস, মেনু, ট্যাব, যোগফলের পট্টি সবই navy-র ([[family()]]); বদলায় রং আর কোণ।
       ⛔ navy মুছে ফেলা হয়নি — যিনি নিজে অন্য রূপ বেছেছেন তিনি সেটাতেই থাকেন; `navy`-তে বসা সবাই (ঘরের ডিফল্ট ছিল `navy`,
       তাই "নিজে বেছেছেন" আর "কিছু বাছেননি" আলাদা করা যায় না) মাইগ্রেশনে `blue`-তে ওঠেন
       (`2027_04_19_100000_the_owners_blue_becomes_the_first_look`)।
    */
    /*
       ⭐ ১৯ নভেম্বর ২০২৬ থেকে ডিফল্ট `rose` — নাম "ABOS" (মালিকের অনুমোদিত নমুনা, claude.ai artifact AAjAfjZ8TnCfnjtt3Kthjz v11)।
       ⓘ মালিক, ১৯ নভেম্বর ২০২৬: "একদম সবার জন্য" — মাইগ্রেশনে সবাই `rose`-এ ওঠেন (আগের মান JSON-এ রাখা, ফেরার পথে ফেরে)
       (`2027_04_20_100000_the_new_abos_look_becomes_the_first_look`); পরে যে কেউ নিজে অন্য রূপ বাছতে পারেন।
    */
    // ⓘ Managio-তে সবার শুরুর রূপ `navy` (UBOS) — কেবল Managio-র ডাটাবেজে, মাইগ্রেশন 2027_12_15_090000 (মালিক, ১৫ ডিসেম্বর ২০২৬:
    //    "শুধুমাত্র ম্যানেজিওর জন্য, অন্য কোনোটার জন্য না"); ABOS আর Adi-তে আগের মতো `rose`।
    // ⭐⭐ ২০ ডিসেম্বর ২০২৬ (মালিক): Univer (`blue`) সবার ডিফল্ট আর ১ নম্বরে, UBOS (`navy`) ২ নম্বরে — ABOS, Adi, Managio সবখানে;
    //    আগের সবার পছন্দ মাইগ্রেশনে Univer-এ (2027_12_22_090000), পরে যে কেউ বদলাতে পারেন
    public const DEFAULT = 'blue';

    /**
     * ⚠️ ঘরগুলো সব রূপে **এক নয়** — চারটা কেবল `navy`-তে।
     *
     * `shell` · `listfoot` · `hints` · `tabs` ঐচ্ছিক, আর সেটা
     * ইচ্ছাকৃত: [[TheOtherNineLooksWereNotTouchedTest]] ন'টা রূপের
     * গোটা অ্যারে হুবহু মেলায়, তাই নতুন ঘর সবার মধ্যে বসালে ন'টাই
     * "বদলে গেছে" হত। ⓘ পড়ার মেথডগুলো অনুপস্থিতি সামলায়।
     *
     * @return array<string, array{
     *     label: string, blurb: string, imitates: ?string,
     *     density: string, nav: string, topnav: string, band: string, commands: string, filters: string,
     *     views: string, record: string, sections: string, accent: string, swatch: string,
     *     ink: string, panel: string,
     *     shell?: string, listfoot?: string, hints?: string, tabs?: string, builds_on?: string,
     * }>
     */
    /**
     * ⭐ ঘন সারি — ব্যবহারকারীর নিজের সেটিং, একবার (পরিকল্পনা §৩.১: "ঘনত্ব প্রতিটা তালিকায় নয়। ব্যবহারকারীর নিজের সেটিংসে একবার
     *   ঠিক করলেই হবে")। ⓘ ঠিকানায় `?compact=` থাকলে সেটাই (পুরোনো লিংক অটুট)।
     */
    public static function compact(): bool
    {
        $request = request();

        if ($request->query->has('compact')) {
            return $request->boolean('compact');
        }

        return (bool) (auth()->user()?->compact_rows ?? false);
    }

    public static function all(): array
    {
        return [
            /*
             * ── ক্রমটা ইচ্ছাকৃত: ABOS-এর নিজেরটা আগে ─────────────────
             * এই তালিকার ক্রমই বাছাইয়ের পর্দার ক্রম। প্রথমে ABOS-এর
             * নিজের দুইটা, তারপর পাঁচটা নকল, আর সবার শেষে ক্লাসিক।
             *
             * কারণ এটা একটা সুপারিশও: প্রথম কার্ডটাই বলে "আমরা এটাই
             * বানিয়েছি"। নকলগুলো আছে অভ্যাসের জন্য — যিনি বিশ বছর SAP
             * চালিয়েছেন তাঁর হাত টাইলসেই চলে — কিন্তু ওগুলো গন্তব্য নয়,
             * সেতু।
             *
             * ক্লাসিক শেষে, কারণ ওটা কোনো নকশা নয়: ওটা টোকেনের মূল
             * সেট, যেখান থেকে বাকি সাতটা সরে যায়।
             */
            /*
             * ABOS-এর নিজের রূপ।
             *
             * ── চাবিটা `navy`-ই কেন রইল ─────────────────────────────
             * নামটা এখন **ABOS**, রংটা ব্র্যান্ডের টিয়া — কিন্তু চাবিটা
             * বদলানো হয়নি ইচ্ছে করে। ব্যবহারকারীর পছন্দ তাঁর `ui` ঘরে
             * এই শব্দটা দিয়েই লেখা আছে; চাবি বদলালে **যাঁরা আজ এই রূপে
             * আছেন তাঁদের সবার পর্দা ডিফল্টে ফিরে যেত** — একটা নাম
             * বদলানোর দাম হিসেবে সেটা অনেক বেশি।
             *
             * নামটা দেখা যায় `core.ui.navy` অনুবাদে, আর সেখানেই এখন
             * "ABOS" লেখা।
             */
            /*
             * ⭐ নীল প্যানেল — মালিকের নিজের নীল (১৮ নভেম্বর ২০২৬): উজ্জ্বল রাজকীয় নীল ফ্রেম আর রেল, হালকা নীল কাজের জায়গা,
             * সাদা কার্ড, স্পষ্ট গোল কোণ; মেনু আর কাজের জায়গা নীলের উপর আলাদা ভাসমান প্যানেল ([[resources/css/blue-look.css]])।
             *
             * ⓘ গড়ন navy-র হুবহু — `builds_on` বলে খোলস কার: মডিউল-বার, পাতার পথ, নিচের যোগফল, কীবোর্ড, ট্যাব সব navy-র
             * (`chrome/navy.blade.php`), তাই একটা ঘরও আলাদা করে আঁকা লাগেনি, আর navy বদলালে এটাও সাথে বদলায়।
             * ⛔ মালিক Microsoft Fluent-এর গাঢ় নেভিতে রেগে গিয়েছিলেন — রং তাঁর পাঠানো ছবির: ফ্রেম #3a7be9, রেল/বার #2160d8,
             * কাজের জায়গা #eef3fc, ব্র্যান্ড #2563eb (অ্যাকসেন্ট `blue`-এর ৬০০)।
             */
            /*
             * ⭐ লিকুইড গ্লাস — Apple macOS/iOS 26-এর নকশা, নকল রূপ (মালিক, ২ ডিসেম্বর ২০২৬ রাত: "লিকুইড গ্লাস এবং ম্যাটেরিয়াল 100% তাদের
             *   মতো করে করবা … সব কিছুই"; ABOS Navy আলাদা থাকে)। নমুনা NEXUS-এর "রূপ — লিকুইড গ্লাস ও মেটেরিয়াল, চূড়ান্ত নমুনা"।
             * ⓘ খোলস [[chrome/glass]] (পিছনের ছবি আর লেন্স), গড়ন [[resources/css/glass-look.css]]; ব্যবহারকারীর কাচ [[GlassPrefs]]।
             * ⛔ ABOS-এর নিজের রং আর খোলস (রঙিন টালি, রঙিন বোতাম, রঙিন পট্টি, rose/navy রং) এখানে নয় — Apple-এর নিয়মে।
             * ⓘ কথাটা রং আর খোলস নিয়ে, কী দেখানো যাবে তা নিয়ে নয়: মালিক Glass-কে ABOS-এর নিজের রূপ গোনেন, তাই হোমের বারো চার্টের বোর্ড
             *   আর মডিউলের চার্ট এখানেও — কাচের জমিন আর কোণে আঁকা (সমন্বয়ক, ৭ ডিসেম্বর ২০২৬; [[home-board.css]])।
             */
            /*
             * ⭐ Material 3 Expressive — Google-এর নকশা, নকল রূপ (মালিক, ২ ডিসেম্বর ২০২৬ রাত: "ম্যাটেরিয়াল 100% তাদের মতো"; ৩ ডিসেম্বর
             *   উপরের বারের নমুনায় "Ok" — বাঁয়ে মডিউলের রেল, মাথায় ☰ আর ＋; উপরে লোগো · কোম্পানির চিপ · খোঁজা · অনুমোদন · ঘণ্টা · ছবি)।
             * ⓘ খোলস [[chrome/material]] (navigation rail), গড়ন [[resources/css/material-look.css]]। চেহারার পাতায় ১ নম্বরে।
             * ⛔ ABOS-এর নিজের রং আর খোলস (রঙিন টালি, সোনালি পাড়, রঙিন পট্টি, rose/navy রং) এখানে নয় — Google-এর রঙের ভূমিকা (colour roles) আর নিয়মে।
             * ⓘ কথাটা রং আর খোলস নিয়ে, কী দেখানো যাবে তা নিয়ে নয়: মালিক Material-কে ABOS-এর নিজের রূপ গোনেন, তাই হোমের বারো চার্টের
             *   বোর্ড আর মডিউলের চার্ট এখানেও — M3-এর রঙের ভূমিকায় আঁকা (সমন্বয়ক, ৭ ডিসেম্বর ২০২৬; [[home-board.css]])।
             */
            'material' => [
                'label' => 'core.ui.material',
                'blurb' => 'core.ui.material_blurb',
                'imitates' => 'Google Material 3 Expressive',
                'accent' => 'material',
                'commands' => 'inline',
                'filters' => 'chips',
                'views' => 'title',
                'record' => 'facts',
                'sections' => 'plain',
                'nav' => 'rail',
                'topnav' => 'none',
                'band' => 'none',
                'density' => 'comfortable',
                'swatch' => '#6750a4',
                'ink' => '#1f1f1f',
                'panel' => 'light',
                'pathbar' => 'none',
                'home' => 'board', // ⭐ বারো চার্টের হোম, M3-এর রঙে (৭ ডিসেম্বর ২০২৬)
            ],
            'glass' => [
                'label' => 'core.ui.glass',
                'blurb' => 'core.ui.glass_blurb',
                'imitates' => 'Apple Liquid Glass (macOS 26 / iOS 26)',
                'accent' => 'apple',
                'commands' => 'inline',
                'filters' => 'chips',
                'views' => 'title',
                'record' => 'facts',
                'sections' => 'plain',
                'nav' => 'rail',
                'topnav' => 'none',
                'band' => 'none',
                'density' => 'comfortable',
                'swatch' => '#0088ff',
                'ink' => '#1d1d1f',
                'panel' => 'light',
                'pathbar' => 'none',
                'home' => 'board', // ⭐ বারো চার্টের হোম, কাচের জমিনে (৭ ডিসেম্বর ২০২৬)
            ],
            'blue' => [
                'label' => 'core.ui.blue',
                'blurb' => 'core.ui.blue_blurb',
                'imitates' => null,
                'accent' => 'univer', // ⓘ Univer = হালকা টিল #02b8cb (মালিক, ১৪ ও ১৬ ডিসেম্বর ২০২৬)
                'commands' => 'inline',
                'filters' => 'chips',
                'views' => 'title',
                'record' => 'facts',
                'sections' => 'plain',
                'nav' => 'rail',
                'topnav' => 'none',
                'band' => 'none',
                'density' => 'dense',
                'swatch' => '#02b8cb',
                'ink' => '#152238',
                'panel' => 'light',
                'shell' => 'split',
                'listfoot' => 'totals',
                'hints' => 'keys',
                'tabs' => 'strip',
                // ⭐ হোমে গোটা-ব্যবসার বোর্ড, প্রথম পর্দায় বারোটা চার্ট (মালিক, ৭ ডিসেম্বর ২০২৬; নমুনা dashboards-8-charts-7-dec) — [[home()]]
                'home' => 'board',
                /*
                 * ⭐ আলাদা থিম, navy-র উপর দাঁড়ানো নয় — মালিক, ১৮ নভেম্বর ২০২৬ রাতে: *"এটাই আলাদা থিম … ABOS-এর অরিজিনাল … পরিবর্তন
                 * হলেও এটার পরিবর্তন হবে না … সব একই গ্রুপে বসাও"*। খোলস নিজের ফাইলে (`chrome/blue`), রং নিজের ফাইলে (`Looks/blue`);
                 * চেহারার পাতায় Rose-এর পাশে "একই সাজ, আলাদা রং" দলে ([[changesArrangement()]] `group`)।
                 */
                'group' => 'colour',
            ],
            'navy' => [
                'label' => 'core.ui.navy',
                'blurb' => 'core.ui.navy_blurb',
                'imitates' => null,
                // ⭐ নীল মূল কাজ (নমুনার #1f5eff) — আগে ব্র্যান্ডের টিয়া (মালিক, ৬ ডিসেম্বর ২০২৬)
                'accent' => 'blue',
                'commands' => 'inline',

                /*
                 * ── ছাঁকনি **দেখা যায়**, লুকানো থাকে না ───────────────
                 * `toggle` মোডে চালু ছাঁকনিগুলো একটা মেনুর ভিতরে থাকে,
                 * তাই পর্দা দেখে বোঝা যায় না **কেন তালিকাটা ছোট**।
                 * ⚠️ কেউ "এই মাস" চালু রেখে ভুলে যান, তারপর অভিযোগ করেন
                 * সারি হারিয়ে গেছে। `chips` মোডে প্রতিটা চালু ছাঁকনি
                 * একটা করে ঘর, আর প্রতিটাতে একটা ✕ — অবস্থাটা দৃশ্যমান
                 * ও ফেরানো যায়।
                 */
                /*
                 * ⭐ ছাঁকনি বোতামের ভিতরে — মালিক, ৬ ডিসেম্বর ২০২৬ (নমুনা "ABOS-নেভি-নমুনা"): "এটা তো আমি চাকনির মধ্যে চাকতেছি,
                 * আমি জানি … প্রিন্টের সময় খালি বোঝা যাক"। ⓘ বোতামে চালু ছাঁকনির সংখ্যা; ছাপায় ছাঁকনিগুলো লেখা থাকে।
                 * ⓘ আগে `chips` (২ সেপ্টেম্বর ২০২৬) — মালিকের নতুন নির্দেশে বদল।
                 */
                'filters' => 'toggle',
                // ⓘ বোতামের লেখা "ছাঁকনি" (chips সাজের মতো), "Filter" নয় — নমুনা আর নেক্সাসের CRM-তালিকা ([[Ui::filterWord()]])
                'filter_word' => true,

                // ⭐ পথ-রেখা (মডিউল › দল › পাতা) পাতার মাথায় — [[chrome/navy.blade.php]]-এর `page-head`; টপবারের নিচের মডিউল-বার নয়
                'pathbar' => 'none',

                'views' => 'title',
                'record' => 'facts',
                'sections' => 'plain',
                'nav' => 'rail',
                'topnav' => 'none',
                'band' => 'none',
                'density' => 'dense',
                'swatch' => '#1f5eff',
                'ink' => '#06323C',
                'panel' => 'light',

                /*
                 * ── নিচের চারটা মাত্রা কেবল এখানে, আর সেটা ইচ্ছাকৃত ──
                 *
                 * মালিকের নির্দেশ (২ সেপ্টেম্বর ২০২৬): **"শুধু navy
                 * থিমটাই আপডেট করবে, অন্য ন'টা ১০০% ঠিক থাকবে।"**
                 *
                 * ⚠️ [[TheOtherNineLooksWereNotTouchedTest]] ন'টা রূপের
                 * গোটা অ্যারে `assertSame` করে। নতুন ঘর সবার মধ্যে
                 * বসালে ন'টাই বদলে যেত — আক্ষরিক অর্থেই "হাত পড়ত"।
                 *
                 * ⭐ তাই ঘরগুলো কেবল এখানে, আর পড়ার মেথডগুলো অনুপস্থিতি
                 * সামলায় নিরাপদ ডিফল্ট দিয়ে। ⓘ ফল: অন্য রূপে এই
                 * জিনিসগুলোর **কোনো অস্তিত্বই নেই**, আর সেটা এক লাইনে
                 * পড়াও যায়।
                 */

                /*
                 * খোলসের গড়ন — `split` মানে বাঁ পাশটা অখণ্ড, উপর থেকে
                 * নিচ পর্যন্ত; টপবার আর ফুটার কেবল কাজের কলামের।
                 *
                 * ⓘ মালিকের নকশার প্রথম লাইন। ⚠️ কেন এটা কেবল সাজসজ্জা
                 * নয়: মেনুটা তখন **কখনো নড়ে না** — পর্দা স্ক্রল হোক,
                 * ডায়ালগ খুলুক, বাঁ পাশটা একই জায়গায় থাকে, আর চোখ
                 * প্রতিবার নতুন করে খুঁজতে হয় না।
                 */
                'shell' => 'split',

                /*
                 * তালিকার নিচে স্থির যোগফলের পট্টি।
                 *
                 * ⚠️ আজ যোগফল তালিকার শেষে বসে, তাই **স্ক্রল করে নিচে
                 * না গেলে দেখা যায় না** — অথচ "মোট কত, আদায় কত, বকেয়া
                 * কত" ঠিক ওই তিনটা সংখ্যাই সবচেয়ে বেশি দেখা হয়।
                 */
                'listfoot' => 'totals',

                /*
                 * কীবোর্ড — `keys` মানে শর্টকাটগুলো চালু, আর নিচের
                 * পট্টিতে সেগুলো লেখা থাকে।
                 *
                 * ⛔ হিন্ট দেখানো আর শর্টকাট কাজ করা এক জিনিস নয়। এই
                 * মোডে দুইটাই — নাহলে পর্দাটা এমন কিছুর প্রতিশ্রুতি দিত
                 * যা নেই, আর সেটা না থাকার চেয়ে খারাপ।
                 */
                'hints' => 'keys',

                /*
                 * তালিকার মাথায় ট্যাব — "সব · বকেয়া · আজকের ·
                 * মেয়াদোত্তীর্ণ"।
                 *
                 * ⓘ এগুলো নতুন ছাঁকনি নয়, **সংরক্ষিত দৃশ্যকেই দৃশ্যমান
                 * করা**: রোজকার তিন-চারটা প্রশ্ন এক ক্লিকে, ছাঁকনির
                 * ডায়ালগ খুলে নয়।
                 */
                'tabs' => 'strip',

                // ⭐ নিচের বারে "Notice" চিহ্ন, ঘোষণা না থাকলে স্থির "আজ কোনো জরুরি নোটিশ নেই" — "ABOS"-এর মতোই (মালিক, ২৩ নভেম্বর
                //   ২০২৬: "অ্যাবস নেভিতে ফুটারের চলমান নোটিশগুলো দেখাচ্ছে না"); চিহ্ন [[chrome/navy.blade.php]]-এর `ticker-start`
                'ticker' => 'tag',
                // ⭐ হোমে গোটা-ব্যবসার বোর্ড, প্রথম পর্দায় বারোটা চার্ট (মালিক, ৭ ডিসেম্বর ২০২৬; নমুনা dashboards-8-charts-7-dec) — [[home()]]
                'home' => 'board',
            ],
            /*
             * ⭐ "ABOS" — আগের Rose-এর চাবিতে নতুন রূপ, ১৯ নভেম্বর ২০২৬ থেকে ডিফল্ট (মালিকের অনুমোদিত নমুনা, claude.ai artifact
             * AAjAfjZ8TnCfnjtt3Kthjz v11)।
             *
             * ⓘ ABOS Blue-র রং ([[Looks/rose.php]]-এ লেখা, ধার করা নয়); মেনু সমতল, ফ্রেমের একই নীল; বাঁয়ের মডিউল-রেল নেই
             * (`rail` => `none`) — মডিউল বদলায় মেনুর নিচের তালিকা থেকে ([[chrome/rose.blade.php]]-এর `rail-foot`), আর উপরের
             * রঙিন ⊞ থেকে; পাতার মাথায় মডিউল-বার বা পাতার পথ নেই (`pathbar` => `none`)।
             * ⛔ স্বাধীন রূপ — মালিক: "একটা বদলালে অন্যটা বদলাবে না"। খোলস নিজের ফাইলে, গড়ন নিজের CSS-এ
             * ([[resources/css/abos-look.css]]); navy বা blue-র কোনো ফাইল এটা পড়ে না।
             */
            'rose' => [
                'label' => 'core.ui.rose',
                'blurb' => 'core.ui.rose_blurb',
                'imitates' => null,
                'accent' => 'blue',
                'commands' => 'inline',
                'filters' => 'chips',
                'views' => 'title',
                'record' => 'facts',
                'sections' => 'plain',
                'nav' => 'rail',
                'topnav' => 'none',
                'band' => 'none',
                'density' => 'dense',
                'swatch' => '#2160d8',
                'ink' => '#152238',
                'panel' => 'light',
                'shell' => 'split',
                'listfoot' => 'totals',
                'hints' => 'keys',
                'tabs' => 'strip',
                // ⭐ কেবল এই রূপে — বাঁয়ের আইকন-রেল নেই, পাতার মাথায় মডিউল-বার বা পথ নেই ([[moduleRail()]], [[pathBar()]])
                'rail' => 'none',
                // ⭐ `collapsed`: মেনু খোলা থাকলে মাথায় কিছু নেই; মেনু গুটালে ("≡") টপবারের নিচে চলতি মডিউলের মেনু আড়াআড়ি
                //   ([[shell.modulebar]]) — মালিক, ১৯ নভেম্বর ২০২৬ রাত: "মেনু বারটা হাইড করলে উপর দিকে চলে যেত মেনুগুলা … আগে এইভাবে আসতো"
                'pathbar' => 'collapsed',
                // ⭐ কেবল এই রূপে — নিচের বারে নীল "Notice" ([[tickerTag()]]) আর হোমে গোটা-ব্যবসার বোর্ড ([[home()]])
                'ticker' => 'tag',
                'home' => 'board',
            ],
            'tiles' => [
                'label' => 'core.ui.tiles',
                'blurb' => 'core.ui.tiles_blurb',
                'imitates' => 'SAP Fiori',
                'accent' => 'fiori',
                'commands' => 'bar',
                'filters' => 'bar',
                'views' => 'title',
                'record' => 'facts',
                'sections' => 'anchors',
                'nav' => 'top',
                'topnav' => 'modules',
                'band' => 'none',
                'density' => 'comfortable',
                'swatch' => '#0a6ed1',
                'ink' => '#32363a',
                'panel' => 'light',
                // ⭐ পাতার পথের সারি নেই — আসল Fiori Horizon-এ breadcrumb-পটি নেই; স্পেসের ট্যাব, পাতার শিরোনাম আর শেল বারের ফেরার
                //   তীরই পথ ([[chrome/tiles]]; ২০ নভেম্বর ২০২৬)
                'pathbar' => 'none',
            ],
            'suite' => [
                'label' => 'core.ui.suite',
                'blurb' => 'core.ui.suite_blurb',
                'imitates' => 'Oracle NetSuite',
                'accent' => 'netsuite',
                'commands' => 'bar',
                'filters' => 'toggle',
                'views' => 'title',
                'record' => 'facts',
                'sections' => 'plain',
                'nav' => 'top',
                'topnav' => 'modules',
                'band' => 'none',
                'density' => 'dense',
                'swatch' => '#125740',
                'ink' => '#1f2b28',
                'panel' => 'light',
            ],
            'apps' => [
                'label' => 'core.ui.apps',
                'blurb' => 'core.ui.apps_blurb',
                'imitates' => 'Odoo',
                'accent' => 'aubergine',
                'commands' => 'inline',
                'filters' => 'toggle',
                'views' => 'title',
                'record' => 'smartbuttons',
                'sections' => 'plain',
                'nav' => 'top',
                'topnav' => 'sections',
                'band' => 'none',
                'density' => 'comfortable',
                'swatch' => '#714b67',
                'ink' => '#374151',
                'panel' => 'light',
            ],
            'dynamic' => [
                'label' => 'core.ui.dynamic',
                'blurb' => 'core.ui.dynamic_blurb',
                'imitates' => 'Microsoft Dynamics 365',
                'accent' => 'fluent',
                'commands' => 'bar',
                'filters' => 'toggle',
                'views' => 'dropdown',
                'record' => 'facts',
                'sections' => 'plain',
                'nav' => 'rail',
                'topnav' => 'none',
                'band' => 'chevrons',
                'density' => 'dense',
                'swatch' => '#0078d4',
                'ink' => '#242424',
                'panel' => 'light',
            ],
            'redwood' => [
                'label' => 'core.ui.redwood',
                'blurb' => 'core.ui.redwood_blurb',
                'imitates' => 'Oracle Fusion Cloud',
                'accent' => 'brick',
                'commands' => 'inline',
                'filters' => 'toggle',
                'views' => 'title',
                'record' => 'facts',
                'sections' => 'plain',
                'nav' => 'rail',
                'topnav' => 'none',
                'band' => 'none',
                'density' => 'comfortable',
                'swatch' => '#c74634',
                'ink' => '#161513',
                'panel' => 'light',
            ],
            /*
             * Salesforce Lightning — নকলের ষষ্ঠটা।
             *
             * ── এর নিজের চিহ্নটা রঙে নয়, একটা বারে ────────────────
             * Lightning-এর গাঢ় নেভি মাথা আর নীল বোতাম দেখে অনেক
             * ERP-ই চেনা যায়। যেটা কেবল Salesforce-এরই আছে, সেটা
             * হলো পর্দার **একদম নিচে সাঁটা ইউটিলিটি বার** — আর
             * এখানকার আর কোনো রূপে ওটা নেই।
             *
             * তার সাথে App Launcher (২×২ গোল চারকোনা, ড্রপডাউন —
             * পুরো পর্দা নয়) আর চলতি মডিউলের পর্দাগুলোর ট্যাব সারি।
             */
            'salesforce' => [
                'label' => 'core.ui.salesforce',
                'blurb' => 'core.ui.salesforce_blurb',
                'imitates' => 'Salesforce Lightning',
                'accent' => 'salesforce',
                'commands' => 'inline',
                'filters' => 'toggle',
                'views' => 'title',
                'record' => 'facts',
                'sections' => 'plain',
                'nav' => 'top',
                'topnav' => 'none',
                'band' => 'none',
                'density' => 'comfortable',
                'swatch' => '#0176d3',
                'ink' => '#032d60',
                'panel' => 'light',
            ],
            /*
             * Linear — ইচ্ছাকৃতভাবে গাঢ়, আর সেটাই তার পরিচয়।
             *
             * ── কেন এটা "গাঢ় থিম" নয় ───────────────────────────────
             * বাকি সবগুলো রূপ হালকা, আর গাঢ় থিমটা আলাদা একটা সুইচ।
             * Linear-এর বেলায় ওটা চলে না: Linear মানেই প্রায়-কালো
             * পর্দা, তার উপর একটাই ইন্ডিগো। হালকা রূপ বানিয়ে তাতে
             * গাঢ় সুইচ জুড়লে যেটা দাঁড়াত সেটা Linear নয়।
             *
             * তাই এই রূপটা নিজেই গাঢ়, দুই থিমেই — themes.css-এ
             * তিন-নির্বাচকের নিয়মে (০,৩,০) গাঢ় থিমেও নিজেরটাই
             * ধরে রাখে।
             *
             * খোলসটা প্রায় নেই: মাথা স্বচ্ছ, কোনো সীমানা নেই,
             * আইকনগুলো আধা-ফিকে যতক্ষণ না হাত যায়। কার্ডে ছায়া নেই।
             *
             * ── `quiet`, `rail` নয় — আর এটা ২৭ অগাস্টে শোধরানো ────────
             * এই রূপটা এতদিন `rail` ঘোষণা করত, ফলে বাঁয়ে তালিকা **আর
             * উপরে টপবার** — দুইটাই বসত। কিন্তু Linear-এর গোটা পরিচয়ই
             * ওই বারটা **না থাকা**: পাতা পর্দার একদম উপর থেকে শুরু হয়।
             *
             * অর্থাৎ দশটা রূপের মধ্যে একমাত্র এটাই তার আসলটার উল্টো
             * করছিল, আর সেটা ধরা পড়েছিল লাইভে দশটা রূপ পরে দেখে —
             * কোনো পরীক্ষায় নয়, কারণ কোনো পরীক্ষা কঙ্কালের দিকে
             * তাকাত না। এখন তাকায়:
             * [[AClonePromisedAShapeAndDrewAnotherTest]]।
             *
             * বারের নিয়ন্ত্রণগুলো হারায়নি — ভাষা, চেহারা, প্রোফাইল,
             * ঘণ্টা সবই সাইডবারের পায়ে নেমে এসেছে, ঠিক যেমন Linear-এ
             * হয়। **কিছু মুছে ফেলা হয়নি, জায়গা বদলেছে।**
             */
            'linear' => [
                'label' => 'core.ui.linear',
                'blurb' => 'core.ui.linear_blurb',
                'imitates' => 'Linear',
                'accent' => 'linear',
                'commands' => 'inline',
                'filters' => 'toggle',
                'views' => 'title',
                'record' => 'facts',
                'sections' => 'plain',
                'nav' => 'quiet',
                'topnav' => 'none',
                'band' => 'none',
                'density' => 'dense',
                'swatch' => '#5e6ad2',
                'ink' => '#0e0f11',
                'panel' => 'dark',
            ],
            'classic' => [
                'label' => 'core.ui.classic',
                'blurb' => 'core.ui.classic_blurb',
                'imitates' => null,
                'accent' => 'amber',
                'commands' => 'bar',
                'filters' => 'toggle',
                'views' => 'title',
                'record' => 'facts',
                'sections' => 'plain',
                'nav' => 'top',
                'topnav' => 'modules',
                'band' => 'none',
                'density' => 'dense',
                'swatch' => '#e08c1a',
                'ink' => '#23303c',
                'panel' => 'light',
            ],
        ];
    }

    /**
     * এই চেহারায় মেনুটা কোথায় বসে — বাঁয়ে রেলে, না উপরের পটিতে।
     *
     * ── কেন এটা টোকেন দিয়ে হয় না ────────────────────────────────────
     * রং, ধার, ঘনত্ব — সবই CSS-এর কথা, তাই টোকেনেই হয়ে যায়। কিন্তু
     * মেনুটা বাঁয়ে না উপরে, সেটা CSS-এর কথা নয়: বাঁয়ের রেল আর উপরের
     * পটি দুইটা আলাদা markup, আলাদা জায়গা, আলাদা আচরণ।
     *
     * তাই এই একটাই জিনিস চেহারা থেকে **PHP-তে** আসে, আর শেল সেটা
     * দেখে ঠিক করে কোন partial-টা আঁকবে।
     *
     * ── কারা উপরে রাখে, আর কেন ──────────────────────────────────────
     * পাঁচটা নকলের চারটাই: Odoo (অ্যাপ-মেনু), Fiori (শেল বার),
     * NetSuite (আড়াআড়ি মেনু), Fusion (উপরের পটি)। D365 বাঁয়ে একটা
     * nav pane রাখে, তাই সে রেলেই থাকে — আর ABOS-এর নিজের তিনটা
     * চেহারাও, কারণ রেলটাই ABOS-এর চেনা রূপ।
     */
    /**
     * সাইডবারের প্যানেলটা হালকা না গাঢ় — লোগো বাছার জন্য।
     *
     * ── কেন এটা CSS-এ করা যায় না ────────────────────────────────
     * লকআপটা একটা PNG, দুইটা ভার্সনে: গাঢ় নীল অক্ষরের (হালকা
     * জমিনের জন্য) আর হালকা অক্ষরের (`-dark`, গাঢ় জমিনের জন্য)।
     * CSS দিয়ে <img>-এর src বদলানো যায় না।
     *
     * Linear-এর প্যানেল প্রায়-কালো, তাই সেখানে গাঢ় নীল অক্ষরের
     * ছবিটা একটা কালো চৌকো হয়ে বসত — ব্র্যান্ডের ঘরে ব্র্যান্ডটাই
     * অদৃশ্য।
     *
     * সাইডবার কোন রূপ চলছে তা জানে না, কেবল প্যানেলটা গাঢ় কি না
     * তা জিজ্ঞেস করে — তাই কাল আরেকটা গাঢ় রূপ এলে সে নিজেই ঠিক
     * ছবিটা পাবে।
     */
    /*
     * ⛔ ── আজ এটা কেউ ডাকে না, আর কারণটা ভালো ─────────────────────
     *
     * মেপে দেখা (৪ সেপ্টেম্বর ২০২৬): অ্যাপের কোথাও `panelIsDark()`-এর
     * একটাও কলার নেই, আর `panel` ঘরটাও সরাসরি কেউ পড়ে না।
     *
     * ⭐ কিন্তু এটা ভুলে যাওয়া কোড নয় — **সমস্যাটাই আর নেই**। উপরের
     * ব্যাখ্যা অনুযায়ী দুইটা লকআপ ছবির মধ্যে বাছাই করতে এটা লাগত;
     * এখন সাইডবার একটাই **স্বচ্ছ** PNG ব্যবহার করে, যেটা হালকা ও গাঢ়
     * দুই জমিনেই পড়া যায় (`sidebar.blade.php:270`)।
     *
     * ⚠️ তবু রাখা হলো, মুছে নয়: প্রশ্নটা ("প্যানেলটা কি গাঢ়") আবার
     * লাগতে পারে — যেমন গাঢ় জমিনে ছাপার আইকন বা চার্টের রং বাছতে। ⓘ
     * ফিরিয়ে আনার চেয়ে রেখে দেওয়া সস্তা, আর এই লাইনগুলো বলে দেয়
     * কেন আজ চুপ।
     */
    /**
     * ⭐ খোলসটা কোন রূপের গড়নে — নিজের, নাকি যার উপর দাঁড়িয়ে (`builds_on`)।
     *
     * ⓘ `blue` navy-র গড়নে দাঁড়ায়: শেলের যে জায়গাগুলো "ABOS রূপ কি না" জিজ্ঞেস করে (মডিউল-বার, পাতার পথ,
     * `chrome/navy`), তারা নাম নয়, এটা জিজ্ঞেস করে — তাই নতুন জামা মানে নতুন শর্ত নয়।
     */
    public static function family(?string $key): string
    {
        $look = self::clean($key);

        return self::all()[$look]['builds_on'] ?? $look;
    }

    /**
     * ⭐ চেহারার পাতায় রূপগুলোর ক্রম — মালিক, ১৯ নভেম্বর ২০২৬: ১ "ABOS" (আগের Rose, নতুন নামে; এর নতুন নকশা আসছে, তারপর ডিফল্ট),
     * ২ ABOS Navy, ৩ ABOS Blue, ৪ Dynamic; দ্বিতীয় সারি ৫ SAP Fiori (tiles), ৬ Odoo (apps), ৭ NetSuite (suite), ৮ Redwood;
     * তৃতীয় সারি Salesforce, Linear, Classic; এক গ্রিডে, সারিতে চারটা (মালিকের নতুন ছক, ১৯ নভেম্বর ২০২৬ — SAP উঠে এল Odoo-র আগে)।
     * ⓘ তালিকায় না থাকা রূপ (ভবিষ্যতের) শেষে বসে, হারায় না।
     *
     * @var list<string>
     * ⭐⭐ নতুন ক্রম — মালিক, ৩ ডিসেম্বর ২০২৬ (বিশ্বের সেরা ERP-র ক্রমে): ১ Material (বানানো বাকি — এলে প্রথমে), ২ Liquid Glass,
     *   ৩ ABOS Smart, ৪ ABOS Navy, ৫ SAP (tiles), ৬ Oracle NetSuite (suite), ৭ Microsoft 365 / BC (dynamic), ৮ Microsoft 365 F&O
     *   (fno — fe/look-fno-তে, main-এ এলে dynamic-এর ঠিক পরে), ৯ Odoo (apps) — Infor CloudSuite মালিক বাদ দিয়েছেন (৩ ডিসেম্বর: "এটা বাদ");
     *   বাকিগুলো আগের ক্রমে পরে।
     * ⭐⭐⭐ সবচেয়ে নতুন ক্রম — মালিক, ৬ ডিসেম্বর ২০২৬ রাত (নিজের মুখে): ১ ABOS (navy), ২ ABOS Smart (rose), ৩ Material,
     *   ৪ Liquid Glass, ৫ Dynamic, ৬ Tiles, ৭ Suite (NetSuite), ৮ Odoo (apps), ৯ ABOS Blue, ১০ Redwood, ১১ Salesforce,
     *   তারপর Linear, Classic। ⓘ fno এখনো main-এ নেই (চেহারার পাতায় দেখায় না) — এলে Dynamic-এর ঠিক পরে, আগের কথামতো।
     */
    // ⓘ ১৪ ডিসেম্বর ২০২৬ (মালিক): UBOS, Univer (আগের ব্লু, এখন উজ্জ্বল টিল), UBOS স্মার্ট, ম্যাটেরিয়াল, লিকুইড গ্লাস, টাইলস — বাকিরা আগের ক্রমে
    public const APPEARANCE_ORDER = ['blue', 'navy', 'rose', 'material', 'glass', 'tiles', 'dynamic', 'fno', 'suite', 'apps', 'redwood', 'salesforce', 'linear', 'classic'];

    /**
     * ⭐ Managio বিক্রির পণ্য — চেহারার পাতায় কেবল এই পাঁচটা রূপ (মালিক, ১৫ ডিসেম্বর ২০২৬: "ইউবস, ইউনিভার, ইউবস স্মার্ট,
     *   ম্যাটেরিয়াল এবং লিকুইড গ্লাস … বাকিগুলা হাইড করে ফেলো")। ABOS আর Adi-তে সব রূপ আগের মতো।
     */
    // ⭐ ১৬ ডিসেম্বর ২০২৬ (মালিক): "managio te rup থাকবে হচ্ছে 2টা, ইউবস আর ইউনিভার"
    public const MANAGIO_LOOKS = ['blue', 'navy'];

    /**
     * ⭐ ABOS আর Adi — কেবল এই সাতটা রূপ বাছা যায় (মালিক, ১৬ ডিসেম্বর ২০২৬: "ইউবস ইউনিভার, ইউবস স্মার্ট, ম্যাটেরিয়াল,
     *   লিকুইড গ্লাস, সাপ আর ডাইনামিক। বাকিগুলো হাইড করে দাও")। ⓘ লুকানো মানে বাছাইয়ে নেই; কারো আগে বাছা থাকলে সেটা চলে।
     */
    public const ABOS_LOOKS = ['blue', 'navy', 'rose', 'material', 'glass', 'tiles', 'dynamic'];

    /** @return list<string> এই ঘরে বাছাই করা যায় এমন রূপের চাবি */
    public static function offeredKeys(): array
    {
        $want = (array) config('abos.offered_looks', []);
        if ($want === []) {
            $want = config('abos.login_brand') === 'managio' ? self::MANAGIO_LOOKS : self::ABOS_LOOKS;
        }

        return array_values(array_intersect($want, self::keys()));
    }

    /** @return array<string, array<string, mixed>> চেহারার পাতায় যা দেখানো হয় — Managio-তে পাঁচটা, বাকি ঘরে সব */
    public static function offeredInAppearanceOrder(): array
    {
        return array_intersect_key(self::inAppearanceOrder(), array_flip(self::offeredKeys()));
    }

    /** @return array<string, array<string, mixed>> চেহারার পাতার ক্রমে সব রূপ */
    public static function inAppearanceOrder(): array
    {
        $all = self::all();
        $ordered = [];

        foreach (self::APPEARANCE_ORDER as $key) {
            if (isset($all[$key])) {
                $ordered[$key] = $all[$key];
            }
        }

        return $ordered + $all;
    }

    /**
     * ⭐ ABOS-এর নিজের খোলসের অংশ (মডিউল-বার, পাতার পথ) পরে কি না — navy আর মালিকের নীল প্যানেল।
     *
     * ⓘ নীল আর navy-র উপর দাঁড়ায় না (মালিক, ১৮ নভেম্বর ২০২৬ রাত: "আলাদা থিম") — নিজের `chrome/blue` ফাইল, নিজের রং; কেবল
     *   মডিউল-বার আর পাতার পথের সাধারণ উপাদান দুইজনেই পরে, যেমন প্রতিটা রূপ একই বোতাম পরে।
     */
    public static function wearsAbosShell(?string $key): bool
    {
        return in_array(self::clean($key), ['navy', 'blue'], true);
    }

    /** ⭐ বাঁয়ের মেনুর দল ভাঁজ করা যায় যে রূপগুলোয় — তিন ABOS রূপ (মালিক, ২০ নভেম্বর ২০২৬); [[menu-fold.js]]-এর `FOLD_LOOKS` একই */
    // ⓘ "ABOS" (navy) রূপেও — নমুনায় (মালিক ৬ ডিসেম্বর ২০২৬) দলের ছোট মাথার ডানে ⌄; একসাথে কাজের বার, জাবেদার ডান কলাম, মেইলের বার, মডিউলের ড্যাশবোর্ডও এই তালিকা পড়ে
    public const FOLD_MENU_LOOKS = ['rose', 'navy', 'blue'];

    /**
     * ⭐ ABOS-এর নিজের ড্যাশবোর্ড পরে যে রূপগুলো — তিন ABOS রূপ আর Glass ও Material (দুইটাও ABOS-এর নিজের নকশা বহন করে)।
     * ⓘ মালিক, ৭ ডিসেম্বর ২০২৬ (নমুনা dashboards-8-charts-7-dec "ঠিক আছে"): প্রথম পর্দায় বারোটা চার্ট, চারটা করে তিন সারি; বাকি সব নিচে।
     * ⛔ নকল রূপ (SAP, Dynamics, Odoo, Oracle …) হুবহু আসলের মতো — সেখানে এই সাজ নেই, কার্ডও আগের ছয়টাই।
     */
    public const OWN_DASHBOARD_LOOKS = ['rose', 'navy', 'blue', 'glass', 'material'];

    public static function wearsOwnDashboard(?string $key): bool
    {
        return in_array(self::clean($key), self::OWN_DASHBOARD_LOOKS, true);
    }

    /** ⓘ এই অনুরোধের মানুষটির রূপ — প্রিভিউ আর নিজের বানানো রূপও তার মূল রূপ ধরে ([[LookRegistry::lookFor()]]) */
    public static function viewerWearsOwnDashboard(): bool
    {
        return self::wearsOwnDashboard(LookRegistry::lookFor(LookPreview::orChosen(auth()->user()?->ui)));
    }

    /**
     * ⛔ যে রূপে তিনটা এক করা মডিউল (হিসাব ও অর্থ, বিক্রয়, ক্রয়) **আলাদাই** থাকে — SAP (`tiles`) আর Dynamic।
     * ⓘ মালিক, ২০ নভেম্বর ২০২৬: "সাপ এবং ডাইনামিকের রূপ 100% মানে 100% অরিজিনাল … এর বাইরে কোনো কথা নাই"।
     *   এই দুই রূপে মেনু, টালি, ড্রপডাউন, ড্যাশবোর্ড — সব এক করার আগের মতো ([[MenuBuilder::forUser()]], [[MenuLook::data()]])।
     */
    public const MODULES_APART_LOOKS = ['tiles', 'dynamic'];

    public static function keepsModulesApart(?string $key): bool
    {
        return in_array(self::clean($key), self::MODULES_APART_LOOKS, true);
    }

    /** ⓘ এই অনুরোধের মানুষটির রূপে কি মডিউল আলাদা — প্রিভিউ আর নিজের বানানো রূপও তার মূল রূপ ধরে ([[LookRegistry::lookFor()]]) */
    public static function viewerKeepsModulesApart(): bool
    {
        // ⓘ এক অনুরোধে একবার — মেনুর প্রতিটা সারি [[MenuLook::data()]] ডাকে, আর প্রিভিউ থাকলে প্রতিবার ডাটাবেসে যেত
        $attributes = request()->attributes;
        $user = auth()->user();
        $memo = 'ui.modules_apart.'.($user?->getAuthIdentifier() ?? 'guest').'.'.($user?->ui ?? '');

        if (! $attributes->has($memo)) {
            $attributes->set($memo, self::keepsModulesApart(LookRegistry::lookFor(LookPreview::orChosen($user?->ui))));
        }

        return (bool) $attributes->get($memo);
    }

    /**
     * ⭐ বাঁয়ের মেনুর দলের মাথা বোতাম (দলের চিহ্ন + নাম, চাপলে খোলে/বন্ধ) কি না — কেবল তিন ABOS রূপে।
     *
     * ⓘ SAP, Dynamic আর বাকি রূপে আগের `<p>` মাথাই, পিক্সেলে একই (মালিক, ১৯ নভেম্বর ২০২৬: "SAP + D365 হুবহু, আর কিছু নড়বে না")।
     */
    public static function foldsMenuGroups(?string $key): bool
    {
        return in_array(self::clean($key), self::FOLD_MENU_LOOKS, true);
    }

    /**
     * ⭐ বাঁয়ের মেনুর মাথায় মডিউলের রঙিন চিহ্ন আর বড় নাম (Fluent/Lightning) — কেবল "ABOS" (rose) রূপে (মালিক, ২০ নভেম্বর ২০২৬,
     * "চ. আন্তর্জাতিক ok", আর একই দিনের সংশোধন: Navy আর Blue আগের মতো)।
     */
    public static function wearsModuleHead(?string $key): bool
    {
        return in_array(self::clean($key), ['rose', 'navy'], true);
    }

    /**
     * ⭐ বাঁয়ের মডিউল-রেল — `icons` (আজকের সবাই) বা `none` (কেবল "ABOS", ১৯ নভেম্বর ২০২৬)।
     *
     * ⓘ `none`-এ রেলটা **আঁকাই হয় না** ([[shell.sidebar]]); মডিউল বদলের পথ তখন রূপের নিজের — "ABOS"-এ মেনুর নিচের তালিকা
     * ([[chrome/rose.blade.php]]-এর `rail-foot`) আর উপরের রঙিন ⊞ ([[shell.launcher]] সেই তালিকাই খোলে)।
     * ⓘ ঘরটা কেবল যে রূপ চায় তার সারিতে — অনুপস্থিতি মানে আজকের আচরণ।
     */
    public static function moduleRail(?string $key): string
    {
        return self::all()[self::clean($key)]['rail'] ?? 'icons';
    }

    /**
     * ⭐ পাতার মাথার সারি — `modulebar` (ABOS-এর মডিউল-বার আর পাতার পথ), `crumbs` (বাকিদের breadcrumb) বা `none`।
     *
     * ⓘ ঘর না থাকলে আগের নিয়ম: [[wearsAbosShell()]] হলে মডিউল-বার, নইলে breadcrumb। "ABOS"-এর নমুনায় দুইটার একটাও নেই।
     */
    public static function pathBar(?string $key): string
    {
        $look = self::clean($key);

        return self::all()[$look]['pathbar'] ?? (self::wearsAbosShell($look) ? 'modulebar' : 'crumbs');
    }

    /**
     * ⭐ নিচের বারের চলন্ত নোটিশের আগে রূপের নিজের চিহ্ন বসে কি না — "ABOS" (১৯ নভেম্বর ২০২৬) আর ABOS Navy (২৩ নভেম্বর ২০২৬)।
     * ⛔ মালিকের নিয়ম (১৯ নভেম্বর ২০২৬): অন্য রূপের নকশা এক পিক্সেলও বদলাবে না — তাই অন্যদের বেলায় জায়গাটা ডাকাই হয় না।
     */
    public static function tickerTag(?string $key): bool
    {
        return (self::all()[self::clean($key)]['ticker'] ?? 'plain') === 'tag';
    }

    /**
     * ⭐ হোমের পাতা — `board` (গোটা-ব্যবসার বোর্ড, `workspace.home-abos`) কেবল "ABOS"-এ; বাকি সবার আগের হোম হুবহু
     * (`workspace.home`, bf90c405b-এর মতো)। ⛔ মালিকের নিয়ম (১৯ নভেম্বর ২০২৬): অন্য রূপের নকশা এক পিক্সেলও বদলাবে না।
     */
    public static function home(?string $key): string
    {
        return self::all()[self::clean($key)]['home'] ?? 'classic';
    }

    public static function panelIsDark(?string $key): bool
    {
        return (self::all()[self::clean($key)]['panel'] ?? 'light') === 'dark';
    }

    public static function nav(?string $key): string
    {
        return self::all()[self::clean($key)]['nav'];
    }

    /**
     * উপরের দ্বিতীয় পটিতে কী বসে — মডিউলের তালিকা, না চলতি মডিউলের মেনু।
     *
     * ── কেন এটা একটা মাত্রা, একটা `if` নয় ───────────────────────────
     * ২৮ আগস্ট ২০২৬-এ মালিক স্ক্রিনশট পাঠিয়ে বলেছেন: *"ekhane menu
     * asar kotha modiule asteche"*। ঠিকই বলেছেন। `apps` মানে Odoo, আর
     * Odoo-তে ওই পটিতে থাকে **চলতি অ্যাপের নিজের মেনু** — Customers,
     * Vendors, Reporting, Configuration। অ্যাপের তালিকা থাকে ওয়াফলের
     * পিছনে, আর ওটা আমাদেরও আছে (`data-app-launcher`)। আমরা দুইটা
     * উল্টে বসিয়েছিলাম, ফলে মডিউলের নাম দুই জায়গায় আর মেনু কোথাও না।
     *
     * ── কিন্তু সবগুলোর উত্তর এক নয় ──────────────────────────────────
     * NetSuite-এর উপরের পটি **সত্যিই** মডিউলের তালিকা (Activities ·
     * Transactions · Lists · Reports), আর Fiori-তে মডিউল বদলের আর
     * কোনো পথ নেই। ওদের জন্য `modules`-ই সঠিক — একই কোডে একটা `if
     * ($look === 'apps')` বসালে ওই সত্যিটা হারিয়ে যেত, আর পরের যে কেউ
     * ভাবতেন এটা খামখেয়াল।
     *
     * তিনটা মান:
     *
     * - `modules`  — এগারোটা মডিউল আড়াআড়ি, প্রতিটার নিচে তার তালিকা।
     *                Fiori · NetSuite · ক্লাসিক।
     * - `sections` — চলতি মডিউলের ছয়টা ভাগ (মাস্টার · লেনদেন · অনুমোদন
     *                · প্রতিবেদন · সেটিংস)। Odoo।
     * - `none`     — পটিটাই নেই। রেল-রূপগুলো (মেনু বাঁয়ে), আর
     *                Salesforce — ওর নিজের শেল ইতিমধ্যেই অবজেক্ট-ট্যাব
     *                আঁকে (`data-sf-apptabs`), তাই দ্বিতীয় একটা পটি
     *                হত Lightning-এ যা নেই তাই।
     *
     * `none` ঘোষণা করা রূপে পটিটা **আঁকাই হয় না** — খালি বসে থাকে না।
     */
    public static function topnav(?string $key): string
    {
        return self::all()[self::clean($key)]['topnav'];
    }

    /**
     * কাগজের ধাপগুলো উপরে একটা পটিতে দেখানো হয় কি না।
     *
     * ── কেন কেবল `dynamic`-এ ────────────────────────────────────────
     * শেভরন ব্যান্ড Dynamics 365-এর নিজস্ব — DMS-এর রূপের ঘোষণাতেও
     * ওটাই `dynamic`-এর signature বলে লেখা: "a real chevron bar
     * (clip-path, not borders) carrying a count and a total per stage"।
     *
     * ২৯ আগস্ট ২০২৬-এ মালিক বললেন নকলটা ঠিক হয়নি। মিলিয়ে দেখা গেল
     * রং ও কাঠামো ঠিকই ছিল — নেভি হেডার, Fluent-এর `#F5F5F5` সাইট
     * ম্যাপ, নিচে এরিয়া-সুইচার — **কেবল তীরগুলোই ছিল না**, আর ওটাই
     * D365 দেখলে চোখে পড়ে।
     *
     * অন্য রূপে বসালে ওটা আর নকল থাকত না, সাজসজ্জা হয়ে যেত: Odoo বা
     * Fiori-তে এমন কোনো পটি নেই।
     */
    public static function band(?string $key): string
    {
        return self::all()[self::clean($key)]['band'];
    }

    /**
     * এই পর্দার কাজগুলো কোথায় বসে — পাতার ভেতরে, না নিজের একটা পটিতে।
     *
     * ── কেন এটাও PHP-তে, `nav()`-এর মতোই ────────────────────────────
     * একই কারণে: জায়গা markup-এর কথা। D365 ও Fiori শিরোনাম ও বোতাম
     * একটা **পুরো-চওড়া পটিতে** রাখে, পাতার লেখার কলামের বাইরে; Odoo
     * ও Redwood ওগুলো পাতার ভেতরেই রাখে, লেখার সাথে এক প্রান্তে।
     *
     * CSS দিয়ে একটা এলিমেন্টকে তার কলামের বাইরে বের করা যায় না —
     * ওটা DOM-এ কোথায় বসে তার উপর নির্ভর করে।
     *
     * ── পাতাগুলোকে কিছু বদলাতে হয়নি, আর সেটাই আসল কথা ───────────────
     * ১০৪টা পর্দা তাদের শিরোনাম ও বোতাম `header` স্লটে পাঠায়, আগেও
     * পাঠাত। কেবল **শেল** ঠিক করে ওই স্লটটা কোথায় আঁকা হবে।
     *
     * এটাই "জায়গাটা শেলের সিদ্ধান্ত, পাতার নয়" — আর প্রমাণটা হল
     * এই বদলে একটাও পর্দার ফাইল ছোঁয়া লাগেনি।
     */
    public static function commands(?string $key): string
    {
        return self::all()[self::clean($key)]['commands'];
    }

    /**
     * ছাঁকনিগুলো নিজে থেকে দেখা যায়, না বোতামে খোলে।
     *
     * ── `toggle` — Filter By বোতাম, তারপর প্যানেল ─────────────────────
     * ন'টা রূপের ধরন। ছাঁকনি বেশিরভাগ সময় দরকার হয় না, তাই জায়গাটা
     * তালিকাকে দেওয়া হয় আর প্যানেলটা চাইলে খোলে।
     *
     * ── `bar` — পটিটা সবসময় খোলা ─────────────────────────────────────
     * কেবল Fiori। আর এটাই ফিওরির তালিকার পর্দার সবচেয়ে চেনা জিনিস:
     * উপরে ছাঁকনির একটা স্থায়ী পটি, তার নিচে ছক। SAP-তে ছাঁকনি
     * লুকানো থাকে না — ওটা পর্দার অংশ, আর ব্যবহারকারী আগে ছাঁকনি
     * ভরেন, তারপর তালিকা দেখেন।
     *
     * বারটা লুকিয়ে কেবল রং বদলালে যা দাঁড়ায় সেটা Fiori নয়।
     *
     * ── কেন এটা টোকেনে হয় না ─────────────────────────────────────────
     * `x-show` দিয়ে লুকানো-দেখানো আচরণ, CSS নয়। প্যানেলটা শুরুতেই
     * খোলা থাকবে কি না — সেটা Alpine-এর প্রাথমিক অবস্থার কথা, আর
     * ওটা markup-এ লেখা হয়।
     */
    public static function filters(?string $key): string
    {
        return self::all()[self::clean($key)]['filters'];
    }

    /**
     * ছাঁকনি বোতামের লেখা "ছাঁকনি" কি না (না হলে "Filter") — chips সাজে সবসময়; আর যে রূপ `filter_word` চায় ("ABOS", মালিক,
     * ৬ ডিসেম্বর ২০২৬)। ⓘ পাতা রূপের নাম জানে না — এই প্রশ্নটাই করে ([[EveryScreenObeysTheThemeTest]])।
     */
    public static function filterWord(?string $key): bool
    {
        $look = self::all()[self::clean($key)];

        return $look['filters'] === 'chips' || ($look['filter_word'] ?? false) === true;
    }

    /**
     * তালিকার শিরোনামটা কেবল শিরোনাম, না নিজেই একটা ড্রপডাউন।
     *
     * ── `title` — শিরোনাম শিরোনামই ────────────────────────────────────
     * ন'টা রূপের ধরন। সংরক্ষিত দৃশ্য বাছার বোতামটা তখন টুলবারের ডানে
     * বসে, বাকি নিয়ন্ত্রণগুলোর সাথে।
     *
     * ── `dropdown` — শিরোনামই তালিকা ──────────────────────────────────
     * কেবল Dynamics 365। D365-এর তালিকার পর্দার সবচেয়ে চেনা জিনিসটাই
     * এটা: উপরে বাঁয়ে লেখা "Active Accounts ⌄", আর ওটাতে ক্লিক করলেই
     * দৃশ্যের তালিকা নামে। শিরোনামটা **নাম নয়, নিয়ন্ত্রণ**।
     *
     * ── কেন এই মাত্রাটা সবার শেষে যোগ হলো ────────────────────────────
     * ২৭ অগাস্ট ২০২৬-এ প্রথমে এটা বাদ দেওয়া হয়েছিল, আর কারণটা লিখেও
     * রাখা হয়েছিল: ড্রপডাউনে **রাখার মতো কিছু** ছিল না। সংরক্ষিত দৃশ্য
     * বলে কোনো জিনিসই ছিল না, তাই ওটা হত একটাই আইটেমের মৃত বোতাম।
     *
     * পরে জিনিসটা বানানো হলো ([[SavedView]]), আর তখন চেহারাটারও মানে
     * দাঁড়াল। ক্রমটা উল্টো হলে ফলটা হত একটা সুন্দর দেখতে খালি মেনু।
     */
    public static function views(?string $key): string
    {
        return self::all()[self::clean($key)]['views'];
    }

    /**
     * রেকর্ডের পাতায় অন্য মডিউলের তথ্যগুলো কীভাবে বসে।
     *
     * ── `facts` — তথ্যের সারি ─────────────────────────────────────────
     * ন'টা রূপের ধরন। "শেষ কেনা · ১২ আগস্ট" পাতার বাকি ঘরগুলোর সাথেই
     * বসে, কারণ ওটা তথ্য — নিয়ন্ত্রণ নয়।
     *
     * ── `smartbuttons` — ওডুর নিজের জিনিস ─────────────────────────────
     * কেবল Odoo। রেকর্ডের **মাথায়** একসারি ঘর: বড় করে সংখ্যা, নিচে
     * ছোট করে নাম, আর ক্লিক করলে ওই তালিকায় নিয়ে যায়। "৩টা চালান"
     * দেখে সরাসরি চালানের তালিকায় পৌঁছানো — এটাই ওডুর রেকর্ড-পাতার
     * সবচেয়ে চেনা জিনিস, আর CSS দিয়ে ওটা আনা যায় না: ঘরগুলো পাতার
     * **অন্য জায়গায়** বসে।
     *
     * ── যেটার ঠিকানা নেই, সেটা বোতাম নয় ──────────────────────────────
     * সব তথ্যের ঠিকানা থাকে না। smartbuttons মোডেও ওগুলো একই মাপের ঘর
     * পায়, কিন্তু বোতামের চেহারা পায় না — নাহলে পর্দায় আবার একটা
     * মৃত বোতাম তৈরি হত, আর আজ সারাদিন ঠিক ওগুলোই সরানো হয়েছে।
     */
    public static function record(?string $key): string
    {
        return self::all()[self::clean($key)]['record'];
    }

    /**
     * লম্বা রেকর্ডের ভেতরে চলাফেরা কীভাবে হয়।
     *
     * ── `plain` — স্ক্রল করেই ─────────────────────────────────────────
     * ন'টা রূপের ধরন। পাতাটা উপর থেকে নিচে পড়া হয়, আর সেটাই যথেষ্ট।
     *
     * ── `anchors` — ফিওরির object page ────────────────────────────────
     * কেবল SAP Fiori। লম্বা রেকর্ডের মাথায় একটা সরু পটি বসে যাতে
     * পাতার প্রতিটা অংশের নাম থাকে, আর নামে ক্লিক করলে ওই অংশে চলে
     * যায় — পাতা না ছেড়েই।
     *
     * ফিওরির object page-এর এটাই সবচেয়ে চেনা জিনিস, আর একটা বিশ-হাত
     * লম্বা চালানের পাতায় এটা সাজসজ্জা নয়, কাজের।
     *
     * ── কেন এটা `record`-এর সাথে এক করা হয়নি ─────────────────────────
     * দুইটা আলাদা প্রশ্ন। `record` বলে **অন্য মডিউলের তথ্য** কোথায়
     * বসবে; এটা বলে **এই পাতার নিজের অংশগুলোর** ভেতরে কীভাবে চলাচল
     * হবে। ফিওরি প্রথমটায় ন'জনের সাথে একমত, দ্বিতীয়টায় একা — এক
     * করলে ওই দুইটা সিদ্ধান্ত আর আলাদা করা যেত না।
     */
    public static function sections(?string $key): string
    {
        return self::all()[self::clean($key)]['sections'];
    }

    /**
     * এই রূপটা কি পর্দার **বিন্যাস** বদলায়, না কেবল রং।
     *
     * ── কেন প্রশ্নটা পর্দায় তোলা দরকার ───────────────────────────────
     * চেহারার পাতায় দশটা কার্ড একই গ্রিডে বসে, আর দেখে বোঝার উপায়
     * নেই কোনটা কী করবে। Navy বাছলে কেবল রং বদলাবে, Apps বাছলে গোটা
     * শেলটাই — সাইডবার উধাও, উপরে বেগুনি বার, লঞ্চার শিট। দুইটাকে
     * একইভাবে দেখানো মানে **বাছাইটাই আন্দাজে করানো**।
     *
     * ── কেন দুইটা শর্ত, একটা নয় ─────────────────────────────────────
     * প্রথম ভাবনা ছিল কেবল ঘোষিত চতুষ্টয় (`nav`·`commands`·`filters`·
     * `views`) ডিফল্টের সাথে মেলানো। তাতে **Redwood ভুল দলে পড়ত**:
     * তার চতুষ্টয় হুবহু Navy-র সমান, অথচ সে একটা ৪px ইটরঙা পটি আর
     * টালির স্প্রিংবোর্ড আঁকে।
     *
     * অর্থাৎ ঘোষণাটাই পুরো গল্প নয় — নিজস্ব markup-ও বিন্যাসের অংশ।
     * ঠিক এই ভুলটাই আজ সারাদিনের বিষয়:
     * [[AClonePromisedAShapeAndDrewAnotherTest]]।
     *
     * ── কেন `view()->exists()`, কোনো তালিকা নয় ───────────────────────
     * `chrome.blade.php` নিজেও ঠিক এই যাচাইটাই করে ঠিক করে কোন ফাইলটা
     * ডাকবে। একই প্রশ্নের দুইটা উত্তর থাকলে একদিন একটা বদলাত আর অন্যটা
     * থেকে যেত — আর তখন পর্দায় লেখা থাকত এক, আঁকা হত আরেক।
     */
    public static function changesArrangement(?string $key): bool
    {
        $look = self::clean($key);

        // ⭐ রূপ নিজে দল বললে সেটাই — নীল প্যানেলের নিজের খোলস আছে, তবু সে Rose-এর পাশে "একই সাজ, আলাদা রং" (মালিক, ১৮ নভেম্বর ২০২৬)
        if (($group = self::all()[$look]['group'] ?? null) !== null) {
            return $group === 'shape';
        }

        if (view()->exists('components.shell.chrome.'.$look)) {
            return true;
        }

        $shape = static fn (string $k): array => array_map(
            static fn (string $part): string => self::all()[$k][$part],
            ['nav', 'commands', 'filters', 'views'],
        );

        return $shape($look) !== self::PLAIN_ARRANGEMENT;
    }

    /**
     * সাদামাটা বিন্যাস — যার সাথে মিললে রূপটা "কেবল রং"।
     *
     * ── কেন এটা আর `DEFAULT` নয় ─────────────────────────────────────
     * এতদিন তুলনাটা হত ডিফল্ট রূপের (`navy`) সাথে, আর সেটা তখন কাজ
     * করত কারণ navy নিজেই ছিল সাদামাটা।
     *
     * ৪ সেপ্টেম্বর ২০২৬-এ navy নিজের `chips` ছাঁকনি আর নিজের খোলস
     * পেয়েছে — অর্থাৎ সে আর মানদণ্ড নয়, সে এখন একটা **সাজ**। ⛔ তাতে
     * প্রতিটা অন্য রূপ "ডিফল্টের চেয়ে আলাদা" হয়ে গিয়েছিল, আর চেহারার
     * পাতায় *"কেবল রং"* শিরোনামটা খালি পড়ে ছিল।
     *
     * ⚠️ ধরা পড়েছে ওই খালি দলটার পাহারায় —
     * [[AClonePromisedAShapeAndDrewAnotherTest]] — কোড পড়ে নয়।
     *
     * ⭐ তাই মানদণ্ডটা এখন কোনো রূপ নয়, লেখা চারটা মান: রেল · ইনলাইন
     * কমান্ড · চাপলে-খোলা ছাঁকনি · শিরোনামে দৃশ্য। ⓘ কোনো রূপ
     * সাদামাটা থাকা বন্ধ করলেও এই তুলনাটা আর নড়বে না।
     */
    private const PLAIN_ARRANGEMENT = ['rail', 'inline', 'toggle', 'title'];

    /*
     * ── নিচের চারটা: শুধু একটা রূপ যেগুলো চায় ──────────────────────
     *
     * ⚠️ এগুলো `all()`-এর সব সারিতে নেই — কেবল `navy`-তে। কারণ
     * [[TheOtherNineLooksWereNotTouchedTest]] ন'টা রূপের গোটা অ্যারে
     * হুবহু মেলায়, আর নতুন ঘর সবার মধ্যে বসালে ন'টাই "বদলে গেছে"
     * হত — মালিকের নির্দেশের বিপরীত।
     *
     * ⭐ তাই পড়ার সময় অনুপস্থিতিই স্বাভাবিক, আর ডিফল্ট মানে **"এই
     * জিনিসটা এই রূপে নেই"**। ⓘ ফল: নতুন কোনো রূপ কিছুই না বললে সে
     * আজকের আচরণই পায়, আর একটা ঘর যোগ করা মানে ইচ্ছাকৃত সিদ্ধান্ত।
     */

    /**
     * খোলসের গড়ন — `stacked` (আজকের সবাই) বা `split`।
     *
     * `split`-এ বাঁ পাশটা উপর থেকে নিচ পর্যন্ত অখণ্ড, আর টপবার-ফুটার
     * কেবল কাজের কলামের উপরে বসে।
     */
    public static function shell(?string $key): string
    {
        /*
         * ⏳ পড়বে `layouts/app.blade.php` ও `shell/chrome/navy.blade.php`
         * — ৪ সেপ্টেম্বর ২০২৬-এ ঘরটা বসেছে, খোলসটা তার পরের ধাপ।
         *
         * ⚠️ ততক্ষণ এটা ঘোষণা মাত্র, আচরণ নয় — আর সেটা এখানে লেখা
         * থাকা দরকার। ⓘ এই ফাইলের প্রতিটা ঘর দেখতে একরকম, তাই
         * "আজ কাজ করে" আর "কাজ করবে" আলাদা করে না বললে পরের জন
         * ষোলোটাকেই জীবন্ত ভাববেন।
         */
        return self::all()[self::clean($key)]['shell'] ?? 'stacked';
    }

    /**
     * তালিকার নিচে স্থির যোগফলের পট্টি — `none` বা `totals`।
     *
     * ⓘ পর্দা কেবল **তার যোগফলগুলো ঘোষণা করে**; দেখানো হবে কি না সেটা
     * এই মেথডটা বলে। ⚠️ তাই "পর্দা তার রূপ জানে না" নিয়মটা ভাঙে না —
     * প্রশ্নটা করে খোলস, পর্দা নয়।
     */
    public static function listFoot(?string $key): string
    {
        // ⏳ পড়বে `chrome/navy.blade.php`-এর ফুটার region — এখনো নয়
        return self::all()[self::clean($key)]['listfoot'] ?? 'none';
    }

    /**
     * কীবোর্ড — `none` বা `keys`।
     *
     * ⛔ `keys` মানে **শর্টকাট চালু আর হিন্ট দেখানো, দুইটাই**। একটা
     * ছাড়া অন্যটা নয়: হিন্ট ছাড়া শর্টকাট কেউ খুঁজে পান না, আর শর্টকাট
     * ছাড়া হিন্ট একটা মিথ্যা প্রতিশ্রুতি।
     */
    public static function hints(?string $key): string
    {
        // ⏳ পড়বে কীবোর্ড স্তর ও ফুটারের হিন্ট সারি — এখনো নয়
        return self::all()[self::clean($key)]['hints'] ?? 'none';
    }

    /**
     * তালিকার মাথার ট্যাব — `none` বা `strip`।
     *
     * ⓘ ট্যাবগুলো নতুন ছাঁকনি নয়, সংরক্ষিত দৃশ্যেরই দৃশ্যমান রূপ।
     */
    public static function tabs(?string $key): string
    {
        /*
         * ⏳ পড়বে `x-ui.view-strip` — এখনো নয়।
         *
         * ⚠️ এখানে আগে `stage-strip` লেখা ছিল, আর **সেটা ভুল**। দুইটা
         * সম্পূর্ণ আলাদা জিনিস, আর নিজেরাই তা বলে
         * (`stage-strip.blade.php`-এর মাথায়):
         *
         *     stage-strip   কাগজের ধাপ · গোনা **ও টাকা**
         *     view-strip    সংরক্ষিত দৃশ্য · গোনা · টাকা নেই
         *
         * ⓘ ট্যাবগুলো সংরক্ষিত দৃশ্যের দৃশ্যমান রূপ, কাগজের ধাপ নয় —
         * তাই `view-strip`।
         */
        return self::all()[self::clean($key)]['tabs'] ?? 'none';
    }

    /**
     * এই চেহারার সাথে যে রংটা মানায়।
     *
     * ── সুপারিশ, চাপিয়ে দেওয়া নয় ────────────────────────────────────
     * চেহারা খোলসটা ঠিক করে, অ্যাকসেন্ট কাজের রং — দুইটা আলাদা বাছাই,
     * আর দুইটাই ব্যবহারকারীর। কিন্তু নকলগুলো তাদের নিজের রঙেই চেনা
     * যায়: Odoo-র বেগুনি বোতাম, ক্লাসিকের অ্যাম্বার। রূপ বাছার সময়
     * তাই এই রংটা বসে যায়, আর ব্যবহারকারী তখনই অন্যটা বাছতে পারেন।
     *
     * চাপিয়ে দিলে চেহারার পাতার রঙের সারিটা মৃত হয়ে যেত; কিছুই না
     * করলে Apps বাছার পর বেগুনি খোলসে নীল বোতাম বসত। সুপারিশটা
     * দুইটার মাঝের সৎ উত্তর।
     */
    public static function accent(?string $key): string
    {
        return self::all()[self::clean($key)]['accent'];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /**
     * অচেনা মান এলে ক্লাসিক।
     *
     * ── কেন এই ছাঁকনিটা দরকার ───────────────────────────────────────
     * কলামটা একটা string। কেউ যদি সরাসরি ডাটাবেসে `odoo` বসিয়ে দেন,
     * বা একটা চেহারা কোনোদিন বাদ দেওয়া হয়, তখন `<html data-ui="odoo">`
     * বসত — যার কোনো টোকেন নেই। ফলে পাতাটা আঁকা হত রংহীন, মাপহীন,
     * আর দেখে মনে হত CSS লোডই হয়নি।
     *
     * ভুল মানে ভাঙা পর্দা নয়, ভুল মানে ডিফল্ট।
     */
    public static function clean(?string $key): string
    {
        return in_array($key, self::keys(), true) ? $key : self::DEFAULT;
    }
}
