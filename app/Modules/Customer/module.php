<?php

declare(strict_types=1);

/**
 * Customer মডিউলের পরিচয়পত্র — প্ল্যান সেকশন ১৯.২।
 *
 * Phase 2-এ এই মডিউল দিয়েই ভিত্তি প্রমাণ করা হবে (সেকশন ২.৩)। তাই এটাই
 * বাকি দশটা মডিউলের নমুনা — এখানে যা লেখা আছে, বাকিগুলোতেও ঠিক তাই থাকবে।
 */

use App\Core\Contracts\PartyCreditLimit;
use App\Core\Events\ApprovalDecided;
use App\Modules\Accounts\Events\ChequeBounced;
use App\Modules\Customer\Dashboard\CustomerDashboard;
use App\Modules\Customer\Dashboard\CustomerWidgets;
use App\Modules\Customer\Imports\CustomerImporter;
use App\Modules\Customer\Imports\CustomerLimitImporter;
use App\Modules\Customer\Imports\CustomerOpeningDueImporter;
use App\Modules\Customer\Listeners\ApplyTheLimitOnTheLastSignature;
use App\Modules\Customer\Listeners\ApplyTheSignedCreditRequest;
use App\Modules\Customer\Listeners\BlockTheCustomerOnABouncedCheque;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Panels\CustomerCardFacts;
use App\Modules\Customer\Reports\Filters\CustomerFilter;
use App\Modules\Customer\Reports\LedgerCheckReports;
use App\Modules\Customer\Reports\PartyReports;
use App\Modules\Customer\Services\CustomerCreditDefaults;
use App\Modules\Customer\Services\CustomerCreditLimit;
use App\Modules\Customer\Support\DealerScreens;
use App\Modules\MasterData\Support\PartyKinds;

return [
    'code' => 'customer',

    'name' => [
        'en' => 'Customer',
        'bn' => 'গ্রাহক',
    ],

    'version' => '1.0.0',

    /*
     * সাইডবারে কোথায় — নির্ভরতার ক্রম নয়, মানুষের ক্রম।
     *
     * টাকা যেদিক থেকে আসে, তাই ব্যবসার প্রথম।
     *
     * দলগুলোর তালিকা আর কেন এটা `depends_on`-এর থেকে আলাদা:
     * [[ModuleDefinition::NAV_SECTIONS]].
     */
    /*
     * ── ভেতরে গিয়ে আবার বাইরে, ৪ সেপ্টেম্বর ২০২৬ ──────────────────────
     * সকালে মালিক বলেছিলেন গ্রাহককে বিক্রয়ের ভেতরে ঢোকাতে, আর সেটা
     * করা হয়েছিল (`nav.under`, কমিট 121c644)। **বিকেলে তিনি নিজেই
     * ফিরিয়ে নিয়েছেন** — *"আগের মতো বাইরেই রাখো, সেটাই মনে হয় ভালো।"*
     *
     * তাই রেলে গ্রাহকের নিজের টাইল আবার আছে, ২ সেপ্টেম্বরের ক্রম মতোই।
     *
     * ⓘ ভেতরে বসানোর যন্ত্রটা কোডে রয়ে গেছে
     * ([[MenuBuilder::settleGuestsIntoTheirHosts()]]) — **আজ কেউ ব্যবহার
     * করে না**, কিন্তু তার সাথে আসা `codes`-এর কাজটা আটটা শেলের একটা
     * সত্যিকারের বাগ সারিয়েছে, তাই ওটা টিকে থাকে।
     */
    /*
     * ⭐ মজুদের **পরে**, বিক্রয়ের আগে — মালিকের সিদ্ধান্ত, ৫ সেপ্টেম্বর
     * ২০২৬: *"সরবরাহকারী · ক্রয় · মজুদ · গ্রাহক · বিক্রয় · রেস্টুরেন্ট
     * এইভাবে বসাবে।"*
     *
     * ── কেন এই ক্রম ─────────────────────────────────────────────────
     * ⓘ এটা **মালের পথ**: সরবরাহকারী মাল দেন → আমরা কিনি → গুদামে ঢোকে
     * → গ্রাহক আসেন → বিক্রি হয়। মেনুটা এখন যে ক্রমে কাজ হয় সেই ক্রমেই
     * দাঁড়ায়, আর নতুন কর্মীকে ক্রমটাই ব্যবসাটা শিখিয়ে দেয়।
     *
     * ⚠️ আগে গ্রাহক সবার আগে ছিল (order ১০) — বর্ণানুক্রমে নয়, বরং
     * "গ্রাহকই আগে" ভেবে। ⓘ কিন্তু কাগজের দিক থেকে গ্রাহক আসেন
     * **মাল আসার পরে**, আর ডিপোর দিনটাও তাই শুরু হয় গাড়ি দিয়ে।
     *
     * ⓘ ৪৫ — মজুদের (৪০) পরে, বিক্রয়ের (৫০) আগে। বাকি পাঁচটার একটাও
     * ছুঁতে হয়নি।
     */
    // ⭐ নিজের মেনু আবার (মালিক, ১৬ ডিসেম্বর ২০২৬) — ২০ নভেম্বরে বিক্রয়ের ভিতরে বসেছিল (154ac21fa, কেবল মেনু); রুট, চাবি, ডাটা আগের মতো
    'nav' => ['section' => 'business', 'order' => 10],

    // গ্রাহকের পাওনা হিসাবের খাতায় বসে, তাই accounts আগে তৈরি হতে হবে।
    /*
     * master_data যোগ হয়েছে কারণ নির্ভরতাটা সবসময়ই ছিল, শুধু লেখা ছিল না।
     *
     * গ্রাহকের পক্ষের ধরন, এলাকা ও পরিশোধের শর্ত — তিনটাই মাস্টার
     * ডাটার সারি, আর মডেল, কন্ট্রোলার ও ইমপোর্ট তিন জায়গাতেই ওগুলো
     * ডাকা হয়। অঘোষিত নির্ভরতা মানে module.php বলছে "আমি একা চলি"
     * অথচ কোড অন্য কথা বলছে; তখন কোনটা সত্যি তা কেউ জানে না।
     */
    'depends_on' => ['accounts', 'master_data'],

    /*
     * এখানে শুধু সেই স্ক্রিনগুলো, যেগুলো সত্যিই আছে।
     *
     * প্রথমে ড্যাশবোর্ড, বিবরণী, বকেয়া তালিকা, বয়সভিত্তিক ও সেটিংস — পাঁচটাই
     * লেখা ছিল, অথচ একটারও রুট তৈরি হয়নি। MenuBuilder অনুপস্থিত রুটে url
     * null দেয়, তাই মেনুতে পাঁচটা মৃত সারি বসত: ব্যবহারকারী ক্লিক করত,
     * কিছুই হত না। ওটাই সবচেয়ে খারাপ ধরনের স্টাব — কাজটা আছে বলে দেখায়।
     *
     * স্ক্রিনটা যেদিন তৈরি হবে, সেদিনই সারিটা এখানে ফিরবে। ModuleMenuTest
     * পাহারা দেয় — ঘোষিত রুট না থাকলে টেস্ট ভাঙে।
     */
    'menu' => [
        'dashboard' => [
            ['label' => 'customer::dashboard.title', 'icon' => 'dashboard', 'route' => 'module.dashboard',
                'route_params' => ['module' => 'customer'], 'permission' => 'customer.view'],
        ],

        'master' => [
            // ⭐ every customer, always (owner, 20 Dec 2026) - the one way to a customer of no kind, in every edition
            // ⓘ the plain list, no kind and no segment (null = "absent", [[MenuBuilder::paramsMatch()]]): it lights only on /customers itself.
            //   The dummy ['all' => 1] it had (nothing reads it) left plain /customers with no lit row of its own, so every plain link
            //   (breadcrumb, back, after saving) opened under Commerce's borrowed row (mnr1: MergedModulesTest, MenuGroupsFoldTest)
            ['label' => 'customer::menu.all_list', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => null, 'segment' => null],
                'permission' => 'customer.view'],
            // ⭐ kind by kind (owner, 16 and 20 Dec 2026) - the same list with a kind filter; a kind the company switched off has no row
            //   ([[PartyKinds]]); ABOS looks put them under B2C / B2B / channel partner heads (menu-look). B2B in the owner's order.
            ['label' => 'customer::menu.b2c_list', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'CONSUMER'],
                'permission' => 'customer.view', 'shown_when' => [PartyKinds::class, 'isOn', ['CONSUMER']]],
            ['label' => 'customer::menu.kinds.CORP', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'CORP'],
                'permission' => 'customer.view', 'shown_when' => [PartyKinds::class, 'isOn', ['CORP']]],
            ['label' => 'customer::menu.kinds.WHOLEBUY', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'WHOLEBUY'],
                'permission' => 'customer.view', 'shown_when' => [PartyKinds::class, 'isOn', ['WHOLEBUY']]],
            ['label' => 'customer::menu.kinds.WHOLE', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'WHOLE'],
                'permission' => 'customer.view', 'shown_when' => [PartyKinds::class, 'isOn', ['WHOLE']]],
            ['label' => 'customer::menu.kinds.RETAIL', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'RETAIL'],
                'permission' => 'customer.view', 'shown_when' => [PartyKinds::class, 'isOn', ['RETAIL']]],
            // ⭐ channel partners (owner, 20 Dec 2026) - the whole group, then kind by kind; only where there are dealers
            //   ([[DealerScreens]]: off in a shop and in Managio), and in Managio the channel kinds never show ([[PartyKinds::offInThisEdition()]])
            ['label' => 'customer::menu.channel_list', 'icon' => 'customer', 'route' => 'customer.index',
                'route_params' => ['segment' => PartyKinds::CHANNEL], 'permission' => 'customer.view', 'shown_when' => [DealerScreens::class, 'on', []]],
            ['label' => 'customer::menu.kinds.DISTRIB', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'DISTRIB'],
                'permission' => 'customer.view', 'shown_when' => [PartyKinds::class, 'isOn', ['DISTRIB']]],
            ['label' => 'customer::menu.kinds.STOCKIST', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'STOCKIST'],
                'permission' => 'customer.view', 'shown_when' => [PartyKinds::class, 'isOn', ['STOCKIST']]],
            ['label' => 'customer::menu.kinds.SUBDIST', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'SUBDIST'],
                'permission' => 'customer.view', 'shown_when' => [PartyKinds::class, 'isOn', ['SUBDIST']]],
            ['label' => 'customer::menu.kinds.SUBSTOCK', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'SUBSTOCK'],
                'permission' => 'customer.view', 'shown_when' => [PartyKinds::class, 'isOn', ['SUBSTOCK']]],
            ['label' => 'customer::menu.kinds.SUBDEALER', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'SUBDEALER'],
                'permission' => 'customer.view', 'shown_when' => [PartyKinds::class, 'isOn', ['SUBDEALER']]],
            ['label' => 'customer::menu.kinds.MICRODIST', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'MICRODIST'],
                'permission' => 'customer.view', 'shown_when' => [PartyKinds::class, 'isOn', ['MICRODIST']]],
            ['label' => 'customer::menu.kinds.FRANCHISE', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'FRANCHISE'],
                'permission' => 'customer.view', 'shown_when' => [PartyKinds::class, 'isOn', ['FRANCHISE']]],
            // ⭐ কোন কর্মী কোন ডিলারের — চালুর আগে এই পর্দা (⛔16, 2 অক্টোবর 2026)
            ['label' => 'customer::binding.menu', 'master_list' => true, 'icon' => 'customer', 'route' => 'customer.binding.index', 'permission' => 'customer.binding.manage',
                'setting' => DealerScreens::SETTING],
            // ⭐ ফিল্ড ফোর্সের গাছ — কে কার নিচে, এলাকা আর ডিপো (মালিক, 12 নভেম্বর 2026)
            ['label' => 'customer::fieldforce.menu', 'master_list' => true, 'icon' => 'customer', 'route' => 'customer.fieldforce.index', 'permission' => 'customer.binding.manage',
                'setting' => DealerScreens::SETTING],
        ],
        'reports' => [
            // ⭐ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): চারটা রিপোর্ট রিপোর্ট সেন্টারে (`center_only`); রোজের "বকেয়া তালিকা" মেনুতে
            ['label' => 'customer::menu.all_reports', 'icon' => 'reports', 'route' => 'reports.center', 'route_params' => ['module' => 'customer'], 'permission' => 'customer.report'],
            // ⭐ খাতা মেলানো — রিপোর্ট সেন্টার ধাপ ৬ (মালিক, ১ অক্টোবর ২০২৬)
            ['center_only' => true, 'label' => 'customer::ledger_check.title', 'icon' => 'scale', 'route' => 'customer.report.show',
                'route_params' => ['slug' => 'ledger-check'], 'permission' => 'customer.report'],
            ['label' => 'customer::menu.due_list', 'icon' => 'wallet', 'route' => 'customer.report.show',
                'route_params' => ['slug' => 'due-list'], 'permission' => 'customer.report'],
            ['center_only' => true, 'label' => 'customer::menu.ageing', 'icon' => 'clock', 'route' => 'customer.report.show',
                'route_params' => ['slug' => 'ageing'], 'permission' => 'customer.report'],

            // "কত পাওনা" নয়, "এ মাসে কে কত দিল" — আদায়কারীর জমার সাথে
            // মেলানোর তালিকা
            ['center_only' => true, 'label' => 'customer::menu.collection', 'icon' => 'inbox', 'route' => 'customer.report.show',
                'route_params' => ['slug' => 'collection'], 'permission' => 'customer.report'],

            /*
             * কাদের লিমিট নেই — "শূন্য মানে শূন্য" সুইচের জোড়া কাগজ।
             *
             * সুইচটা টেপার আগে এই তালিকা দেখে লিমিট বসাতে হয়, নাহলে
             * যাঁদের লিমিট কেউ কোনোদিন বসায়নি তাঁরা সবাই পরদিন সকালেই
             * আটকে যাবেন — ভালো খদ্দেরসহ।
             */
            ['center_only' => true, 'label' => 'customer::menu.no_limit', 'icon' => 'alert-triangle', 'route' => 'customer.report.show',
                'route_params' => ['slug' => 'no-limit'], 'permission' => 'customer.report'],
        ],
    ],

    'permissions' => [
        'customer.view',
        'customer.create',
        'customer.update',
        'customer.delete',
        'customer.report',

        /*
         * ⛔ `customer.credit_limit.override` তোলা হয়েছে — ২৬ সেপ্টেম্বর ২০২৬।
         * ⓘ মালিক: *"limit mane limit 100%, emon ki malikero"* — সীমা কারও
         * চাবিতে পার হয় না। একমাত্র পথ গ্রাহকের সীমা বাড়ানো, যা নিরীক্ষিত
         * আর অনুমোদনে যায় (নিচের `approvals`)।
         */
        'customer.portal',

        // পার্টির আচরণ — পতাকা তোলা ও নামানো, এক দায়িত্ব
        'customer.conduct.manage',

        // ⛔ শুরুর বাকি খাতায় বসানো — টাকার কাজ, নিজের চাবি (গভীর অডিট, ২৯ সেপ্টেম্বর ২০২৬; [[CustomerService]])
        'customer.opening_balance',

        /*
         * ⭐ ডিলারের বাঁধন — ⛔১৬, ২ অক্টোবর ২০২৬ ([[DealerScope]])।
         *
         * ⓘ `own` — মাঠের বিক্রয়কর্মীর চিহ্ন: কেবল নিজের (আর নিচের গাছের) বাঁধা ডিলার দেখেন,
         * আর অর্ডার ছাড়া কিছু তৈরি করেন না। রোলের নাম নয়, চাবি — নাম কোম্পানিভেদে আলাদা।
         * ⓘ `all` — সব ডিলার; চিহ্নের উপরে জেতে। সুপার অ্যাডমিন এমনিতেই পান, আর একজনকে
         * আলাদা করে দিতে হলে ব্যতিক্রম দিয়েই হয়।
         * ⓘ `binding.manage` — কে কোন ডিলারের, হাতবদল, উপরওয়ালা, আর চালুর আগাম দেখা।
         */
        'customer.dealers.own',
        'customer.dealers.all',
        'customer.binding.manage',
    ],

    /*
     * নতুন ইনস্টলে গ্রাহকের অনুমতি কোন রোলের (§৫)। শুরুর সারি, তালা নয়।
     * Field Sales: দোকান দেখা ও quick-create (অর্ডার নিতে)। Manager: দেখা ও রিপোর্ট।
     */
    'role_templates' => [
        // ⭐ ডিজিটাল কমার্সের ভূমিকা — এই মডিউলের নিজের চাবি; ভূমিকার পর্দায় "কমার্স"-এর নিচে, পাশে এই মডিউলের নাম (১৬ ডিসেম্বর ২০২৬)
        'Commerce Manager' => ['customer.view', 'customer.create', 'customer.update'],
        'Commerce Staff' => ['customer.view'],
        /*
         * কাউন্টার — প্রতিটা কোম্পানিতে ডিফল্টে। মালিক, ২৭ সেপ্টেম্বর ২০২৬: *"bosiye daw"*।
         * ⓘ কাউন্টারের কর্মী সব ডিলার দেখেন (মালিক, ২৬ সেপ্টেম্বর) — নাহলে বিল করবেন কীভাবে।
         */
        'Counter' => [
            'customer.view',
        ],
        /*
         * ASM — বিক্রয়কর্মীর উপরের স্তর, প্রতিটা কোম্পানিতে ডিফল্টে (মালিক, ২৭ সেপ্টেম্বর ২০২৬)।
         * ⚠️ SR→ASM→RSM→DSM-এর বাঁধন এখনো কোডে নেই; আপাতত কেবল চাবির তালিকা।
         */
        'ASM' => [
            'customer.view',
            // ⭐ নিজের আর নিচের গাছের বাঁধা ডিলার — মালিকের উত্তর ৩ (⛔১৬)
            'customer.dealers.own',
        ],
        /*
         * RSM — ASM-এর উপরের স্তর, প্রতিটা কোম্পানিতে ডিফল্টে (মালিক, ২৭ সেপ্টেম্বর ২০২৬)।
         * ⚠️ স্তরের বাঁধন এখনো কোডে নেই; আপাতত কেবল চাবির তালিকা।
         */
        'RSM' => [
            'customer.view',
            'customer.report',
            // ⭐ নিজের নিচের গাছের বাঁধা ডিলার — মালিকের উত্তর ৩ (⛔১৬)
            'customer.dealers.own',
        ],
        /*
         * DSM — বিক্রয়ের সবচেয়ে উপরের স্তর, প্রতিটা কোম্পানিতে ডিফল্টে (মালিক, ২৭ সেপ্টেম্বর ২০২৬)।
         * ⚠️ স্তরের বাঁধন এখনো কোডে নেই; আপাতত কেবল চাবির তালিকা।
         */
        'DSM' => [
            'customer.view',
            'customer.report',
            // ⭐ নিজের নিচের গাছের বাঁধা ডিলার — মালিকের উত্তর ৩ (⛔১৬)
            'customer.dealers.own',
        ],
        /*
         * ⭐ হিসাবরক্ষক — প্রতিটা কোম্পানিতে ডিফল্টে থাকে। মালিকের নির্দেশ, ২৭
         * সেপ্টেম্বর ২০২৬: *"Accountant role by defolt erp te create thakbe"*।
         * ⓘ জমার দাবির মঞ্জুরি কেবল তাঁর (মালিক, ২৬ সেপ্টেম্বর)।
         */
        'Accountant' => [
            'customer.view',
            'customer.report',
            // ⓘ শুরুর বাকি হিসাবের কাজ — মাঠের বিক্রয়কর্মীর নয়
            'customer.opening_balance',
        ],
        /*
         * ⛔ মাঠের বিক্রয়কর্মী ডিলার বসান না — মালিক, ২৬ সেপ্টেম্বর ২০২৬: *"বিক্রয়কর্মী কিছুই
         * তৈরি করতে পারবেন না — কেবল অর্ডার দেবেন"*। ⓘ আগে এখানে `customer.create` ছিল (quick-create)।
         */
        'Field Sales' => ['customer.view', 'customer.dealers.own'],
        'Manager' => [
            'customer.view',
            'customer.report',
            // ⭐ মালিকের ভূমিকা-ভাগ, ২৭ সেপ্টেম্বর ২০২৬ (*"baki sob tumar poramorso motei koro"*)
            'customer.create',
            'customer.update',
            // ⭐ কে কোন ডিলারের — তদারকির কাজ (⛔১৬)
            'customer.binding.manage',
        ],
    ],

    // Number Series engine এগুলো থেকে prefix/counter সেটআপ তৈরি করবে।
    /*
     * ⭐ বাকির সীমা বাড়ানো — মালিকের সিদ্ধান্ত, ১৮ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ সীমাটাই সবচেয়ে চুপচাপ দরজা: একবার বাড়িয়ে দিলেই ওই
     * গ্রাহকের কাছে যত খুশি মাল বাকিতে যায়, আর প্রতিটা বিক্রয়
     * নিয়ম মেনেই হয় — কোথাও কিছু ভাঙে না।
     *
     * ⚠️ ধরা পড়ে বহু পরে, যখন টাকাটা আর ওঠে না।
     *
     * ⓘ কেবল বাড়ালে সই চায়, কমালে নয় — সীমা কমানো ঝুঁকি কমায়।
     */
    'approvals' => [
        'credit_limit' => 'customer::approval.credit_limit',
        // ⭐ বাকির দিন বাড়ানো — সীমার মতোই সই (পূর্ণ নিরীক্ষা §৫, ১৮ অক্টোবর ২০২৬)
        'credit_days' => 'customer::approval.credit_days',
    ],

    /*
     * ⭐ দিনের নিজের সচল ছক না থাকলে সীমার ছকে সই — একই সইকারী, একই ইনবক্স (fe-র গ্যাপ ২৬, ২০ অক্টোবর ২০২৬; SAP-এর credit
     * review: সীমা আর দিন একই পর্যালোচনা)। ⓘ দিনের নিজের ছক থাকলে সেটাই জেতে; অনুরোধ নিজের কাজের নামেই থাকে।
     */
    'approval_fallbacks' => [
        'credit_days' => 'credit_limit',
    ],

    /*
     * ⛔ যে কাজগুলোতে **টাকা নড়ে** — ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ⭐ মালিকের সিদ্ধান্ত: এগুলোতে **একসাথে সই দেওয়া যায় না**
     * ([[BulkApproval]]) — একটা একটা করে দেখে দিতে হবে।
     *
     * ⓘ বাকির সীমা ও ছাড়ের ছক — কাগজের নিয়ম, খাতায় কিছু বসে না।
     *
     * ⚠️ তালিকাটা খালি, আর সেটা একটা **ঘোষণা**, অনুপস্থিতি নয়:
     * চাবিটা না থাকলে আর খালি থাকলে কোডে এক, কিন্তু মানুষের কাছে
     * এক নয় — প্রথমটা মানে কেউ ভেবে দেখেনি। ⓘ পাহারাটা
     * [[EveryModuleSaysWhereMoneyMovesTest]]-এ।
     */
    'moves_money' => [],

    'doc_types' => [
        'CUS' => 'customer::doc.customer_code',
    ],

    // Drill-down engine এই মানচিত্র দিয়েই "কোন হিসাব কোথা থেকে এল" দেখায় — নিয়ম ১।
    'drill_sources' => [
        'customer' => Customer::class,
    ],

    /*
     * ⭐ বাকির সীমা হিসাবের পর্দায় — রসিদের পিকারের নিচে (মিল-তালিকা #১৯, ২৫ অক্টোবর ২০২৬; [[PartyCreditLimit]])।
     * ⓘ হিসাব গ্রাহককে চেনে না; কোর চুক্তি দেয়, বাস্তবায়ন এখান থেকে — অঙ্ক গ্রাহকের নিজের হিসাবেই।
     */
    'bindings' => [
        PartyCreditLimit::class => CustomerCreditLimit::class,
    ],

    /*
     * খতিয়ানের সারিতে গ্রাহকের নাম বসতে পারে।
     *
     * এই ঘোষণাটা ছাড়া জাবেদার লাইনে গ্রাহক বাছা যেত না — আর তখন
     * "ডিলার টাকাটা কোম্পানিকে দিয়েছে" ধরনের সমন্বয় কোথাও লেখা
     * যেত না।
     */
    'parties' => [
        'customer' => 'customer::menu.party',
    ],

    /*
     * নিজস্ব ঘর — গ্রাহকে।
     *
     * প্রতিটা ডিপোর গ্রাহকের সাথে একটু আলাদা তথ্য লাগে: রুট নম্বর,
     * দোকানের মালিকের নাম, বাজারের নাম। রাখার জায়গা না থাকলে ওগুলো
     * বিবরণের ঘরে লেখা হত, আর তখন খোঁজাও যেত না, রিপোর্টেও আসত না।
     */
    'custom_fields' => ['customer'],

    'imports' => [
        'customer' => CustomerImporter::class,
        // ⭐ বাকির সীমা — একসাথে অনেকের, সই মেনে (২ অক্টোবর ২০২৬; [[CustomerLimitImporter]])
        'customer_limit' => CustomerLimitImporter::class,
        // ⭐ খাতায় থাকা গ্রাহকের পুরনো বাকি (MRG, ২১ ডিসেম্বর ২০২৬; [[PartyOpeningDueImporter]])
        'customer_opening_due' => CustomerOpeningDueImporter::class,
    ],

    // Report engine এগুলো boot-এ নিবন্ধন করে, তাই রিপোর্ট যোগ করতে
    // কোনো কোর ফাইলে নাম লিখতে হয় না (সেকশন ১৯.৭)।
    /*
     * ⭐ রিপোর্টের সাধারণ ছাঁকনি — দোকান গ্রাহক মডিউলের ([[ReportFilters]], রিপোর্ট সেন্টার ধাপ ১)।
     * ⓘ পর্দা বাছাই-ঘর আঁকে, আর ইঞ্জিন ঠিকানার মান এই তালিকা দিয়ে মেলায় — বাইরের নম্বর এলে রিপোর্টই ফেরে।
     */
    'report_filters' => [
        'customer_id' => CustomerFilter::class,
    ],

    'reports' => [
        PartyReports::class,
        LedgerCheckReports::class,
    ],

    /*
     * হোম পর্দার সতর্কতা — সীমা ছাড়ানো ধার ও মোট বকেয়া।
     *
     * উইজেট, আলাদা কোনো সতর্কবার্তার ব্যবস্থা নয়: রোজ আসা বার্তা দুই
     * সপ্তাহে মানুষ পড়া বন্ধ করে দেয়, আর করণীয় সারিটা কেবল তখনই
     * চোখে পড়ে যখন সত্যিই কিছু বাকি।
     */
    'dashboard' => CustomerDashboard::class,

    'widgets' => [
        CustomerWidgets::class,
    ],

    // ⓘ সইয়ের পাতায় গ্রাহকের কার্ড — [[CustomerCardFacts]], ২৮ সেপ্টেম্বর ২০২৬
    'facts' => [
        CustomerCardFacts::class,
    ],

    // Control Panel-এ যে সুইচগুলো দেখাবে — নিয়ম ৭।
    'settings' => [
        [
            /*
             * ⭐ বিক্রয়কর্মী কেবল নিজের ডিলার দেখবেন — ⛔১৬, ২ অক্টোবর ২০২৬।
             *
             * ⚠️ ডিফল্ট **বন্ধ** — সমন্বয়কারীর সিদ্ধান্ত, ৪ অক্টোবর ২০২৬ (মালিকের উত্তর ৭-এর "চালু" বদলে):
             * চিহ্নটা মাঠের রোলে বসে (স্থানান্তর), কিন্তু মালিক ডিলার বেঁধে নিজে চালু না করা পর্যন্ত লাইভে কিছুই
             * বদলায় না। ⛔ বাঁধনের আগে চালু করলে প্রতিটা বিক্রয়কর্মী শূন্য দেখতেন (fail-closed) — তাই আগে
             * বাঁধার পর্দা আর আগাম দেখা ([[DealerBindingController]]), তারপর এই সুইচ। ডেমোতে চালু (DemoSeeder)।
             * ⛔ এক চাপে সবার দেয়াল ওঠে-নামে, তাই কেবল সুপার অ্যাডমিন বদলান।
             */
            'key' => 'customer.dealer_scope_enabled',
            'label' => 'customer::binding.setting',
            'type' => 'boolean',
            'default' => false,
            'group' => 'entry',
            'super_admin_only' => true,
        ],
        [
            // ⭐ dealer list, bindings and field force - on by default; a business kind sets it from its family ([[DealerScreens]])
            'key' => DealerScreens::SETTING,
            'label' => 'customer::settings.dealer_screens',
            'type' => 'boolean',
            // ⛔ Managio is a shop's product - no dealers, no distributors (owner, 20 Dec 2026: "ম্যানেজিওতে তো ডিলার ব্যবস্থাপনা থাকার কথা না")
            'default' => true, // ⭐ এক সফটওয়্যার, সবখানে সব চালু — কেবল কোনো কোম্পানির নিজের সুইচ বন্ধ করে (মালিক, ২২ ডিসেম্বর ২০২৬)
            'group' => 'entry',
        ],
        [
            'key' => 'customer.require_bn_name',
            'label' => 'customer::settings.require_bn_name',
            'type' => 'boolean',
            'default' => false,
            'group' => 'entry',
        ],
        [
            /*
             * ⛔ বাকির সীমা চালু/বন্ধ — কোম্পানির একমাত্র বিকল্প, কেবল সুপার অ্যাডমিনের।
             *
             * ⓘ মালিক, ২৬ সেপ্টেম্বর ২০২৬: সীমা কেউ পার করতে পারবেন না, তবে
             * কোনো কোম্পানি চাইলে পুরো সীমা বন্ধ রাখতে পারবে। ⚠️ এক চাপে সব
             * গ্রাহকের সুরক্ষা ওঠে, তাই সুইচটা কেবল সুপার অ্যাডমিন বদলাতে
             * পারেন ([[SettingsService::mayChange()]]), আর বদলটা খাতায় ওঠে।
             */
            'key' => 'customer.credit_limit_enabled',
            'label' => 'customer::settings.credit_limit_enabled',
            'type' => 'boolean',
            'default' => true,
            'group' => 'entry',
            'super_admin_only' => true,
        ],
        [
            /*
             * লিমিট ছাড়া বাকি নয় — মালিকের সুইচ।
             *
             * ── আজকের নিয়ম, আর কেন ওটা বদলানো হচ্ছে না নীরবে ────────
             * এতদিন `credit_limit = 0` মানে ছিল **সীমাহীন**, আর কোডে
             * কারণও লেখা ছিল: শূন্যকে "কিছুই বাকি নয়" ধরলে নতুন
             * গ্রাহকের প্রথম বিলটাই আটকে যেত।
             *
             * মালিকের সিদ্ধান্ত এর উল্টো — শূন্য মানে বাকি নয়, হয় আগে
             * অনলাইনে টাকা, নয় নগদে বিল। কিন্তু নিয়মটা চুপচাপ উল্টে
             * দিলে **যাদের লিমিট বসানোই হয়নি তাঁরা সবাই পরদিন সকালেই
             * আটকে যেতেন** — ABC-তে ১৪৮ জন, আর তাঁদের মধ্যে বড় ডিলারও
             * আছেন।
             *
             * তাই সুইচ, আর ডিফল্ট বন্ধ। মালিক আগে "কাদের লিমিট নেই"
             * তালিকা দেখে লিমিট বসাবেন, তারপর নিজের বেছে নেওয়া দিনে
             * সুইচটা টিপবেন।
             */
            'key' => 'customer.zero_limit_blocks',
            'label' => 'customer::settings.zero_limit_blocks',
            'type' => 'boolean',
            'default' => false,
            'group' => 'entry',
        ],
        /*
         * ⛔ `customer.block_over_limit` তোলা হয়েছে — ২৬ সেপ্টেম্বর ২০২৬।
         * ⓘ ওটার মানে ছিল "সীমা পার হলেও বিল হতে দাও" — সীমা পার হওয়ার
         * দ্বিতীয় দরজা। সীমা চালু থাকলে এখন সে আটকায়ই।
         */

        /*
         * সীমা ছাড়ানোর সতর্কতা — হোম পর্দার করণীয় সারিতে।
         *
         * সীমার দেয়াল আর এটা দুইটা আলাদা প্রশ্ন: প্রথমটা বলে
         * সীমা ছাড়ানো বিল আটকাবে কি না, এটা বলে **যাঁরা ইতিমধ্যেই
         * ছাড়িয়ে গেছেন** তাঁদের কথা মালিককে বলা হবে কি না। বিল আটকানো
         * বন্ধ রেখেও কারা ছাড়িয়েছেন তা জানতে চাওয়া স্বাভাবিক।
         */
        [
            'key' => 'customer.alert_over_limit',
            'label' => 'customer::settings.alert_over_limit',
            'type' => 'boolean',
            'default' => true,
            'group' => 'entry',
        ],

        /*
         * মোট বকেয়ার সীমা — ০ মানে বন্ধ।
         *
         * শূন্যকে সীমা ধরলে সুইচটা চালু করা মাত্রই রোজ সতর্কতা আসত,
         * কারণ বকেয়া সবসময়ই শূন্যের বেশি।
         */
        [
            'key' => 'customer.alert_receivable_over',
            'label' => 'customer::settings.alert_receivable_over',
            'type' => 'integer',
            'default' => 0,
            'group' => 'entry',
        ],

        /*
         * ⭐ মেয়াদ পেরোনো বাকির দেয়াল — বাকি ও আদায় (SAP Credit Management-এর "oldest open item"), ৫ অক্টোবর ২০২৬।
         *
         * ⓘ ১১ অক্টোবর ২০২৬ থেকে এটা **ছাড়ের দিন** — দেয়াল চালু/বন্ধ উপরের সুইচে (`customer.overdue_stop`)। ০ = মেয়াদের
         * পরদিন থেকেই; ৬০ = কোনো বিলের টাকা মেয়াদের ৬০ দিনের বেশি পরেও বাকি থাকলে সেই গ্রাহক নতুন বাকি পান না — পুরো টাকা
         * দিলে কেনা চলে ([[CreditExposure::stopsFor()]])। ⚠️ কেবল বাকির সীমার সুইচ চালু থাকলে।
         * ⛔ মাইগ্রেশন এই ঘরের মান কখনো বদলায় না — চলতি কোম্পানির সেটিং সমন্বয়কারী মালিকের কথায় বসান।
         */
        /*
         * ⭐ মেয়াদ পেরোনো বিল নতুন বাকি থামায় — চালু/বন্ধ, মালিকের উত্তর ১, ১১ অক্টোবর ২০২৬ (বাকি নিয়ন্ত্রণ ধাপ ২.১)।
         *
         * ⓘ মালিক: *"কোনো বিল মেয়াদ পেরোলেই নতুন বাকি নয়, সীমায় জায়গা থাকলেও"*। আগে একটাই ঘর ছিল (দিন, ০ = বন্ধ), তাই
         * "মেয়াদ পেরোলেই" বলা যেত না — ০ মানে ছিল বন্ধ। ⭐ এখন সুইচ আলাদা, আর নিচের দিন কেবল **ছাড়ের দিন** (০ = মেয়াদের
         * পরদিন থেকেই)।
         *
         * ⚠️ ডিফল্ট বন্ধ — চলতি কোম্পানিগুলোর আজকের আচরণ না বদলাতে (যাদের দিন বসানো ছিল, মাইগ্রেশন তাদের সুইচ চালু
         * লেখে, দিনের মান ছোঁয় না)। ⓘ নতুন কোম্পানিতে খোলার দিনেই চালু, ছাড় ০ ([[CustomerCreditDefaults]])।
         * ⛔ সুপার অ্যাডমিনের: এক চাপে সব গ্রাহকের দেয়াল ওঠে-নামে।
         */
        [
            'key' => 'customer.overdue_stop',
            'label' => 'customer::settings.overdue_stop',
            'type' => 'boolean',
            'default' => false,
            'group' => 'entry',
            'super_admin_only' => true,
        ],
        [
            'key' => 'customer.overdue_block_days',
            'label' => 'customer::settings.overdue_block_days',
            'type' => 'integer',
            'default' => 0,
            'group' => 'entry',
            'super_admin_only' => true,
        ],
        [
            'key' => 'customer.show_photo_on_print',
            'label' => 'customer::settings.show_photo_on_print',
            'type' => 'boolean',
            'default' => false,
            'group' => 'print',
        ],
    ],

    /*
     * ⭐ সীমা বাড়ানোর শেষ সই পড়লে নতুন সীমা নিজে বসে — ২ অক্টোবর ২০২৬ ([[ApplyTheLimitOnTheLastSignature]])।
     */
    'listeners' => [
        ApprovalDecided::class => [
            ApplyTheLimitOnTheLastSignature::class,
            // ⭐ সীমা বাড়ানোর অনুরোধ — মালিকের সই পড়লে বসে, "না" হলে থাকে (বাকি নিয়ন্ত্রণ ধাপ ২.৫)
            ApplyTheSignedCreditRequest::class,
        ],
        // ⭐ চেক ফেরত — গ্রাহকের বাকি নিজে থেকেই বন্ধ, খোলেন কেবল মালিক (বাকি নিয়ন্ত্রণ ধাপ ২.৪)
        ChequeBounced::class => [BlockTheCustomerOnABouncedCheque::class],
    ],

    /*
     * ⭐ নতুন কোম্পানির বাকির সুইচ — খোলার দিনেই (মালিকের উত্তর ১, ১১ অক্টোবর ২০২৬; [[CustomerCreditDefaults]])।
     * ⓘ ডিফল্টে নয়, কারণ ডিফল্ট চলতি কোম্পানিতেও গিয়ে পড়ত।
     */
    'provisions' => [
        CustomerCreditDefaults::class,
    ],
];
