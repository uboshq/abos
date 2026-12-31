<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | ব্যাকআপ
    |--------------------------------------------------------------------------
    |
    | সার্ভার অফিসের একটা মেশিন, ক্লাউড ক্লাস্টার নয়। একটা ডিস্ক ফেল করলে
    | প্রতিষ্ঠানের পুরো হিসাব শেষ — কার কাছে কত পাওনা, কাকে কত দিতে হবে,
    | কেউ বলতে পারবে না। তাই ব্যাকআপ কোনো ঐচ্ছিক ফিচার নয়।
    |
    */

    'backup' => [

        // ডাম্পগুলো কোথায় জমবে (storage/ এর ভেতরে নয় — storage নিজেও
        // ব্যাকআপের অংশ, আর ব্যাকআপ নিজের ভেতরে নিজেকে রাখতে পারে না)
        'path' => env('ABOS_BACKUP_PATH', storage_path('../backups')),

        /*
         * দ্বিতীয় গন্তব্য — অন্য ডিস্ক, নেটওয়ার্ক ড্রাইভ বা পেনড্রাইভ।
         *
         * একই ডিস্কে রাখা ব্যাকআপ ডিস্ক ফেল করলে ব্যাকআপও নিয়ে যায়।
         * খালি রাখলে সতর্কবার্তা আসে, কাজ থামে না — কারণ একটা ব্যাকআপ
         * শূন্যের চেয়ে ভালো।
         */
        'mirror' => env('ABOS_BACKUP_MIRROR'),

        // ⭐ সার্ভারের বাইরে যাওয়া কপির তালার চাবি ([[BackupSeal]]) — খালি = তালা বন্ধ; বানায় `php artisan abos:backup-key`।
        // ⛔ হারালে তালা দেওয়া কপি আর খোলে না: চাবি সার্ভারের বাইরেও রাখুন, কপির সাথে নয়।
        'key' => env('ABOS_BACKUP_KEY'),

        // কত দিনের ডাম্প রাখা হবে। পুরনোগুলো নিজে থেকে মুছবে, নাহলে
        // ডিস্ক ভরে গিয়ে একদিন ব্যাকআপ নেওয়াই বন্ধ হত।
        'keep_days' => (int) env('ABOS_BACKUP_KEEP_DAYS', 30),

        // রোজ রাতে — অফিস বন্ধ থাকার সময়
        'daily_at' => env('ABOS_BACKUP_AT', '01:30'),

        /*
         * mysqldump কোথায়।
         *
         * Laragon-এ এটা PATH-এ থাকে না, আর না পেলে ব্যাকআপ নীরবে ব্যর্থ
         * হওয়ার চেয়ে স্পষ্ট করে বলা ভালো — নীরব ব্যর্থতা মানে ছয় মাস পর
         * জানা যাবে যে একটাও ব্যাকআপ নেই।
         */
        'mysqldump' => env('ABOS_MYSQLDUMP', 'mysqldump'),
        'mysql' => env('ABOS_MYSQL', 'mysql'),

        /*
         * শেল থাকলেও বিশুদ্ধ PHP-র পথে যেতে বাধ্য করা।
         *
         * ⓘ দুইটা কারণে এটা আছে, আর দুইটাই আসল:
         *
         * ১. ⭐ **পরীক্ষা করার জন্য** — লাইভের পথটা (`proc_open` বন্ধ)
         *    এই মেশিনে নকল না করতে পারলে ঐ পথটা অপ্রমাণিত থেকে যেত।
         *    ⚠️ আর আজকের রোগটাই ছিল অপ্রমাণিত পথ: ছয় দিন `DONE`।
         *
         * ২. যেখানে `mysqldump` আছে কিন্তু সংস্করণ মেলে না, সেখানে
         *    হাতে করে নিরাপদ পথটা বেছে নেওয়ার উপায় থাকা দরকার।
         */
        'force_php' => (bool) env('ABOS_BACKUP_FORCE_PHP', false),
    ],

    /*
     * ইমেইল বদলানোর লিংকটা কত মিনিট বাঁচে।
     *
     * ⓘ পাসওয়ার্ড রিসেটের মতোই ৬০ — ⚠️ দুই জায়গায় দুই মেয়াদ থাকলে
     * মানুষ একটা মনে রাখতেন আর অন্যটায় ঠকতেন। ⛔ সংখ্যাটা চিঠিতেও
     * হাতে লেখা নেই; ওখানে এই ঘরটাই পড়া হয়, নাহলে একদিন এটা বদলে
     * চিঠিটা মিথ্যা বলত।
     */
    'email_change_expire' => (int) env('ABOS_EMAIL_CHANGE_EXPIRE', 60),

    /*
     * Content-Security-Policy-র সুইচ — `on` বা `off`।
     *
     * ── ⛔ কেন এখানে, মিডলওয়্যারে `env()` নয় — ২৭ সেপ্টেম্বর ২০২৬ ──────
     * ডিপ্লয় কনফিগ ক্যাশ করে, আর তারপর `.env` আর পড়া হয় না — কনফিগ
     * ফাইলের বাইরে `env()` তখন কেবল ডিফল্ট ফেরত দেয়। ⚠️ মিডলওয়্যার
     * সরাসরি `env('ABOS_CSP')` পড়ত, তাই লাইভে `off` দিলেও কিছুই ঘটত না —
     * আর ঠিক যেদিন সুইচটা লাগত (কোনো পর্দা ভাঙছে), সেদিনই সেটা মৃত।
     * পাহারা: [[TheCspSwitchVanishedUnderConfigCacheTest]]।
     */
    'csp' => env('ABOS_CSP', 'on'),

    /*
     * গভীর স্বাস্থ্য-পরীক্ষা (`/health`) — [[App\Http\Controllers\HealthController]]।
     */
    'health' => [
        /*
         * স্টোরেজের ডিস্কে অন্তত এত মেগাবাইট খালি না থাকলে "অসুস্থ"।
         *
         * ⓘ ১ GB: রাতের ডাম্প, লগ আর সেশন ফাইল সবই এই ডিস্কে লেখে। ⚠️
         * ডিস্ক ভরে গেলে প্রথমে নীরবে ব্যাকআপ থামে, তারপর লগইনই বন্ধ হয় —
         * তাই ভরে যাওয়ার **আগে** লাল হওয়াটাই কাজের।
         */
        'min_free_mb' => (int) env('ABOS_HEALTH_MIN_FREE_MB', 1024),
    ],

    /*
     * লাইসেন্স — মালিকের সিদ্ধান্ত, ২২ সেপ্টেম্বর ২০২৬।
     *
     * ── ⭐ কেবল **পাবলিক** চাবি, আর সেটা নিরাপদ ─────────────────────
     * এই চাবি দিয়ে সই **যাচাই** করা যায়, **বানানো** যায় না। ⓘ তাই
     * এটা কোডে থাকা কোনো ঝুঁকি নয় — প্রতিটা ক্রেতার সার্ভারে এটা
     * থাকবেই, আর থাকতেই হবে।
     *
     * ⛔ গোপন চাবিটা এখানে **কোনোদিন আসবে না** — রিপোতে নয়, `.env`-এ
     * নয়, কোনো সার্ভারে নয়। ⚠️ ওটা কেবল মালিকের কাছে; হারালে নতুন
     * লাইসেন্স ইস্যু করা যায় না (পুরনোগুলো চলতে থাকে), আর ফাঁস হলে
     * তালাটার আর কোনো মানে থাকে না।
     *
     * ── ⚠️ কেন `env()` দিয়ে, কোডে হাতে লেখা নয় ──────────────────────
     * চাবি বদলাতে হলে (ফাঁস হলে) কোড আপডেট না দিয়েও বদলানো যায়।
     * ⓘ আর ডিফল্ট খালি — খালি মানে **কোনো কাগজই যাচাই হয় না**, তাই
     * ব্যবস্থাটা তালাবদ্ধ থাকে, খোলা নয়।
     */
    'licence' => [
        'public_key' => env('ABOS_LICENCE_PUBLIC_KEY', ''),

        /*
         * ⛔ তালাটা কি সত্যিই আটকাবে?
         *
         * ⚠️ ডিফল্ট `false`, আর সেটা ইচ্ছাকৃত: আজ পর্যন্ত কোনো
         * ইনস্টলে লাইসেন্স ফাইল নেই, তাই `true` দিলে **এই মুহূর্তে
         * প্রতিটা সার্ভার তালাবদ্ধ** হয়ে যেত — মালিকেরটাসহ।
         *
         * ⓘ চাবি বসানো আর কাগজ ইস্যু করার পর এটা `true` করা হয়, আর
         * সেটা একটা সচেতন পদক্ষেপ — একটা ডিফল্ট নয়।
         */
        'enforced' => (bool) env('ABOS_LICENCE_ENFORCED', false),

        /*
         * ⭐ সংস্করণ — লাইসেন্সে কোন কোন মডিউল (সেলস ইন্টেলিজেন্সের পরিকল্পনা §১১ ধাপ ১; মালিক, ২৮ নভেম্বর ২০২৬)।
         *
         * ⓘ কাগজে `edition` লেখা থাকে (বা সরাসরি `modules` তালিকা); এখানে তার মানে। `null` = সব মডিউল (পুরো ABOS)।
         * ⓘ অপরিহার্য মডিউল (প্রশাসন) সব সংস্করণেই খোলা — নইলে কন্ট্রোল প্যানেলে ফেরার পথ থাকত না।
         * ⛔ "শুধু সেলস ইন্টেলিজেন্স": এন্ট্রির অনুমোদন (inbox), বার্তা, চ্যাট আর ব্যাকআপ সাথে — হিসাব, মজুদ, বিক্রি, ক্রয় নয়।
         *   ফোনেও একই তালিকা (নমুনা v4: "লাইসেন্সে শুধু সেলস ইন্টেলিজেন্স নিলে অ্যাপে শুধু এই অংশ দেখায়")।
         */
        'editions' => [
            'full' => null,
            'sales_intel' => ['sales_intel', 'approval', 'notification', 'messaging', 'backup'],
            /* ⭐ শুধু CRM (মালিক, ১৬ ডিসেম্বর ২০২৬: CRM আলাদা পণ্য — শুধু CRM, CRM+কমার্স, পুরো ABOS)। বিক্রি, পয়েন্ট বা
               পণ্যের পর্দা CRM-এর মেনুতে ধার-নেওয়া সারি হয়ে আসে, মূল মডিউল লাইসেন্সের বাইরে থাকে। */
            'crm' => ['crm', 'customer', 'approval', 'notification', 'messaging', 'mail', 'backup'],
            /* ⭐ শুধু ডিজিটাল কমার্স, আর কমার্স+CRM (মালিক, ১৬ ডিসেম্বর ২০২৬) — পণ্য, মজুদ, অর্ডার, গ্রাহকের পর্দা কমার্সের মেনুতে
               অতিথি সারি হয়ে আসে, মূল মডিউল লাইসেন্সে নয় ([[RefuseSwitchedOffScreens]]-এর ধার দেওয়া দরজা)। */
            'commerce' => ['commerce', 'approval', 'notification', 'messaging', 'mail', 'backup'],
            'commerce_crm' => ['commerce', 'crm', 'approval', 'notification', 'messaging', 'mail', 'backup'],
        ],
    ],

    /*
     * খতিয়ানের সিলের নিজের চাবি — নিরীক্ষা §৪, ২৮ সেপ্টেম্বর ২০২৬।
     *
     * ── ⛔ আগে কী ছিল ─────────────────────────────────────────────────
     * [[LedgerChain::hash()]] সিল বানাত `config('app.key')` দিয়ে। ⚠️ কিন্তু
     * `APP_KEY` সেশন, কুকি আর এনক্রিপ্ট করা ঘরও খোলে, আর ওটা ঘোরানো
     * একটা স্বাভাবিক নিরাপত্তা-কাজ।
     *
     * ⛔ ঘোরানোর পরদিন খাতার প্রতিটা সিল ভুল হত, আর যাচাই বলত পুরো খাতা
     * ভাঙা। ⓘ তার চেয়েও খারাপ: তখন *"কেউ বদলেছে"* আর *"আমরা চাবি
     * ঘুরিয়েছি"* একই চেহারায় আসত — অথচ শিকলটার পুরো মূল্য ঐ পার্থক্যে।
     *
     * ── ⭐ সংস্করণ কেন লাগে ───────────────────────────────────────────
     * চাবি একদিন বদলাবেই। ⓘ প্রতিটা সারি মনে রাখে কোন সংস্করণে তাকে
     * সিল করা হয়েছিল (`ledger_entries.seal_version`), তাই পুরোনো সারি
     * পুরোনো চাবিতেই যাচাই হয়, আর চাবি বদলানো কোনো "সব নতুন করে সিল
     * দাও" কাজ নয়।
     *
     * ── ⚠️ খালি থাকলে পুরোনো আচরণ, আর সেটা ইচ্ছাকৃত ──────────────────
     * ডিফল্ট খালি। ⓘ খালি মানে নতুন সারিও সংস্করণ ১-এ (`APP_KEY`) সিল
     * হয়, অর্থাৎ আজকের আচরণ অটুট। ⛔ এখানে "খালি হলে থেমে যাও" করা
     * যায় না: তাতে চাবি বসানোর আগে কোনো খাতাই লেখা যেত না, আর একটা
     * ডিপ্লয়ে গোটা ব্যবসা থেমে যেত।
     *
     * ⚠️ তাই এটা **অর্ধেক-চালু** অবস্থা, আর সেটা লুকানো নেই:
     * [[LedgerChain::verify()]] বলে দেয় কোন সংস্করণের চাবি নেই, আর সেটা
     * "ভাঙা" থেকে আলাদা করে জানায়।
     *
     * ⛔ চাবিটা কাগজে থাকে, কোনো রিপোতে নয় — মালিকের সিদ্ধান্ত,
     * ২৭ সেপ্টেম্বর ২০২৬।
     */
    /* সুপার অ্যাডমিনের দুই ধাপ — চালু; কোনো সার্ভারে চালুর দিন পেছাতে কেবল .env ([[SuperAdminMustHaveTwoSteps]]) */
    'super_admin_two_step' => (bool) env('ABOS_SUPER_ADMIN_TWO_STEP', true),

    /* ⭐ যাঁর হাতে খাতা বা ব্যাংকের টাকা, তাঁরও দুই ধাপ — মালিক, ৩০ ডিসেম্বর ২০২৬ (আন্তর্জাতিক মান, পরামর্শ অনুযায়ী)। এই চাবির যেকোনো
       একটা থাকলেই। ⓘ একই সুইচে চলে: উপরেরটা বন্ধ থাকলে এটাও বন্ধ, তাই মালিক ফোন হাতে নিয়ে একবারেই চালু করেন। */
    'two_step_keys' => ['accounts.voucher.create', 'accounts.voucher.bank_file', 'accounts.period.close', 'accounts.year.close'],

    'ledger_seal' => [
        'key' => env('LEDGER_SEAL_KEY', ''),
    ],

    /*
     * ⭐ নতুন মডিউল ড্যাশবোর্ড (মালিকের অনুমোদিত নকশা, ২ অক্টোবর ২০২৬) — একসাথে চালু হবে।
     *
     * ⓘ মালিকের নির্দেশ: *"ektane sob deshboard sesh kore tar por eksathe switch dibe"*। প্রতিটা ধাপ
     * main-এ বন্ধ অবস্থায় যায় (প্রতিটা ডেপ্লয় পুরো main নেয়), আর শেষ কমিটটা এই ডিফল্ট `true` করে।
     * ⚠️ বন্ধ থাকলে পুরনো ড্যাশবোর্ড হুবহু আগের মতো — পরীক্ষায় বাঁধা।
     */
    'dashboards_v2' => (bool) env('ABOS_DASHBOARDS_V2', false),

    /*
     * ⭐ মালিকের কেন্দ্রের সকালের মেইল — মালিকের উত্তর ৪, ১০ অক্টোবর ২০২৬ ([[OwnerMorningMail]])।
     * ⓘ ঠিকানা ফাঁকা থাকলে কিছু যায় না; `mail_as` না দিলে যিনি সবচেয়ে বেশি কোম্পানির সুপার অ্যাডমিন।
     */
    'executive' => [
        'mail_to' => (string) env('ABOS_EXECUTIVE_MAIL_TO', ''),
        'mail_as' => env('ABOS_EXECUTIVE_MAIL_AS'),
        // ⭐ প্রতিদিনের সারাংশের রাতের ইমেইল (মালিক, ৭ নভেম্বর ২০২৬) — খালি হলে উপরের mail_to, তা-ও খালি হলে মালিকের লগইনের ইমেইল
        'daily_mail_to' => (string) env('ABOS_DAILY_SUMMARY_MAIL_TO', ''),
        'daily_mail_at' => (string) env('ABOS_DAILY_SUMMARY_MAIL_AT', '22:00'),
    ],

    /*
     * ⭐ হোমের "ব্যবসার চিত্র" — কোন ৮টা মডিউলের চার্ট, কোন ক্রমে; ৪টা করে দুই সারি, জরুরিগুলো প্রথম সারিতে
     * (মালিক, ৫ অক্টোবর ২০২৬)। ⓘ মডিউলের কোড — ডেটা, কোড নয়; কোম্পানি ধরে বদলানো যায়। তালিকায় নেই এমন মডিউলের
     * চার্ট নিজের ড্যাশবোর্ডে থাকে। চাবি না থাকলে বা মডিউল বন্ধ থাকলে ঘরটা বাদ যায়, ফাঁকা থাকে না।
     */
    'home_pictures' => ['sales', 'finance', 'accounts', 'inventory', 'purchase', 'approval', 'hr', 'master_data'],

    /*
     * ⭐ "ABOS" রূপের মডিউল-তালিকা (মেনুর নিচে, উপরে খোলে) — প্রতিটা মডিউলের Lucide চিহ্ন আর টাইলের রং (মালিকের অনুমোদিত
     * নমুনা, ১৯ নভেম্বর ২০২৬, claude.ai artifact AAjAfjZ8TnCfnjtt3Kthjz v11)। ⓘ মডিউলের কোড — ডেটা, কোড নয় (কোর মডিউলের নাম
     * হাতে লেখে না)। তালিকায় নেই এমন মডিউল `default`-এর চিহ্ন আর রং পায়, হারায় না। চিহ্নের নাম resources/icons/lucide.php-এর।
     */
    'module_picker' => [
        'assistant' => ['icon' => 'sparkles', 'colour' => '#a855f7'],
        'accounts' => ['icon' => 'landmark', 'colour' => '#2563eb'],
        'finance' => ['icon' => 'wallet', 'colour' => '#7c3aed'],
        'supplier' => ['icon' => 'truck', 'colour' => '#ea580c'],
        'purchase' => ['icon' => 'shopping-cart', 'colour' => '#f97316'],
        'inventory' => ['icon' => 'package', 'colour' => '#0d9488'],
        'customer' => ['icon' => 'users', 'colour' => '#0891b2'],
        'credit_control' => ['icon' => 'credit-card', 'colour' => '#be123c'],
        'sales' => ['icon' => 'shopping-bag', 'colour' => '#2563eb'],
        'promotion' => ['icon' => 'gift', 'colour' => '#16a34a'],
        'hr' => ['icon' => 'id-card', 'colour' => '#db2777'],
        'approval' => ['icon' => 'badge-check', 'colour' => '#4f46e5'],
        'governance' => ['icon' => 'scale', 'colour' => '#475569'],
        'master_data' => ['icon' => 'database', 'colour' => '#64748b'],
        'executive' => ['icon' => 'crown', 'colour' => '#b45309'],
        'system_admin' => ['icon' => 'settings', 'colour' => '#334155'],
        'fixed_assets' => ['icon' => 'building-2', 'colour' => '#0f766e'],
        'documents' => ['icon' => 'folder-open', 'colour' => '#0369a1'],
        'restaurant' => ['icon' => 'utensils', 'colour' => '#c2410c'],
        'production' => ['icon' => 'cog', 'colour' => '#7c3aed'],
        'backup' => ['icon' => 'archive', 'colour' => '#475569'],
        'platform' => ['icon' => 'globe', 'colour' => '#0f766e'],
        'notification' => ['icon' => 'bell', 'colour' => '#ca8a04'],
        'default' => ['icon' => 'layout-grid', 'colour' => '#2563eb'],
    ],

    /*
     * ⭐ SAP রূপের হোমে স্পেস-টালির এক-রঙা চিহ্ন (Lucide) — মডিউলের কোড ধরে (মালিক/সমন্বয়ক, ২০ নভেম্বর ২০২৬)। ⓘ মডিউলের কোড —
     * ডেটা, কোড নয় (কোর মডিউলের নাম হাতে লেখে না; [[FioriLaunchpad::spaceIcon()]] পড়ে)। তালিকায় নেই এমন মডিউল `layout-grid` পায়।
     */
    'fiori_space_icons' => [
        'accounts' => 'book-open',
        'approval' => 'badge-check',
        'assistant' => 'sparkles',
        'backup' => 'database-backup',
        'platform' => 'globe',
        'credit_control' => 'shield-alert',
        'customer' => 'users',
        'documents' => 'folder-open',
        'executive' => 'crown',
        'finance' => 'landmark',
        'fixed_assets' => 'building-2',
        'governance' => 'scale',
        'hr' => 'users-round',
        'inventory' => 'boxes',
        'production' => 'cog',
        'master_data' => 'database',
        'notification' => 'megaphone',
        'promotion' => 'gift',
        'purchase' => 'shopping-cart',
        'restaurant' => 'utensils',
        'sales' => 'receipt-text',
        'service' => 'wrench',
        'beauty' => 'scissors',
        'supplier' => 'factory',
        'system_admin' => 'settings',
    ],

    /*
     * ⭐ গ্রুপের মালিক — কেবল পরিচয়ের জন্য (মালিকের সিদ্ধান্ত, ২ অক্টোবর ২০২৬)।
     *
     * ⓘ এই ইমেইলের মানুষটির পদবি সব কোম্পানিতে একটাই ("গ্রুপ চেয়ারম্যান ও সিইও"), কোনো কোম্পানির কর্মী-সারি যা-ই বলুক।
     * ⛔ fail-closed: খালি থাকলে কেউই মালিক নন। ⛔ কোনো অনুমতি এর ওপর বসে না — অনুমতি super_admin রোলেই
     * ([[Ownership::isGroupOwner()]])।
     */
    'owner_emails' => array_values(array_filter(array_map(
        fn (string $email) => mb_strtolower(trim($email)),
        explode(',', (string) env('ABOS_OWNER_EMAILS', '')),
    ))),

    /*
     * ⛔ ফর্ম যে শাখায় খোলা, জমাও সেই শাখায় — RCV-0143 / মালিক: "কোনোভাবেই অন্য শাখায় নয়" (ec, ১৯ অক্টোবর ২০২৬)।
     *
     * `grace_until` — ISO তারিখ-সময় (যেমন `2026-10-21T18:00:00+06:00`)। তার আগ পর্যন্ত `_branch` ছাপ ছাড়া জমা
     * (ডেপ্লয়ের আগে খোলা পাতা) একবার যায়, সতর্কতা দেখায় আর লগে লেখে; তার পরে ছাপ ছাড়া জমা থামে। ⓘ খালি = কড়া।
     * ডেপ্লয়ের সময় `.env`-এ `ABOS_BRANCH_PIN_GRACE_UNTIL` = ডেপ্লয় + ২৪ ঘণ্টা, তারপর `config:cache`।
     */
    'branch_pin' => [
        'grace_until' => (string) env('ABOS_BRANCH_PIN_GRACE_UNTIL', ''),

        // ⛔ "সব শাখা" = কেবল দেখা, লেখা নয় (মালিক, ২০ নভেম্বর ২০২৬; [[AllBranchesView]])। ⓘ চালুই ডিফল্ট; বন্ধ কেবল পরীক্ষার ঘরে ([[TestCase]])
        'all_branches_read_only' => (bool) env('ABOS_ALL_BRANCHES_READ_ONLY', true),
    ],

    /*
     * ⛔ মাল গ্রহণ আর সরাসরি ক্রয়ে আনলোডিং বাধ্যতামূলক — মালিক, ১৮ নভেম্বর ২০২৬ ("ওকে"; [[ChargesUnloading]])। ⓘ চালুই ডিফল্ট;
     * বন্ধ কেবল পরীক্ষার ঘরে ([[TestCase]]) — আগের মাল-গ্রহণের পরীক্ষাগুলো যা মাপে সেটাই মাপুক; নিয়মের পরীক্ষা নিজে চালু করে।
     */
    'unloading_required' => (bool) env('ABOS_UNLOADING_REQUIRED', true),

    /*
     * ⭐ ফাইল তোলার সীমা — সাধারণত খালি, তখন PHP-র ini-ই সত্য ([[UploadLimit]]; fe, ২১ অক্টোবর ২০২৬)।
     *
     * ⓘ কেবল পরীক্ষা বা বিশেষ সার্ভারের জন্য: ini-র মতো লেখা ("8M")। চলমান PHP-তে upload-এর ini নামানো যায় না, তাই
     * পরীক্ষা লাইভের ৮ MB-র মতো ছোট সীমা এখানেই বসায়। ⛔ ini-র চেয়ে বড় লিখলে লাভ নেই — PHP তার আগেই POST ফেলে দেয়।
     */
    'uploads' => [
        'post_max_size' => env('ABOS_POST_MAX_SIZE'),
        'upload_max_filesize' => env('ABOS_UPLOAD_MAX_FILESIZE'),
    ],

    /*
     * ⭐ ভূমিকা ধরে ফোনের নিচের বারের চারটা মডিউল — SAP Fiori-র ভূমিকার launchpad, Dynamics/Odoo-র ফোন (মালিক, ৩১ অক্টোবর ২০২৬:
     * "int. standard onuzayi"; পরিকল্পনা তাঁকে বলা আর "ok")। ক্রমটা অগ্রাধিকার — কয়েকটা ভূমিকা থাকলে আগেরটা ([[MenuBuilder::phoneKind()]])।
     * ⓘ কনফিগে, Core-এ নয়: Core মডিউল বা পক্ষের নাম হাতে লেখে না ([[TheDealerPaidTheCompanyNotMeTest]])।
     * ⓘ চাবি নেই এমন মডিউল বাদ, ফাঁকা ঘর রেলের পরের মডিউলে ভরে ([[MenuBuilder::phoneBar()]])।
     */
    'phone_four' => [
        'owner' => ['executive', 'approval', 'sales', 'accounts'],
        'admin' => ['executive', 'approval', 'system_admin', 'accounts'],
        'manager' => ['sales', 'inventory', 'approval', 'accounts'],
        'accounts' => ['accounts', 'finance', 'customer', 'approval'],
        'purchase' => ['purchase', 'supplier', 'inventory', 'approval'],
        'warehouse' => ['inventory', 'purchase', 'sales', 'approval'],
        'hr' => ['hr', 'approval', 'accounts', 'governance'],
        'sales' => ['sales', 'customer', 'inventory', 'promotion'],
        'counter' => ['sales', 'accounts', 'customer', 'inventory'],
    ],

    /*
     * ⭐ মডিউল ড্যাশবোর্ডের রং — মালিকের নমুনা "সব মডিউলের রঙিন ড্যাশবোর্ড" (claude.ai artifact 4YJNJQosVyXzJjEYzEMvbv) থেকে হুবহু
     * (মালিক, ৩১ অক্টোবর ২০২৬: "desh board e multi color ba 10 12 ti color", "Sample file dekhe koro")।
     *   head  — মাথার পট্টির দুই রং (নমুনার c1 → c2);
     *   cards — চার কার্ডের রং, নমুনার ক্রমে; "এখনই দেখুন" অঙ্ক লাল আর "নজর দিন" হলুদ (নমুনার মানে), বাকিগুলো এই তালিকা থেকে পরপর।
     * রঙের নাম `tokens.css`-এর `--color-pal-*` (নমুনার বারো রং, ৭০০ ধাপ — সাদা লেখা ৪.৫ঃ১)। নমুনায় নেই এমন মডিউল: মডিউলের নিজের রং দিয়ে শুরু।
     */
    /*
     * ⭐ সেলস ইন্টেলিজেন্সের ইমেইল-ইনবক্স — পরিকল্পনার গ-৭ (নমুনা v6: "প্রতিটা ডিপোর নিজের ঠিকানা, যেমন madina@in.si-abos.com")।
     *
     * ⓘ সার্ভারে একটাই ইনবক্স, যাতে ঐ ডোমেইনের সব ঠিকানার মেইল আসে (catch-all) — অথবা একটা ঠিকানার "+" ভাগ
     *   (`si+{name}@example.com`)। `address`-এ `{name}`-এর জায়গায় সংযোগের নিজের নাম বসে, ওটা দেখেই সংযোগ চেনা যায়।
     * ⛔ গোপন তথ্য কেবল .env-এ — ডাটাবেজে বা পর্দায় নয়। `host` ফাঁকা = ইমেইল-পথ বন্ধ (ঠিকানাও দেখায় না)।
     */
    'sales_intel_inbox' => [
        'address' => (string) env('SI_INBOX_ADDRESS', ''),
        'host' => (string) env('SI_INBOX_HOST', ''),
        'port' => (int) env('SI_INBOX_PORT', 993),
        'secure' => (string) env('SI_INBOX_SECURE', 'ssl'),
        'username' => (string) env('SI_INBOX_USERNAME', ''),
        'password' => (string) env('SI_INBOX_PASSWORD', ''),
    ],

    'dashboard_colours' => [
        'sales' => ['head' => ['blue', 'sky'], 'cards' => ['blue', 'sky', 'orange', 'green']],
        'purchase' => ['head' => ['orange', 'amber'], 'cards' => ['orange', 'amber', 'purple', 'red']],
        'inventory' => ['head' => ['teal', 'green'], 'cards' => ['teal', 'red', 'yellow', 'purple']],
        'accounts' => ['head' => ['indigo', 'purple'], 'cards' => ['indigo', 'green', 'orange', 'purple']],
        'finance' => ['head' => ['purple', 'pink'], 'cards' => ['purple', 'pink', 'green', 'sky']],
        'hr' => ['head' => ['pink', 'red'], 'cards' => ['green', 'yellow', 'pink', 'red']],
        'customer' => ['head' => ['sky', 'teal'], 'cards' => ['sky', 'red', 'yellow', 'green']],
        'promotion' => ['head' => ['lime', 'green'], 'cards' => ['lime', 'green', 'teal', 'yellow']],
        'approval' => ['head' => ['amber', 'orange'], 'cards' => ['amber', 'green', 'red', 'sky']],
        'system_admin' => ['head' => ['red', 'pink'], 'cards' => ['blue', 'yellow', 'green', 'teal']],
    ],

    /*
     * ⭐ লগইন পাতার মালিক-ব্র্যান্ড — `abos` (ডিফল্ট) বা `adi` (মালিক, ১১ ডিসেম্বর ২০২৬, নমুনা ok: "শুধু আদি কর্পোরেশনের লাইভ সাইটে
     * আদি কর্পোরেশনের লোগো … ডেমোতে আর বাকি সব পণ্যে ABOS-এর লোগোই থাকবে")।
     *   abos — লগইন পাতা যেমন ছিল, হুবহু (ডেমো, অন্য সব গ্রাহক)।
     *   adi  — কার্ডের মাথায় Adi Corporation লোগো, ট্যাবে চার ফোঁটার আইকন; ল্যাপটপ/বড় পর্দায় (≥১২০০px) "Powered by … / Developed by"
     *          ডান-নিচের কোণে আর সংস্করণ-তারিখ বাঁ-নিচের কোণে; মোবাইল ও ট্যাবলেটে পাদটীকা আগের মতো কার্ডের ভিতরে।
     * ⛔ কেবল লাইভের `.env`-এ `ABOS_LOGIN_BRAND=adi` — কোডে কোনো ডোমেইনের নাম নেই।
     */
    // ⭐ এক দোকানের নিজের ঠিকানা: "ঠিকানা=কোড", কমা দিয়ে একাধিক — সেখানে কেবল সেই কোম্পানি ([[HostCompany]]; মালিক, ১৪ ডিসেম্বর ২০২৬)
    'host_companies' => (string) env('ABOS_HOST_COMPANIES', ''),

    /*
     * ⭐ বাছাইয়ে কোন রূপগুলো দেখাবে — খালি থাকলে কোডের তালিকা (ABOS ৭টা, Managio ২টা; মালিক, ১৬ ডিসেম্বর ২০২৬)।
     *   লুকানো রূপ মোছা হয়নি — ফেরাতে .env-এ লিখুন, যেমন ABOS_LOOKS=navy,blue,rose,suite (মালিক: "প্রয়োজন হইলে যাতে আবার নেওয়া যায়")।
     */
    'offered_looks' => array_values(array_filter(array_map('trim', explode(',', (string) env('ABOS_LOOKS', ''))))),

    'login_brand' => in_array(env('ABOS_LOGIN_BRAND', 'abos'), ['abos', 'adi', 'managio'], true) ? env('ABOS_LOGIN_BRAND', 'abos') : 'abos',

    /*
     * ⭐ সংস্করণ — একই কোড, দুই ব্র্যান্ড (মালিক, ১২ ডিসেম্বর ২০২৬: "আদি কর্পোরেশনে পজটাই থাকবে … ম্যানেজিওতে থাকবে রিটেল ম্যানেজমেন্ট")।
     *   abos    — ABOS/আদি/ডেমো: মডিউলের নাম যেমন আছে ("POS")।
     *   managio — Managio-র সার্ভার: module.php-র `editions.managio` ("রিটেইল ম্যানেজমেন্ট") ([[ModuleDefinition::editionName()]])।
     * ⛔ কেবল Managio-র `.env`-এ `ABOS_EDITION=managio`; অজানা মান মানে `abos` — ভুল বানানে আদির নাম বদলাবে না।
     */
    'edition' => in_array(env('ABOS_EDITION', 'abos'), ['abos', 'managio'], true) ? env('ABOS_EDITION', 'abos') : 'abos',

    /*
     * ⭐ প্ল্যাটফর্ম ব্যবস্থাপনা — অন্যের কোম্পানি খোলা, প্ল্যান, সীমা (মালিক, ১৩ ডিসেম্বর ২০২৬)।
     * ⛔ কেবল ভাড়ার ইনস্টলে (Managio) `ABOS_PLATFORM=true`; erp.adi.com.bd-তে কখনো নয় — সেখানে অন্য কারো কোম্পানি খোলা হয় না।
     *   বন্ধ থাকলে প্রতিটা প্ল্যাটফর্ম-দরজা ৪০৪, আর কেউই প্ল্যাটফর্মের কর্মী নন ([[\App\Core\Platform\PlatformRole::enabled()]])।
     */
    'platform' => [
        'enabled' => (bool) env('ABOS_PLATFORM', false),
        // ⓘ ভয়েস-কল সেবাদাতার চাবি — কেবল .env-এ ([[HttpVoiceCaller]])
        'voice_token' => env('ABOS_VOICE_TOKEN'),
    ],

    /*
     * ⭐ বিউটির নমুনা তথ্য (`php artisan beauty:demo {company} --demo`) কেবল এই কোডের কোম্পানিতে, বা যার কোড DEMO দিয়ে শুরু।
     * ⛔ আসল ব্যবসার কোম্পানির কোড এখানে কখনো নয় — নমুনা বুকিং, বিল আর খাতা বসায়।
     */
    'beauty_demo_companies' => array_values(array_filter(array_map('trim', explode(',', (string) env('BEAUTY_DEMO_COMPANIES', ''))))),

    /*
     * Sample data for the other demo screens (`restaurant:demo`, `commerce:demo`, `offers:demo` - CO, 19 Dec 2026): only these company
     * codes, or a code that starts with DEMO. Never a real business's code - the samples post bills, stock and books.
     */
    'demo_companies' => array_values(array_filter(array_map('trim', explode(',', (string) env('DEMO_COMPANIES', ''))))),

    /*
     * `demo:business {kind}` opens whole demo companies (with a user each) - only on a server that says it is a demo site
     * (mgo/abos demo: ABOS_DEMO_SITE=true in .env). Off by default, so the live server refuses even with --demo.
     */
    'demo_site' => (bool) env('ABOS_DEMO_SITE', false),
];
