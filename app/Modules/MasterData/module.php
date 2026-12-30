<?php

declare(strict_types=1);

use App\Modules\MasterData\Dashboard\MasterDataDashboard;
use App\Modules\MasterData\Models\Brand;
use App\Modules\MasterData\Models\Currency;
use App\Modules\MasterData\Models\Department;
use App\Modules\MasterData\Models\Designation;
use App\Modules\MasterData\Models\EmploymentType;
use App\Modules\MasterData\Models\Location;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\PaymentTerm;
use App\Modules\MasterData\Models\Person;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\MasterData\Models\Bank;
use App\Modules\MasterData\Models\Country;
use App\Modules\MasterData\Models\HsCode;
use App\Modules\MasterData\Models\Incoterm;
use App\Modules\MasterData\Models\Manufacturer;
use App\Modules\MasterData\Models\Importer;
use App\Modules\MasterData\Models\DrugClass;
use App\Modules\MasterData\Models\Generic;
use App\Modules\MasterData\Models\DosageForm;
use App\Modules\MasterData\Models\Strength;
use App\Modules\MasterData\Models\ProductAttribute;
use App\Modules\MasterData\Models\ProductCategory;
use App\Modules\MasterData\Models\SubCategory;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\MasterData\Models\SalesChannel;
use App\Modules\MasterData\Models\Tax;
use App\Modules\MasterData\Models\TransferMode;
use App\Modules\MasterData\Models\Unit;
use App\Modules\MasterData\Models\Vehicle;
use App\Modules\MasterData\Models\VehicleType;
use App\Modules\MasterData\Services\MasterListService;

/**
 * Master Data — প্ল্যান সেকশন ৪ ও Phase 3।
 *
 * এই মডিউলটার নিজের কোনো লেনদেন নেই; এর কাজ বাকি সবাইকে "কী কী বেছে
 * নেওয়া যায়" জোগানো। তাই এটা Sales ও Purchase-এর আগে দরকার — ওরা
 * ট্যাক্স, দর, শর্ত ও এলাকা রেফারেন্স করবে, আর সেগুলো না থাকলে ওই
 * মডিউলগুলোতে হার্ডকোড ঢুকে যেত।
 *
 * প্রতিটা তালিকাই সারি, enum নয়। একটা প্রতিষ্ঠান "ডিলার" নামে নতুন
 * গ্রাহকের ধরন যোগ করতে চাইলে সেটা সেটিংস থেকে করতে পারবে — কোড বদলে
 * নয়। enum লিখলে প্রতিটা নতুন ধরনের জন্য একটা রিলিজ লাগত।
 */
return [
    'code' => 'master_data',

    'name' => [
        'en' => 'Master Data',
        'bn' => 'মাস্টার ডাটা',
    ],

    'version' => '1.0.0',

    /*
     * সাইডবারে কোথায় — নির্ভরতার ক্রম নয়, মানুষের ক্রম।
     *
     * একক, ব্র্যান্ড, এলাকা — কোনো ব্যবসায়িক বিভাগের অধীন নয়, তাই উপরে শিরোনাম ছাড়া।
     *
     * দলগুলোর তালিকা আর কেন এটা `depends_on`-এর থেকে আলাদা:
     * [[ModuleDefinition::NAV_SECTIONS]].
     */
    /*
     * ⭐ সিস্টেমের ভাগে, প্রশাসনের **উপরে** — মালিকের সিদ্ধান্ত,
     * ৫ সেপ্টেম্বর ২০২৬: *"উপরের মাস্টার ডাটা সিস্টেমের উপরে নিয়ে আসো।"*
     *
     * ── কেন সরল, আর যুক্তিটা তাঁর ────────────────────────────────────
     * মাস্টার ডাটা রোজকার কাজ নয় — একবার বসিয়ে বছরের পর বছর ছোঁয়া হয়
     * না, ঠিক সিস্টেম প্রশাসনের মতোই। ⓘ উপরে থাকায় সে রোজ চোখে পড়ত আর
     * নিচের রোজকার মডিউলগুলোকে এক ধাপ নামিয়ে দিত।
     *
     * ⚠️ `order` ৫ — সিস্টেম প্রশাসনের (১০) আগে, ব্যাকআপের (২০) আগে।
     * ⓘ ফাঁক রেখে গোনা হয় যাতে পরে মাঝখানে কিছু বসাতে হলে সবগুলো
     * আবার লিখতে না হয়।
     *
     * ⓘ `top` ভাগটা রয়ে গেল, কিন্তু এখন খালি — ওটার নিজের কোনো শিরোনাম
     * নেই, তাই সাইডবারে কিছুই বদলায় না।
     */
    // ⭐ `collects_lists` — বাকি মডিউলের `master_list` সারিগুলোও এই মেনুতে (মালিক, ৩০ ডিসেম্বর ২০২৬: "100% লিস্ট মাস্টার ডাটায় থাকবে")
    'nav' => ['section' => 'system', 'order' => 70, 'collects_lists' => true],

    // হিসাবের খাত লাগে — দর ও ট্যাক্স শেষমেশ কোন খাতে বসবে তা জানতে
    'depends_on' => ['accounts'],

    'dashboard' => MasterDataDashboard::class,

    'menu' => [
        'dashboard' => [
            ['label' => 'master_data::dashboard.title', 'icon' => 'dashboard', 'route' => 'module.dashboard',
                'route_params' => ['module' => 'master_data'], 'permission' => 'master_data.view'],
        ],

        'master' => [
            /*
             * ⭐ by business kind (owner, 20 Dec 2026) - [[\App\Modules\MasterData\Support\MasterLists]]: without the full list
             *   (Managio's default) a shop sees product lists, payment methods, banks, staff, persons and reason codes; the rest leave
             *   the menu - its own screens with 404 ('setting'), another module's screens and the lists another module also shows
             *   (price lists, Commerce) only from the menu ('shown_when'). Pharmacy lists and product attributes follow the kinds.
             */
            ['label' => 'master_data::menu.locations', 'icon' => 'globe', 'route' => 'master_data.location.index', 'permission' => 'master_data.view', 'setting' => \App\Modules\MasterData\Support\MasterLists::SETTING],
            ['label' => 'master_data::menu.countries', 'icon' => 'globe', 'route' => 'master_data.country.index', 'permission' => 'master_data.view', 'setting' => \App\Modules\MasterData\Support\MasterLists::SETTING],
            ['label' => 'master_data::menu.incoterms', 'icon' => 'share', 'route' => 'master_data.incoterm.index', 'permission' => 'master_data.view', 'setting' => \App\Modules\MasterData\Support\MasterLists::SETTING],
            ['label' => 'master_data::menu.units', 'icon' => 'scale', 'route' => 'master_data.unit.index', 'permission' => 'master_data.view'],
            ['label' => 'master_data::menu.taxes', 'icon' => 'receipt', 'route' => 'master_data.tax.index', 'permission' => 'master_data.view'],
            ['label' => 'master_data::menu.payment_methods', 'icon' => 'wallet', 'route' => 'master_data.payment_method.index', 'permission' => 'master_data.view'],
            ['label' => 'master_data::menu.transfer_modes', 'icon' => 'swap', 'route' => 'master_data.transfer_mode.index', 'permission' => 'master_data.view', 'setting' => \App\Modules\MasterData\Support\MasterLists::SETTING],

            /*
             * ব্র্যান্ড ও শ্রেণি — আগে পণ্যের ফর্মে মুক্ত লেখা ছিল।
             *
             * সুইচের পেছনে নয়: `inventory.brand_enabled` অন্য মডিউলের
             * সেটিং, আর এক মডিউল অন্যের সুইচ দিয়ে নিজের মেনু আটকালে
             * সুইচটা বন্ধ থাকলে সারিটা চিরকাল অদৃশ্য থাকত। ব্র্যান্ড না
             * ব্যবহার করলে তালিকাটা খালি, আর পর্দাই সেটা বলে দেয়।
             */
            ['label' => 'master_data::menu.brands', 'icon' => 'star', 'route' => 'master_data.brand.index', 'permission' => 'master_data.view'],
            ['label' => 'master_data::menu.product_categories', 'icon' => 'grid', 'route' => 'master_data.product_category.index', 'permission' => 'master_data.view'],
            /*
             * ⭐ মালিক, ১৬ ডিসেম্বর ২০২৬: "মাস্টার ডাটা থেকে যত ধরনের ক্রিয়েট আছে সবগুলোরই লিঙ্ক … গোডাউন ক্রিয়েশনের জন্য … হ্যারাসমেন্ট"।
             *   যে তালিকা অন্য মডিউলে তৈরি হয়, সেটা সেখানেই থাকে — এখানে কেবল অতিথি সারি (`from`), অনুমতি সেই মডিউলের।
             *   নতুন দুটো (সাব-ক্যাটাগরি, প্রস্তুতকারক কোম্পানি) পর্দা না আসা পর্যন্ত "শীঘ্রই"।
             */
            ['label' => 'master_data::menu.sub_categories', 'icon' => 'grid', 'route' => 'master_data.sub_category.index', 'permission' => 'master_data.view'],
            ['label' => 'master_data::menu.manufacturers', 'icon' => 'building', 'route' => 'master_data.manufacturer.index', 'permission' => 'master_data.view', 'shown_when' => [\App\Modules\MasterData\Support\MasterLists::class, 'pharmacy', []]],
            // ⭐ ফার্মেসির তালিকা (মালিক, ১৮ ডিসেম্বর ২০২৬)
            ['label' => 'master_data::menu.importers', 'icon' => 'building', 'route' => 'master_data.importer.index', 'permission' => 'master_data.view', 'setting' => \App\Modules\MasterData\Support\MasterLists::SETTING],
            ['label' => 'master_data::menu.generics', 'icon' => 'list', 'route' => 'master_data.generic.index', 'permission' => 'master_data.view', 'shown_when' => [\App\Modules\MasterData\Support\MasterLists::class, 'pharmacy', []]],
            ['label' => 'master_data::menu.strengths', 'icon' => 'list', 'route' => 'master_data.strength.index', 'permission' => 'master_data.view', 'shown_when' => [\App\Modules\MasterData\Support\MasterLists::class, 'pharmacy', []]],
            ['label' => 'master_data::menu.dosage_forms', 'icon' => 'list', 'route' => 'master_data.dosage_form.index', 'permission' => 'master_data.view', 'shown_when' => [\App\Modules\MasterData\Support\MasterLists::class, 'pharmacy', []]],
            ['label' => 'master_data::menu.drug_classes', 'icon' => 'grid', 'route' => 'master_data.drug_class.index', 'permission' => 'master_data.view', 'shown_when' => [\App\Modules\MasterData\Support\MasterLists::class, 'pharmacy', []]],
            ['label' => 'master_data::menu.product_attributes', 'icon' => 'list', 'route' => 'master_data.product_attribute.index', 'permission' => 'master_data.view', 'shown_when' => [\App\Modules\MasterData\Support\MasterLists::class, 'attributes', []]],
            ['label' => 'master_data::menu.hs_codes', 'icon' => 'book', 'route' => 'master_data.hs_code.index', 'permission' => 'master_data.view', 'setting' => \App\Modules\MasterData\Support\MasterLists::SETTING],
            ['label' => 'master_data::menu.products_link', 'icon' => 'inventory', 'route' => 'inventory.product.index', 'permission' => 'inventory.product.view', 'from' => 'inventory', 'shown_when' => [\App\Modules\MasterData\Support\MasterLists::class, 'full', []]],
            ['label' => 'master_data::menu.warehouses_link', 'icon' => 'building', 'route' => 'inventory.warehouse.index', 'permission' => 'inventory.warehouse.view', 'from' => 'inventory', 'shown_when' => [\App\Modules\MasterData\Support\MasterLists::class, 'warehouses', []]],
            ['label' => 'master_data::menu.payment_terms', 'icon' => 'calendar', 'route' => 'master_data.term.index', 'permission' => 'master_data.view', 'setting' => \App\Modules\MasterData\Support\MasterLists::SETTING],
            ['label' => 'master_data::menu.price_lists', 'icon' => 'list', 'route' => 'master_data.price_list.index', 'permission' => 'master_data.view', 'shown_when' => [\App\Modules\MasterData\Support\MasterLists::class, 'full', []]],
            ['label' => 'master_data::menu.party_types', 'icon' => 'people', 'route' => 'master_data.party_type.index', 'permission' => 'master_data.view', 'setting' => \App\Modules\MasterData\Support\MasterLists::SETTING],
            ['label' => 'master_data::menu.customers_link', 'icon' => 'customer', 'route' => 'customer.index', 'permission' => 'customer.view', 'from' => 'customer', 'shown_when' => [\App\Modules\MasterData\Support\MasterLists::class, 'full', []]],
            ['label' => 'master_data::menu.suppliers_link', 'icon' => 'supplier', 'route' => 'supplier.index', 'permission' => 'supplier.view', 'from' => 'supplier', 'shown_when' => [\App\Modules\MasterData\Support\MasterLists::class, 'full', []]],
            ['label' => 'master_data::sales_channel.title', 'icon' => 'share', 'route' => 'master_data.sales_channel.index', 'permission' => 'master_data.view', 'setting' => \App\Modules\MasterData\Support\MasterLists::SETTING],
            ['label' => 'sales::crm.opportunity_stages', 'icon' => 'list', 'route' => 'master_data.opportunity_stage.index', 'permission' => 'master_data.view', 'setting' => \App\Modules\MasterData\Support\MasterLists::SETTING],
            ['label' => 'master_data::menu.reason_codes', 'icon' => 'help', 'route' => 'master_data.reason.index', 'permission' => 'master_data.view'],

            /*
             * খরচের কেন্দ্র — কোন রুটে কত খরচ।
             *
             * খাত বলে কী খরচ, কেন্দ্র বলে কোথায়। ৪% মার্জিনের ব্যবসায়
             * একটা রুটের খরচ তার মার্জিনের চেয়ে বেশি হওয়া সম্ভব, আর
             * মোট হিসাবে সেটা দেখাই যায় না।
             */
            ['label' => 'master_data::menu.cost_centers', 'icon' => 'columns', 'route' => 'master_data.cost_center.index', 'permission' => 'master_data.view', 'setting' => \App\Modules\MasterData\Support\MasterLists::SETTING],

            /*
             * যাঁদের সাথে টাকার সম্পর্ক — মালিক, অংশীদার, আত্মীয়, আমানতের ধারক।
             *
             * অর্থ মডিউলের পাঁচটা পর্দা এই একটা তালিকা থেকেই "কে" বাছে
             * (১৩ সেপ্টেম্বর ২০২৬), তাই সারিটা মাস্টার ডাটায় — পাঁচ
             * জায়গার মালিক একজন নয়, তালিকা একটাই।
             */
            ['label' => 'master_data::menu.people', 'icon' => 'people', 'route' => 'master_data.person.index', 'permission' => 'master_data.view'],

            /*
             * টাকার শ্রেণি — আদায়/প্রদান ভাউচারের "কী ধরনের টাকা"।
             *
             * ⭐ সারিটার সাথে হিসাবের খাত বাঁধা থাকে, তাই এটা কেবল একটা
             * লেবেলের তালিকা নয় — এখানে ভুল খাত বসালে আগামীকাল থেকে
             * প্রতিটা আদায় ভুল জায়গায় বসবে। তাই পর্দাটা মাস্টার ডাটায়,
             * যেখানে বদলটা অডিটে বসে।
             */
            ['label' => 'master_data::menu.money_categories', 'icon' => 'wallet', 'route' => 'master_data.money_category.index', 'permission' => 'master_data.view', 'setting' => \App\Modules\MasterData\Support\MasterLists::SETTING],
            ['label' => 'master_data::menu.banks', 'icon' => 'building', 'route' => 'master_data.bank.index', 'permission' => 'master_data.view'],
            ['label' => 'master_data::menu.coa_link', 'icon' => 'book', 'route' => 'accounts.coa.index', 'permission' => 'accounts.coa.view', 'from' => 'accounts', 'shown_when' => [\App\Modules\MasterData\Support\MasterLists::class, 'full', []]],
            ['label' => 'master_data::menu.tills_link', 'icon' => 'cash', 'route' => 'accounts.till.index', 'permission' => 'accounts.till.view', 'from' => 'accounts', 'shown_when' => [\App\Modules\MasterData\Support\MasterLists::class, 'full', []]],

            // প্রতিষ্ঠানের গড়ন — কর্মীর তালিকা এই তিনটার উপর দাঁড়ায়
            ['label' => 'master_data::menu.departments', 'icon' => 'building', 'route' => 'master_data.department.index', 'permission' => 'master_data.view', 'setting' => \App\Modules\MasterData\Support\MasterLists::SETTING],
            ['label' => 'master_data::menu.designations', 'icon' => 'star', 'route' => 'master_data.designation.index', 'permission' => 'master_data.view', 'setting' => \App\Modules\MasterData\Support\MasterLists::SETTING],
            ['label' => 'master_data::menu.employment_types', 'icon' => 'book', 'route' => 'master_data.employment_type.index', 'permission' => 'master_data.view', 'setting' => \App\Modules\MasterData\Support\MasterLists::SETTING],
            ['label' => 'master_data::menu.employees_link', 'icon' => 'people', 'route' => 'hr.employee.index', 'permission' => 'hr.employee.view', 'from' => 'hr'],

            /*
             * তিনটা সারি সুইচের পেছনে।
             *
             * এক মুদ্রার প্রতিষ্ঠানে "মুদ্রা" আর "বিনিময় হার" মেনুতে
             * থাকলে প্রতিবার সেগুলো এড়িয়ে যেতে হত, আর যার নিজের গাড়ি
             * নেই তার বহরের তালিকা চিরকাল খালি থাকত — খালি তালিকা
             * দেখলে মানুষ ভাবে কিছু হারিয়ে গেছে।
             */
            ['label' => 'master_data::menu.currencies', 'icon' => 'cash', 'route' => 'master_data.currency.index', 'permission' => 'master_data.view', 'setting' => 'master_data.multi_currency_enabled', 'shown_when' => [\App\Modules\MasterData\Support\MasterLists::class, 'full', []]],
            ['label' => 'master_data::menu.vehicle_types', 'icon' => 'sort', 'route' => 'master_data.vehicle_type.index', 'permission' => 'master_data.view', 'setting' => 'master_data.vehicle_enabled', 'shown_when' => [\App\Modules\MasterData\Support\MasterLists::class, 'full', []]],
            ['label' => 'master_data::menu.vehicles', 'icon' => 'share', 'route' => 'master_data.vehicle.index', 'permission' => 'master_data.view', 'setting' => 'master_data.vehicle_enabled', 'shown_when' => [\App\Modules\MasterData\Support\MasterLists::class, 'full', []]],

            /*
             * ⚠️ নম্বর সিরিজের সারিটা এখান থেকে **সিস্টেম প্রশাসনে**
             * সরেছে — মালিকের প্রশ্ন, ৫ সেপ্টেম্বর ২০২৬:
             * *"Document number series এখনো মাস্টার ডাটাতে কী করে?"*
             *
             * ⭐ আর তাঁর নিজের মাপকাঠিই উত্তরটা দেয়: **মাস্টারে তৈরি
             * হয়, কন্ট্রোল প্যানেলে নিয়ন্ত্রণ হয়।** ⓘ নম্বর সিরিজ
             * কেউ তৈরি করে না — কোম্পানি খোলার সময় সিস্টেম নিজে
             * বসায়, আর পর্দায় কেবল `index` ও `update` আছে, কোনো
             * `create`/`destroy` নেই। যেখানে তৈরিই হয় না, সেটা মাস্টার
             * ডাটা নয়।
             *
             * ⓘ ঠিকানাটা (`master-data/number-series`) রয়ে গেছে —
             * বুকমার্ক ভাঙে না, আর রুটের নাম বদলানো আলাদা কাজ।
             */
        ],
    ],

    /*
     * ⭐ হাতে লেখা নাম → মানুষের সারি; কথাটা MasterData-রই।
     *
     * ⚠️ ২১ সেপ্টেম্বর ২০২৬: আগে Accounts সরাসরি `PersonResolver` ডাকত,
     * আর তাতে তীরটা উল্টো হত — নিচের `depends_on`-এ লেখা আছে এই মডিউল
     * accounts চেনে, উল্টোটা নয়। ⛔ ঘোষণা করলে চক্র হত।
     *
     * ⓘ এখন কথাটা যার, সে-ই বলে; Accounts কেবল চুক্তিটা চায়।
     */
    'bindings' => [
        \App\Core\Contracts\TurnsATypedNameIntoAParty::class => \App\Modules\MasterData\Services\TypedNamesBecomePeople::class,
        \App\Core\Contracts\PresetsPartyKinds::class => \App\Modules\MasterData\Services\PartyKindPresets::class,
    ],

    /*
     * ⭐ ভাউচারের ফর্মে এই মডিউলের তালিকা — ২১ সেপ্টেম্বর ২০২৬।
     *
     * ⚠️ আগে Accounts-এর কন্ট্রোলার এই মডিউলের মডেল সরাসরি ডাকত,
     * অথচ নিচের `depends_on`-এ লেখা আছে এই মডিউল accounts চেনে —
     * উল্টোটা নয়। ⛔ ঘোষণা করলে চক্র হত।
     *
     * ⓘ ঘরটা ভাউচারের পর্দায় বসে, কিন্তু তালিকাটা যার, সে-ই দেয়
     * ([[App\Core\Contracts\OffersChoicesOnAForm]])।
     */
    'form_choices' => [
        \App\Modules\MasterData\Services\MasterListsOnTheVoucherForm::class,
    ],

    'permissions' => [
        'master_data.view',
        'master_data.manage',

        /*
         * মোছার চাবি আলাদা, আর সেটা মালিকের (মালিকের সিদ্ধান্ত,
         * ২০২৬-০৮-০৯)।
         *
         * manage থাকলেই সবকিছু করা যায় — নতুন বানানো, সম্পাদনা,
         * নিষ্ক্রিয় করা। ওগুলো ফেরানো যায়। মোছা যায় না: কোথাও ব্যবহার
         * না হওয়া সারি সত্যিই টেবিল থেকে চলে যায়, আর ভুল হলে ফেরার
         * কোনো পথ নেই।
         *
         * তাই যে মানুষটা রোজ মাস্টার ডাটা সামলান তাঁর হাতে এটা থাকে না।
         */
        'master_data.delete',
    ],

    /* নতুন ইনস্টলে (§৫): HR ও Manager মাস্টার-ডাটা দেখা (বিভাগ·পদবি·কর্মধরন)। */
    'role_templates' => [
        // ⭐ ডিজিটাল কমার্সের ভূমিকা — এই মডিউলের নিজের চাবি; ভূমিকার পর্দায় "কমার্স"-এর নিচে, পাশে এই মডিউলের নাম (১৬ ডিসেম্বর ২০২৬)
        'Commerce Manager' => ['master_data.view', 'master_data.manage'],
        'Commerce Staff' => ['master_data.view'],
        /*
         * কাউন্টার — প্রতিটা কোম্পানিতে ডিফল্টে। মালিক, ২৭ সেপ্টেম্বর ২০২৬: *"bosiye daw"*।
         * ⓘ কাউন্টারের কর্মী সব ডিলার দেখেন (মালিক, ২৬ সেপ্টেম্বর) — নাহলে বিল করবেন কীভাবে।
         */
        'Counter' => [
            'master_data.view',
        ],
        /*
         * ⭐ হিসাবরক্ষক — প্রতিটা কোম্পানিতে ডিফল্টে থাকে। মালিকের নির্দেশ, ২৭
         * সেপ্টেম্বর ২০২৬: *"Accountant role by defolt erp te create thakbe"*।
         * ⓘ জমার দাবির মঞ্জুরি কেবল তাঁর (মালিক, ২৬ সেপ্টেম্বর)।
         */
        'Accountant' => [
            'master_data.view',
        ],
        'HR' => ['master_data.view'],
        'Manager' => [
            'master_data.view',
            // ⭐ মালিকের ভূমিকা-ভাগ, ২৭ সেপ্টেম্বর ২০২৬ (*"baki sob tumar poramorso motei koro"*)
            'master_data.manage',
        ],
    ],

    // এই মডিউলের নিজের কোনো ডকুমেন্ট নম্বর নেই — মাস্টার রেকর্ডের কোড
    // ব্যবহারকারী নিজেই দেয়, কারণ সেগুলো ব্যবসার ভাষা ("PCS", "CTN")

    /*
     * নতুন কোম্পানি হলে ডিফল্ট তালিকাগুলো এখান থেকে বসে — একক, কর,
     * পরিশোধের শর্ত, কারণ কোড।
     *
     * accounts-এর পরে চলে, আর সেটা এখানে লেখা নেই: depends_on-এ
     * accounts আছে, আর ModuleRegistry নির্ভরতার ক্রমেই ফেরত দেয়।
     * ক্রমটা জরুরি — করের সারি নিজের হিসাব-খাত খোঁজে, আর ছক না বসলে
     * সেই খাত থাকত না।
     */
    'provisions' => [
        MasterListService::class,
    ],

    'drill_sources' => [
        'location' => Location::class,
        'unit' => Unit::class,
        'tax' => Tax::class,
        'payment_term' => PaymentTerm::class,
        'price_list' => PriceList::class,
        'party_type' => PartyType::class,
        'sales_channel' => SalesChannel::class,
        'reason_code' => ReasonCode::class,
        'currency' => Currency::class,
        'department' => Department::class,
        'designation' => Designation::class,
        'employment_type' => EmploymentType::class,
        'vehicle_type' => VehicleType::class,
        'vehicle' => Vehicle::class,
        'transfer_mode' => TransferMode::class,
        'person' => Person::class,
    ],

    /*
     * ব্যক্তি একটা পক্ষ — মালিকের তালিকার "Others"।
     *
     * ── কেন এটা লাগল, ১৪ সেপ্টেম্বর ২০২৬ ───────────────────────────
     * মালিক আদায় ভাউচারে চার ধরনের পক্ষ চেয়েছেন: গ্রাহক, সরবরাহকারী,
     * কর্মী, আর **অন্যান্য**। প্রথম তিনটার নিজের তালিকা আছে; চতুর্থটার
     * জন্য [[Person]] তালিকাটা গত সপ্তাহেই বসেছে, ঠিক এই কাজের জন্য —
     * "যাঁদের সাথে ব্যবসার টাকার সম্পর্ক আছে"।
     *
     * ⛔ ঘোষণাটা না দিলে "অন্যান্য" মানে হত আবার মুক্ত লেখা, আর তখন
     * `Person` তালিকাটা বানানোর পুরো কারণটাই — *"একই মালিক আবার
     * বিনিয়োগ করলে আবার নাম লিখতে হবে?"* — এই এক পর্দায় ফিরে আসত।
     */
    'parties' => [
        'person' => 'master_data::menu.people',
    ],

    /*
     * একই নামে দুইটা মাস্টার নয় — নাম মিললে DuplicationEngine সতর্ক করে থামে
     * ([[MasterListService::create()]] দরজাটা ডাকে)। একটা ঘোষণা, আর
     * MasterListController-এর প্রতিটা তালিকা ঢাকা পড়ে।
     *
     * ── কেন সবগুলো এখানে, যদিও Vehicle-এর plate ও Currency-র code আলাদাও অনন্য ──
     * ওই অনন্যতাগুলো হুবহু-মিল ধরে (একই code দুইবার নয়)। কিন্তু ডুপ্লিকেট
     * সাধারণত নামে আসে — "নেসলে" আর "Nestle", "চাল ৫০ কেজি" আর "চাল ৫০কেজি"।
     * তাই নাম-পাহারা আলাদা, আর প্রতিটা তালিকার দরকার।
     *
     * ⓘ CostCenter is not here - it is the Accounts module's own model, declared in Accounts/module.php (the rule sits
     *   with the model)
     */
    'duplicates' => [
        ['model' => Brand::class, 'name' => ['name_en', 'name_bn']],
        ['model' => ProductCategory::class, 'name' => ['name_en', 'name_bn']],
        ['model' => SubCategory::class, 'name' => ['name_en', 'name_bn']],
        ['model' => Manufacturer::class, 'name' => ['name_en', 'name_bn']],
        ['model' => Importer::class, 'name' => ['name_en', 'name_bn']],
        ['model' => DrugClass::class, 'name' => ['name_en', 'name_bn']],
        ['model' => Generic::class, 'name' => ['name_en', 'name_bn']],
        ['model' => DosageForm::class, 'name' => ['name_en', 'name_bn']],
        ['model' => Strength::class, 'name' => ['name_en', 'name_bn']],
        ['model' => Country::class, 'name' => ['name_en', 'name_bn']],
        ['model' => HsCode::class, 'name' => ['name_en', 'name_bn']],
        ['model' => ProductAttribute::class, 'name' => ['name_en', 'name_bn']],
        ['model' => Bank::class, 'name' => ['name_en', 'name_bn']],
        ['model' => Incoterm::class, 'name' => ['name_en', 'name_bn']],
        ['model' => Unit::class, 'name' => ['name_en', 'name_bn']],
        ['model' => Tax::class, 'name' => ['name_en', 'name_bn']],
        ['model' => PaymentTerm::class, 'name' => ['name_en', 'name_bn']],
        ['model' => PartyType::class, 'name' => ['name_en', 'name_bn']],
        ['model' => SalesChannel::class, 'name' => ['name_en', 'name_bn']],
        ['model' => PriceList::class, 'name' => ['name_en', 'name_bn']],
        ['model' => ReasonCode::class, 'name' => ['name_en', 'name_bn']],
        ['model' => Currency::class, 'name' => ['name_en', 'name_bn']],
        ['model' => Department::class, 'name' => ['name_en', 'name_bn']],
        ['model' => Designation::class, 'name' => ['name_en', 'name_bn']],
        ['model' => EmploymentType::class, 'name' => ['name_en', 'name_bn']],
        ['model' => VehicleType::class, 'name' => ['name_en', 'name_bn']],
        ['model' => TransferMode::class, 'name' => ['name_en', 'name_bn']],
        ['model' => Vehicle::class, 'name' => ['name_en', 'name_bn']],
        ['model' => PaymentMethod::class, 'name' => ['name_en', 'name_bn']],

        /*
         * ⭐ মানুষের সারিটা বাকিদের থেকে আলাদা — এখানে `phone`-ও আছে।
         *
         * ── কেন নামে পাহারা নরম রাখতেই হবে ──────────────────────────
         * ⚠️ উপরের তালিকাগুলোয় একই নামে দুইটা সারি মানে প্রায় নিশ্চিতভাবে
         * ভুল — দুইটা "কেজি" বা দুইটা "নেসলে" হয় না। **মানুষে উল্টো:**
         * দুইজন সত্যিকারের আলাদা মানুষের নাম সত্যিই এক হতে পারে ("মোঃ
         * রহিম" বহু)। রিপো এই সিদ্ধান্তটা আগেই নিয়েছে —
         * [[EveryMasterNamesItsDuplicateGuardTest]]-এ `Employee`-র ছাড়ে
         * হুবহু এই কারণটা লেখা।
         *
         * তাই নাম কেবল **সতর্ক করে** (`allow_duplicate` টিকে এগোনো যায়,
         * আর override অডিটে বসে), আর মোবাইল **থামায়** — একটা নম্বর
         * দুইজনের হয় না। ঠিক [[App\Modules\Customer\Models\Customer]]-এর
         * ধরন, আর একই কারণে।
         */
        ['model' => Person::class, 'name' => ['name_en', 'name_bn'], 'phone' => ['mobile']],
    ],

    'settings' => [
        [
            // ⭐ the full master list - every list in the menu (owner, 20 Dec 2026); off in Managio, a shop sees what it uses
            //   ([[\App\Modules\MasterData\Support\MasterLists]])
            'key' => \App\Modules\MasterData\Support\MasterLists::SETTING,
            'label' => 'master_data::settings.full_list',
            'type' => 'boolean',
            'default' => true, // ⭐ এক সফটওয়্যার, সবখানে সব চালু — কেবল কোনো কোম্পানির নিজের সুইচ বন্ধ করে (মালিক, ২২ ডিসেম্বর ২০২৬)
            'group' => 'screens',
        ],
        [
            'key' => 'master_data.region_enabled',
            'label' => 'master_data::settings.region_enabled',
            'type' => 'boolean',
            'default' => false,
            'group' => 'location',
        ],
        [
            'key' => 'master_data.territory_enabled',
            'label' => 'master_data::settings.territory_enabled',
            'type' => 'boolean',
            'default' => true,
            'group' => 'location',
        ],
        [
            'key' => 'master_data.multi_unit_enabled',
            'label' => 'master_data::settings.multi_unit_enabled',
            'type' => 'boolean',
            'default' => true,
            'group' => 'entry',
        ],

        /*
         * দুইটাই ডিফল্টে বন্ধ।
         *
         * অন্য সুইচগুলো ডিফল্টে খোলা, কারণ ওগুলো ছাড়া কাজই চলে না।
         * এই দুইটা উল্টো: বেশিরভাগ প্রতিষ্ঠান এক মুদ্রায় চলে আর
         * ভাড়ার গাড়িতে মাল পাঠায়। খোলা রাখলে সবাইকে প্রথম দিনেই
         * তিনটা অপ্রয়োজনীয় মেনু সরাতে হত।
         */
        [
            'key' => 'master_data.multi_currency_enabled',
            'label' => 'master_data::settings.multi_currency_enabled',
            'type' => 'boolean',
            'default' => false,
            'group' => 'entry',
        ],
        [
            'key' => 'master_data.vehicle_enabled',
            'label' => 'master_data::settings.vehicle_enabled',
            'type' => 'boolean',
            'default' => false,
            'group' => 'entry',
        ],
    ],

    /*
     * ⭐ রিপোর্টের সাধারণ ছাঁকনি — ব্র্যান্ড, শ্রেণি আর এলাকা মাস্টার-ডাটার ([[ReportFilters]], রিপোর্ট সেন্টার ধাপ ১)।
     * ⓘ পর্দা বাছাই-ঘর আঁকে, আর ইঞ্জিন ঠিকানার মান এই তালিকা দিয়ে মেলায় — বাইরের নম্বর এলে রিপোর্টই ফেরে।
     */
    'report_filters' => [
        'brand_id' => \App\Modules\MasterData\Reports\Filters\BrandFilter::class,
        'category_id' => \App\Modules\MasterData\Reports\Filters\CategoryFilter::class,
        'location_id' => \App\Modules\MasterData\Reports\Filters\LocationFilter::class,
        // ⭐ পক্ষের ধরন — ইঞ্জিনের নামে (`party_type` → `party_type_id`); ফোনের রিপোর্ট-পর্দার বাছাই (১৭ অক্টোবর ২০২৬)
        'party_type_id' => \App\Modules\MasterData\Reports\Filters\PartyTypeFilter::class,
        'person_id' => \App\Modules\MasterData\Reports\Filters\PersonFilter::class,
        'department_id' => \App\Modules\MasterData\Reports\Filters\DepartmentFilter::class,
    ],
];
