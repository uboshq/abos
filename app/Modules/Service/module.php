<?php

declare(strict_types=1);

use App\Core\Engines\Print\PaperSize;
use App\Modules\Service\Dashboard\ServiceDashboard;
use App\Modules\Service\Models\JobCard;

/*
 * ⭐ সার্ভিস ম্যানেজমেন্ট — মেরামত ও সার্ভিস সেন্টার (মালিক, ১২ ডিসেম্বর ২০২৬: "মেরামত POS-এ নয়, আলাদা মডিউল")।
 * পরিকল্পনা: E:\ABOS\মালিকের-ফাইল\সার্ভিস-ম্যানেজমেন্ট-পরিকল্পনা-১৬-ডিসেম্বর.md (১৪ অংশ, ধাপ S1–S6) ·
 * মিলানো: RepairDesk, RepairShopr, ServiceM8, Odoo Repair/Field Service, Dynamics 365 Field Service, SAP Service।
 *
 * ⓘ খাতা রাখে না — রেস্টুরেন্টের মতোই "সাজানোর স্তর": যন্ত্রাংশ কাটে মজুদ, বিল করে বিক্রয়, টাকা নেয় POS কাউন্টার,
 *   সই নেয় অনুমোদন, খবর পাঠায় নোটিশ/SMS। ⛔ এখানে নিজের মজুদ বা নিজের টাকার খাতা বানানো নিষেধ — দুই জায়গায় দুই হিসাব হত।
 * ⓘ IMEI/সিরিয়াল আর RMA আগে থেকেই মজুদে ([[SerialNumberService]], [[RmaService]]) — এখানে কেবল ব্যবহার।
 */
/*
 * ⭐ মেনু — আন্তর্জাতিক ক্রমে (পরিকল্পনার "ঙ"): ড্যাশবোর্ড → নতুন জব কার্ড (CTA) → কাজের ধারা → তালিকা → রিপোর্ট → সেটিংস।
 * ⓘ S6-এ সব সারি তৈরি — `planned` আর নেই; নতুন অসমাপ্ত সারি হলে `planned => true` আর রুট নয় ([[ModuleMenuTest]])।
 * ⓘ IMEI খোঁজা মজুদের পাতা, অতিথি সারি (`from`) — অনুমতি আর সুইচ মজুদেরই; একই পাতা দুই মেনুতে থাকায় `_via=service`
 *   বসে আর মডিউলটা ধরা থাকে ([[MenuBuilder::keepTheHost()]])।
 */
$menu = [
    'dashboard' => [
        ['label' => 'service::menu.dashboard', 'icon' => 'dashboard', 'route' => 'module.dashboard',
            'route_params' => ['module' => 'service'], 'permission' => 'service.view'],
    ],
    'transactions' => [
        // ⭐ জব কার্ড — S2 (জমা নেওয়া, ওয়ারেন্টি যাচাই, স্লিপ আর ট্যাগ, SMS)
        ['label' => 'service::menu.new_job', 'icon' => 'plus', 'route' => 'service.job.create', 'permission' => 'service.job.create', 'cta' => true],
        ['label' => 'service::menu.jobs', 'icon' => 'list', 'route' => 'service.job.index', 'permission' => 'service.job.view'],
        // ⭐ ফাঁক ১৫ — প্রতিষ্ঠানের অনেক যন্ত্র একসাথে
        ['label' => 'service::menu.batch_new', 'icon' => 'plus', 'route' => 'service.batch.create', 'permission' => 'service.job.create'],
        // ⭐ S3 — বোর্ড আর তিনটা কাজের সারি (জব কার্ডের তালিকাই, ধাপ ধরে ছাঁকা)
        // ⭐ টেকনিশিয়ানের হাতের পর্দা (ফোনে)
        ['label' => 'service::menu.contacts_due', 'icon' => 'chat', 'route' => 'service.contacts.due', 'permission' => 'service.job.view'], // ⭐ ফাঁক ১৩২
        ['label' => 'service::menu.insurance', 'icon' => 'wallet', 'route' => 'service.insurance.index', 'permission' => 'service.job.bill'], // ⭐ ফাঁক ১৫৮
        ['label' => 'service::menu.shift_notes', 'icon' => 'chat', 'route' => 'service.shift.index', 'permission' => 'service.job.view'], // ⭐ ফাঁক ১৫৪
        ['label' => 'service::menu.my_jobs', 'icon' => 'check', 'route' => 'service.my.index', 'permission' => 'service.job.view'],
        ['label' => 'service::menu.board', 'icon' => 'grid', 'route' => 'service.board', 'permission' => 'service.job.view'],
        ['label' => 'service::menu.diagnosis', 'icon' => 'check', 'route' => 'service.job.index', 'route_params' => ['state' => JobCard::DIAGNOSING],
            'permission' => 'service.job.view'],
        ['label' => 'service::menu.awaiting_consent', 'icon' => 'clock', 'route' => 'service.job.index', 'route_params' => ['state' => JobCard::AWAITING_CONSENT],
            'permission' => 'service.job.view'],
        ['label' => 'service::menu.ready', 'icon' => 'check-circle', 'route' => 'service.job.index', 'route_params' => ['state' => JobCard::READY],
            'permission' => 'service.job.view'],
        // ⭐ S4 — ব্র্যান্ডে পাঠানো, ওয়ারেন্টির দাবি, যন্ত্রাংশের চাহিদা
        ['label' => 'service::menu.rma', 'icon' => 'share', 'route' => 'service.rma.index', 'permission' => 'service.job.view'],
        ['label' => 'service::menu.warranty_claims', 'icon' => 'receipt', 'route' => 'service.claim.index', 'permission' => 'service.job.view'],
        ['label' => 'service::menu.parts_requests', 'icon' => 'inventory', 'route' => 'service.parts.index', 'permission' => 'service.job.view'],
        // ⭐ S5 — পড়ে থাকা যন্ত্র
        // ⭐ S6 — আনা-নেওয়া আর লোনার
        ['label' => 'service::menu.trips', 'icon' => 'share', 'route' => 'service.trip.index', 'permission' => 'service.job.view'],
        ['label' => 'service::menu.loaners', 'icon' => 'list', 'route' => 'service.loaner.index', 'permission' => 'service.job.view'],
        ['label' => 'service::menu.abandoned', 'icon' => 'trash', 'route' => 'service.abandoned.index', 'permission' => 'service.job.view'],
    ],
    'master' => [
        ['label' => 'service::menu.serial_lookup', 'icon' => 'list', 'route' => 'inventory.serial.index',
            'permission' => 'inventory.serial.view', 'from' => 'inventory'],
        ['label' => 'service::menu.technicians', 'icon' => 'people', 'route' => 'service.technician.index', 'permission' => 'service.job.view'],
        ['label' => 'service::menu.tools', 'icon' => 'settings', 'route' => 'service.tool.index', 'permission' => 'service.technician.manage'], // ⭐ ফাঁক ১৪৮
        ['label' => 'service::menu.skills_matrix', 'icon' => 'people', 'route' => 'service.report.skills', 'permission' => 'service.job.view'], // ⭐ ফাঁক ২৫৬
        ['label' => 'service::menu.bulletins', 'icon' => 'list', 'route' => 'service.bulletin.index', 'permission' => 'service.technician.manage'], // ⭐ ফাঁক ২৩৪
        ['label' => 'service::menu.equipment', 'icon' => 'inventory', 'route' => 'service.equipment.index', 'permission' => 'service.job.view'], // ⭐ ফাঁক ২৩৬
        ['label' => 'service::menu.ewaste', 'icon' => 'settings', 'route' => 'service.ewaste.index', 'permission' => 'service.technician.manage'], // ⭐ ফাঁক ১৫৬
        // ⭐ S5 — সেবার দামের তালিকা
        ['label' => 'service::menu.price_list', 'icon' => 'wallet', 'route' => 'service.price.index', 'permission' => 'service.job.view'],
        ['label' => 'service::menu.part_fits', 'icon' => 'wallet', 'route' => 'service.fit.index', 'permission' => 'service.job.view'], // ⭐ ফাঁক ১৪১
        // ⓘ ধাপ S6 (পরে, মালিকের OK নিয়ে) — এন্টারপ্রাইজের জন্য
        // ⭐ S6 — সেবা চুক্তি আর বাড়তি ওয়ারেন্টি
        ['label' => 'service::menu.contracts', 'icon' => 'book', 'route' => 'service.contract.index', 'permission' => 'service.job.view'],
        // ⭐ ফাঁক ১০৯ — আগে কেনা সার্ভিস প্যাকেজ
        ['label' => 'service::menu.packages', 'icon' => 'wallet', 'route' => 'service.package.index', 'permission' => 'service.job.view'],
        // ⭐ S6 ধাপ ৩ — মাঠের সেবা (দিনের তালিকা; টেকনিশিয়ান নিজেরটা)
        ['label' => 'service::menu.field_service', 'icon' => 'globe', 'route' => 'service.field.index', 'permission' => 'service.job.view'],
        // ⭐ ফাঁক ৬৩ — মাঠের ভিজিটের ক্যালেন্ডার
        ['label' => 'service::menu.field_board', 'icon' => 'calendar', 'route' => 'service.field.board', 'permission' => 'service.job.view'],
        ['label' => 'service::menu.day_sheet', 'icon' => 'list', 'route' => 'service.field.day_sheet', 'permission' => 'service.job.view'], // ⭐ ফাঁক ২৪৭
        // ⭐ ১৮ ডিসেম্বর — অনলাইনে আসা মেরামতের অনুরোধ
        ['label' => 'service::menu.today', 'icon' => 'calendar', 'route' => 'service.today', 'permission' => 'service.job.view'], // ⭐ ফাঁক ১৮৬
        ['label' => 'service::menu.picklist', 'icon' => 'inbox', 'route' => 'service.picklist', 'permission' => 'service.job.view'], // ⭐ ফাঁক ১৯১
        ['label' => 'service::menu.unbilled', 'icon' => 'wallet', 'route' => 'service.unbilled', 'permission' => 'service.job.bill'], // ⭐ ফাঁক ২০২
        ['label' => 'service::menu.part_returns', 'icon' => 'swap', 'route' => 'service.part_returns', 'permission' => 'service.part_return'], // ⭐ ফাঁক ২০৪
        ['label' => 'service::menu.books_match', 'icon' => 'wallet', 'route' => 'service.books', 'permission' => 'service.books.view'], // ⭐ ফাঁক ২০৫, ২০৬
        ['label' => 'service::menu.costs', 'icon' => 'outbox', 'route' => 'service.costs', 'permission' => 'service.job.bill'], // ⭐ ফাঁক ২০৭, ২০৮
        ['label' => 'service::menu.van_shrinkage', 'icon' => 'inbox', 'route' => 'service.van_shrinkage', 'permission' => 'service.technician.manage'], // ⭐ ফাঁক ২০৯
        ['label' => 'service::menu.loose_ends', 'icon' => 'wallet', 'route' => 'service.loose_ends', 'permission' => 'service.job.bill'], // ⭐ ফাঁক ২১০–২১২
        ['label' => 'service::menu.month_end', 'icon' => 'calendar', 'route' => 'service.month_end', 'permission' => 'service.books.view'], // ⭐ ফাঁক ২১৫
        ['label' => 'service::menu.bookings', 'icon' => 'inbox', 'route' => 'service.booking.index', 'permission' => 'service.job.view'],
        ['label' => 'service::menu.pickups', 'icon' => 'calendar', 'route' => 'service.pickup.index', 'permission' => 'service.job.view'], // ⭐ ফাঁক ১৪৫
        // ⭐ ফাঁক ৮৬ — যন্ত্র ছাড়া দ্রুত এস্টিমেট
        ['label' => 'service::menu.estimates', 'icon' => 'receipt', 'route' => 'service.estimate.index', 'permission' => 'service.job.view'],
    ],
    'reports' => [
        // ⭐ S5 — রিপোর্ট (খোলা কাজ, TAT, টেকনিশিয়ান, আয়, দাবি, আবার ফেরত, মতামত)
        ['label' => 'service::menu.reports', 'icon' => 'reports', 'route' => 'service.report.index', 'permission' => 'service.report.view'],
        // ⭐ ফাঁক ৮৯ — কাউন্টারের দিনশেষ
        ['label' => 'service::menu.day_end', 'icon' => 'reports', 'route' => 'service.report.day', 'permission' => 'service.report.view'],
        ['label' => 'service::menu.insights', 'icon' => 'reports', 'route' => 'service.report.insights', 'permission' => 'service.report.view'], // ⭐ ফাঁক ১৭৩–১৮৫
        ['label' => 'service::menu.kpi', 'icon' => 'reports', 'route' => 'service.report.kpi', 'permission' => 'service.report.view'], // ⭐ ফাঁক ২১৬
        ['label' => 'service::menu.retention', 'icon' => 'reports', 'route' => 'service.report.retention', 'permission' => 'service.report.view'], // ⭐ ফাঁক ২২৯
        ['label' => 'service::menu.aging', 'icon' => 'reports', 'route' => 'service.report.aging', 'permission' => 'service.report.view'], // ⭐ ফাঁক ২৪৬
        ['label' => 'service::menu.parts_by_model', 'icon' => 'reports', 'route' => 'service.report.parts_by_model', 'permission' => 'service.report.view'], // ⭐ ফাঁক ২৪৮
        ['label' => 'service::menu.lost_visits', 'icon' => 'reports', 'route' => 'service.report.lost_visits', 'permission' => 'service.report.view'], // ⭐ ফাঁক ২৭৪
        ['label' => 'service::menu.overtime', 'icon' => 'reports', 'route' => 'service.report.overtime', 'permission' => 'service.report.view'], // ⭐ ফাঁক ২৮৩
        ['label' => 'service::menu.repeat_failures', 'icon' => 'reports', 'route' => 'service.report.repeat_failures', 'permission' => 'service.report.view'], // ⭐ ফাঁক ২৯২
        ['label' => 'service::menu.jobs_by_area', 'icon' => 'reports', 'route' => 'service.report.jobs_by_area', 'permission' => 'service.report.view'], // ⭐ ফাঁক ৩১৪
        ['label' => 'service::menu.hazards', 'icon' => 'reports', 'route' => 'service.report.hazards', 'permission' => 'service.report.view'], // ⭐ ফাঁক ৩৩২
        ['label' => 'service::menu.availability', 'icon' => 'calendar', 'route' => 'service.report.availability', 'permission' => 'service.report.view'], // ⭐ ফাঁক ৩৪৮
        ['label' => 'service::menu.recommendations', 'icon' => 'reports', 'route' => 'service.recommendation.index', 'permission' => 'service.report.view'], // ⭐ ফাঁক ৩৫৪
        ['label' => 'service::menu.utilisation', 'icon' => 'reports', 'route' => 'service.report.utilisation', 'permission' => 'service.report.view'], // ⭐ ফাঁক ২৩০
        ['label' => 'service::menu.tech_trend', 'icon' => 'reports', 'route' => 'service.report.tech_trend', 'permission' => 'service.report.view'], // ⭐ ফাঁক ১৬৬
        ['label' => 'service::menu.timesheet', 'icon' => 'reports', 'route' => 'service.report.timesheet', 'permission' => 'service.report.view'], // ⭐ ফাঁক ১০৬
        ['label' => 'service::menu.commission', 'icon' => 'reports', 'route' => 'service.report.commission', 'permission' => 'service.report.view'], // ⭐ ফাঁক ১৩৩
        ['label' => 'service::menu.flags', 'icon' => 'settings', 'route' => 'service.flags.index', 'permission' => 'service.settings.manage'], // ⭐ ফাঁক ১২৪
        ['label' => 'service::menu.blocked', 'icon' => 'settings', 'route' => 'service.blocked.index', 'permission' => 'service.settings.manage'], // ⭐ ফাঁক ১১২
        ['label' => 'service::menu.recalls', 'icon' => 'reports', 'route' => 'service.recall.index', 'permission' => 'service.recall.send'], // ⭐ ফাঁক ১০৮
        ['label' => 'service::menu.csat', 'icon' => 'reports', 'route' => 'service.report.csat', 'permission' => 'service.report.view'], // ⭐ ফাঁক ৯৯
    ],
    'settings' => [
        // ⭐ S5 — সার্ভিসের নিজের সেটিংস
        ['label' => 'service::menu.settings', 'icon' => 'settings', 'route' => 'service.settings', 'permission' => 'service.settings.manage'],
        ['label' => 'service::menu.sms_templates', 'icon' => 'chat', 'route' => 'service.sms.templates', 'permission' => 'service.settings.manage'],
        // ⭐ ফাঁক ৬৭ — যন্ত্রের ধরন ধরে জমার ফর্মের নিজস্ব ঘর
        ['label' => 'service::menu.job_fields', 'icon' => 'settings', 'route' => 'service.fields', 'permission' => 'service.settings.manage'],
    ],
];

return [
    'code' => 'service',

    'name' => [
        'en' => 'Service Management',
        'bn' => 'সার্ভিস ম্যানেজমেন্ট',
    ],

    // ⓘ ABOS/আদি আর Managio — নাম আর মেনু একই; ভিন্নতা এলে কেবল এখানেই বদলাবে
    'editions' => [
        'abos' => ['name' => ['en' => 'Service Management', 'bn' => 'সার্ভিস ম্যানেজমেন্ট'], 'menu' => $menu],
        'managio' => ['name' => ['en' => 'Service Management', 'bn' => 'সার্ভিস ম্যানেজমেন্ট'], 'menu' => $menu],
    ],

    'version' => '0.1.0',

    'depends_on' => ['master_data', 'accounts', 'inventory', 'sales', 'customer', 'supplier', 'purchase'], // ⓘ সরবরাহকারীর দর (ফাঁক) আর ক্রয়-ফেরত/পুনঃঅর্ডার — যন্ত্রাংশ কেনা আর ফেরত ক্রয়ের পথেই

    // ⓘ ব্যবসার ভাগে, রেস্টুরেন্টের পরে
    'nav' => ['section' => 'business', 'order' => 72],

    'dashboard' => ServiceDashboard::class,

    // ⓘ চাবি আসে পর্দার সাথে — বাকি পর্দার চাবি তাদের ধাপে (S3–S5)
    'permissions' => [
        'service.view',
        'service.job.view',
        'service.job.create',
        'service.job.update',
        // ⛔ গ্রাহকের পাসকোড দেখা — আলাদা চাবি; প্রতিবার দেখা অডিটে লেখা হয়
        'service.job.passcode',
        // ⭐ S3 — টেকনিশিয়ান দেওয়া, রোগনির্ণয়/প্রস্তাব, গ্রাহকের সম্মতি লেখা, টেকনিশিয়ানের তালিকা
        'service.job.assign',
        'service.job.diagnose',
        'service.job.consent',
        'service.technician.manage',
        // ⭐ S4 — ব্র্যান্ডে পাঠানো, ফেরত, দাবি
        'service.job.rma',
        // ⭐ S4 — কাউন্টারের বিল বানানো আর যন্ত্র হাতে দেওয়া
        'service.job.bill',
        // ⭐ S5 — দামের তালিকা বদলানো, রিপোর্ট দেখা
        'service.price.manage',
        'service.report.view',
        'service.settings.manage',
        // ⭐ S6 — লোনার আর আনা-নেওয়া; সেবা চুক্তি; মাঠের সেবা
        'service.logistics.manage',
        'service.contract.manage',
        'service.field.manage',
        // ⭐ ফাঁক ৬৯ — পরিত্যক্ত যন্ত্র পুরনো মাল হিসেবে মজুদে তোলা
        'service.abandoned.stock',
        // ⭐ ফাঁক ৭১ — নষ্ট/DOA যন্ত্রাংশ সরবরাহকারীর কাছে ফেরতের খসড়া (পাঠানো ক্রয়ের চাবিতে)
        'service.part_return',
        // ⭐ ফাঁক ২০৫, ২০৬, ২১৫ — সার্ভিসের দায় খাতের সাথে মেলানো আর মাস শেষের তালিকা (খাতের বাকি দেখায়)
        'service.books.view',
        // ⭐ ফাঁক ১০৮ — মডেল/সিরিয়াল ধরে গ্রাহকদের রিকল/প্রচারের SMS
        'service.recall.send',
        // ⭐ ফাঁক ১০৯ — প্যাকেজ বানানো/দাম; গ্রাহকের কাছে বিক্রি (ছাড় থাকলে সইয়ে)
        'service.package.manage',
        'service.package.sell',
        // ⭐ ফাঁক ১৩৩ — টেকনিশিয়ানের কমিশন "দেওয়া হয়েছে" চিহ্ন
        'service.commission.pay',
    ],

    /* ⭐ ফাঁক ১০৯ — ছাড়সহ প্যাকেজ বিক্রি সইয়ে ([[PackageDesk::sell()]]) */
    'approvals' => [
        'package_discount' => 'service::field.package_approval_action',
        'goodwill' => 'service::field.goodwill_approval_action', // ⭐ ফাঁক ১৪৩
    ],

    'listeners' => [
        \App\Modules\Service\Events\JobStageMoved::class => [\App\Modules\Service\Listeners\TellTheJobWatchers::class], // ⭐ ফাঁক ১৮৯ (DomainEvent — sv26b)
        \App\Core\Events\ApprovalDecided::class => [\App\Modules\Service\Listeners\ActivateTheSignedPackage::class, \App\Modules\Service\Listeners\GrantTheSignedGoodwill::class],
    ],

    /* ⭐ গ্রাহকের পাতায় চালু প্যাকেজ আর কয়বার বাকি ([[ServiceFacts]]) */
    'facts' => [
        \App\Modules\Service\Panels\ServiceFacts::class,
    ],

    /*
     * ⓘ কাউন্টারের কর্মী (Service Desk) জমা নেন, পাসকোড দেখেন না; টেকনিশিয়ান কাজ করেন আর পাসকোড দেখতে পারেন
     *   (যন্ত্র খুলতে লাগে) — RepairDesk/RepairShopr-এর একই ভাগ।
     */
    'role_templates' => [
        'Manager' => ['service.view', 'service.job.view', 'service.job.create', 'service.job.update', 'service.job.passcode',
            'service.job.assign', 'service.job.diagnose', 'service.job.consent', 'service.technician.manage', 'service.job.rma', 'service.job.bill',
            'service.price.manage', 'service.report.view', 'service.settings.manage', 'service.logistics.manage', 'service.recall.send',
            'service.contract.manage', 'service.field.manage', 'service.abandoned.stock', 'service.part_return', 'service.package.manage', 'service.package.sell', 'service.commission.pay', 'service.books.view'],
        // ⓘ ডেস্ক কাজ ভাগ করে আর গ্রাহকের সম্মতি নেয়; প্রস্তাব লেখে টেকনিশিয়ান
        'Service Desk' => ['service.view', 'service.job.view', 'service.job.create', 'service.job.assign', 'service.job.consent', 'service.job.rma', 'service.job.bill',
            'service.logistics.manage', 'service.field.manage', 'service.package.sell'],
        'Technician' => ['service.view', 'service.job.view', 'service.job.update', 'service.job.passcode', 'service.job.diagnose'],
    ],

    'menu' => $menu,

    /*
     * ⛔ ডিফল্টে বন্ধ — CO-র নির্দেশ, ১৬ ডিসেম্বর ২০২৬ (Restaurant আর Commerce-এর ছাঁচ): নতুন মডিউল Adi, Managio আর MRG-এ
     *    নিজে থেকে আসে না; কন্ট্রোল প্যানেল বা Platform Admin থেকে চালু করলে দেখা দেয়। ⓘ নতুন "সার্ভিস সেন্টার" ধরনের
     *    কোম্পানি খুললে চালু হয়েই আসে ([[PlatformModules::PRESETS]])।
     */
    'settings' => [
        [
            'key' => 'service.enabled',
            'label' => 'service::settings.enabled',
            'type' => 'boolean',
            'default' => false,
            'group' => 'screens',
        ],
        ['key' => 'service.terms', 'label' => 'service::settings.terms', 'type' => 'string', 'default' => '', 'group' => 'service'],
        ['key' => 'service.sms.on_intake', 'label' => 'service::settings.sms_on_intake', 'type' => 'boolean', 'default' => true, 'group' => 'service'],
        ['key' => 'service.slip.paper', 'label' => 'service::settings.slip_paper', 'type' => 'choice',
            'options' => [...PaperSize::receiptRolls(), PaperSize::A5, PaperSize::A4], 'default' => PaperSize::THERMAL_80, 'group' => 'service'],
        ['key' => 'service.tag.paper', 'label' => 'service::settings.tag_paper', 'type' => 'choice',
            'options' => PaperSize::labelSizes(), 'default' => 'label-50x30', 'group' => 'service'],
        ['key' => 'service.sms.on_progress', 'label' => 'service::settings.sms_on_progress', 'type' => 'boolean', 'default' => true, 'group' => 'service'],
        // ⭐ ১৮ ডিসেম্বর — কোন কোন ধাপে ঢুকলে গ্রাহককে SMS (কমা দিয়ে; খালি = কোনোটায় নয়); কোটেশনে "হ্যাঁ"-র সঙ্গে সই
        ['key' => 'service.sms.stages', 'label' => 'service::settings.sms_stages', 'type' => 'string', 'default' => 'diagnosing,awaiting_parts,in_repair,qc,sent_to_brand,unrepairable', 'group' => 'service'],
        ['key' => 'service.tax_code', 'label' => 'service::settings.tax_code', 'type' => 'string', 'default' => '', 'group' => 'service'],
        ['key' => 'service.intake_signature', 'label' => 'service::settings.intake_signature', 'type' => 'boolean', 'default' => false, 'group' => 'service'],
        // ⭐ ফাঁক ১০১ — হাতে দেওয়ার সময় সই বাধ্যতামূলক (দোকানে; বাসার ভিজিটে ভিজিটের সই-ই প্রমাণ)
        ['key' => 'service.handover_signature', 'label' => 'service::settings.handover_signature', 'type' => 'boolean', 'default' => false, 'group' => 'service'],
        // ⭐ ফাঁক ১৭০ — হাতে দেওয়ার আগে বাধ্যতামূলক যাচাই
        ['key' => 'service.handover.checks', 'label' => 'service::settings.handover_checks', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true],
        ['key' => 'service.pickup_code', 'label' => 'service::settings.pickup_code', 'type' => 'boolean', 'default' => false, 'group' => 'service'],
        ['key' => 'service.quote_remind_hours', 'label' => 'service::settings.quote_remind_hours', 'type' => 'integer', 'default' => 24, 'group' => 'service'],
        // ⭐ ফাঁক ৭০ — মেরামতের কত দিন পরে "দেখিয়ে নিন" SMS (০ = বন্ধ), কোন যন্ত্রে (কমায়; খালি = সব)
        ['key' => 'service.followup_days', 'label' => 'service::settings.followup_days', 'type' => 'integer', 'default' => 0, 'group' => 'service'],
        ['key' => 'service.followup_types', 'label' => 'service::settings.followup_types', 'type' => 'string', 'default' => '', 'group' => 'service'],
        ['key' => 'service.warranty_remind_days', 'label' => 'service::settings.warranty_remind_days', 'type' => 'integer', 'default' => 0, 'group' => 'service'],
        // ⭐ ফাঁক ১০৩ — চুক্তি শেষের কত দিন আগে SMS (০ = বন্ধ); "শিগগির শেষ" তালিকাও এই দিন ধরে (০ হলে ৩০)
        ['key' => 'service.contract_remind_days', 'label' => 'service::settings.contract_remind_days', 'type' => 'integer', 'default' => 0, 'group' => 'service'],
        ['key' => 'service.csat.alert_below', 'label' => 'service::settings.csat_alert_below', 'type' => 'integer', 'default' => 2, 'group' => 'service'],
        ['key' => 'service.booking.per_slot', 'label' => 'service::settings.booking_per_slot', 'type' => 'integer', 'default' => 0, 'group' => 'service'],
        // ⭐ ফাঁক ৫৭ — দোকানের QR থেকে গ্রাহকের নিজে ভরা জমার খসড়া (অনলাইন অনুরোধ চালু থাকতে হবে)
        ['key' => 'service.self_intake', 'label' => 'service::settings.self_intake', 'type' => 'boolean', 'default' => false, 'group' => 'service'],
        ['key' => 'service.booking.enabled', 'label' => 'service::settings.booking_enabled', 'type' => 'boolean', 'default' => false, 'group' => 'service'],
        // ⭐ ফাঁক ২৯ — কোটেশনের মেয়াদ (দিন); পেরোলে "হ্যাঁ" নয়, নতুন কোটেশন। ০ = মেয়াদ নেই
        // ⭐ ফাঁক ৩৩ — টেকনিশিয়ানের প্রণোদনা: হাতে দেওয়া, বিল হওয়া কাজের মজুরির কত % (০ = দেখানো হয় শুধু মজুরি)
        // ⭐ ফাঁক ৪১ — অনলাইন অনুরোধের আগের দিন গ্রাহককে SMS
        // ⭐ ফাঁক ৪৩ — জমার সময় ডেটার কথা জিজ্ঞেস করা বাধ্যতামূলক
        // ⭐ ফাঁক ৪৭ — মতামতের পরে অনলাইন রিভিউর লিংক (খালি = বন্ধ); কত তারা থেকে (Google-এর নিয়মে ডিফল্ট ১ = সবাই)
        // ⭐ ফাঁক ৩৭ — মেরামতের দামের তালিকা লগইন ছাড়া খোলা
        ['key' => 'service.price_list_public', 'label' => 'service::settings.price_list_public', 'type' => 'boolean', 'default' => false, 'group' => 'service'],
        ['key' => 'service.review_url', 'label' => 'service::settings.review_url', 'type' => 'string', 'default' => '', 'group' => 'service'],
        ['key' => 'service.review_min_score', 'label' => 'service::settings.review_min_score', 'type' => 'integer', 'default' => 1, 'group' => 'service'],
        ['key' => 'service.data_consent', 'label' => 'service::settings.data_consent', 'type' => 'boolean', 'default' => true, 'group' => 'service'],
        ['key' => 'service.sms.booking_reminder', 'label' => 'service::settings.sms_booking_reminder', 'type' => 'boolean', 'default' => true, 'group' => 'service'],
        ['key' => 'service.incentive_percent', 'label' => 'service::settings.incentive_percent', 'type' => 'integer', 'default' => 0, 'group' => 'service'],
        ['key' => 'service.quote_valid_days', 'label' => 'service::settings.quote_valid_days', 'type' => 'integer', 'default' => 7, 'group' => 'service'],
        ['key' => 'service.quote_signature', 'label' => 'service::settings.quote_signature', 'type' => 'boolean', 'default' => true, 'group' => 'service'],
        // ⭐ ফাঁক ১২৮ — আটকে থাকা / যন্ত্রাংশের অপেক্ষার কাজের ধরা মাল কত দিন পর তাকে ফেরে (০ = কখনো নয়)
        // ⭐ ফাঁক ১৩০ — দৈনিক সারাংশ কোন নম্বরে (কমা দিয়ে; খালি = বন্ধ), রাত ৯:৩০-এ
        // ⭐ ফাঁক ১৪৪ — তৈরি লেখা (প্রতি লাইনে একটা)
        // ⭐ ফাঁক ১৪৬ — চার-চোখের QC: মেরামতকারী নিজে পাস দেন না
        ['key' => 'service.qc.second_person', 'label' => 'service::settings.qc_second_person', 'type' => 'boolean', 'default' => false, 'group' => 'service'],
        ['key' => 'service.canned.diagnosis', 'label' => 'service::settings.canned_diagnosis', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true],
        ['key' => 'service.canned.note', 'label' => 'service::settings.canned_note', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true],
        ['key' => 'service.digest.phones', 'label' => 'service::settings.digest_phones', 'type' => 'string', 'default' => '', 'group' => 'service'],
        ['key' => 'service.parts.reserve_days', 'label' => 'service::settings.parts_reserve_days', 'type' => 'integer', 'default' => 0, 'group' => 'service'],
        ['key' => 'service.parts.reserve', 'label' => 'service::settings.parts_reserve', 'type' => 'boolean', 'default' => true, 'group' => 'service'],
        // ⭐ ফাঁক ৫৯ — গ্রাহক-SMS-এর কোম্পানির নিজের লেখা (আলাদা পাতায়, [[SmsTemplates]])
        ['key' => 'service.sms.templates', 'label' => 'service::field.sms_templates', 'type' => 'json', 'default' => null, 'group' => 'service'],
        ['key' => 'service.qc.checklist', 'label' => 'service::settings.qc_checklist', 'type' => 'boolean', 'default' => true, 'group' => 'service'],
        // ⭐ ফাঁক ৪৪ — যন্ত্রের ধরন ধরে পরীক্ষার ঘর (কমা দিয়ে; খালি = নিজস্ব তালিকা, [[JobCard::checksFor()]])
        ['key' => 'service.qc.checks.phone', 'label' => 'service::settings.qc_checks_phone', 'type' => 'string', 'default' => '', 'group' => 'service'],
        ['key' => 'service.qc.checks.tablet', 'label' => 'service::settings.qc_checks_tablet', 'type' => 'string', 'default' => '', 'group' => 'service'],
        ['key' => 'service.qc.checks.laptop', 'label' => 'service::settings.qc_checks_laptop', 'type' => 'string', 'default' => '', 'group' => 'service'],
        ['key' => 'service.qc.checks.watch', 'label' => 'service::settings.qc_checks_watch', 'type' => 'string', 'default' => '', 'group' => 'service'],
        // ⭐ ফাঁক ৬৮ — বাড়ির ভিজিটের চেকলিস্ট (কমা/নতুন লাইনে) আর শেষের আগে "পরের" ছবি বাধ্যতামূলক কি না
        // ⭐ ফাঁক ৮০ — ত্রুটির কোডের তালিকা (প্রতি লাইনে "কোড নাম"); খালি = কোড ছাড়া
        // ⭐ ফাঁক ১০০ — জমায় যন্ত্রের ছবি বাধ্যতামূলক কি না
        // ⭐ ফাঁক ১০৪ — কাজের লাভে মজুরির খরচ: ঘড়ির প্রতি ঘণ্টায় কত টাকা (০ = মজুরি ধরা হয় না)
        // ⭐ ফাঁক ১২৭ — যন্ত্রাংশের চাহিদা থেকে আনার প্রস্তাব: কত সপ্তাহের মাল হাতে
        ['key' => 'service.reorder_cover_weeks', 'label' => 'service::settings.reorder_cover_weeks', 'type' => 'integer', 'default' => 4, 'group' => 'service'],
        // ⭐ ফাঁক ১২৫ — গ্রাহকের কারণে ব্যর্থ/দেরিতে বাতিল ভিজিটের ফি (০ = নেই)
        ['key' => 'service.no_show_fee', 'label' => 'service::settings.no_show_fee', 'type' => 'number', 'default' => 0, 'group' => 'service'],
        ['key' => 'service.late_cancel_fee', 'label' => 'service::settings.late_cancel_fee', 'type' => 'number', 'default' => 0, 'group' => 'service'],
        ['key' => 'service.late_cancel_hours', 'label' => 'service::settings.late_cancel_hours', 'type' => 'integer', 'default' => 0, 'group' => 'service'],
        // ⭐ ফাঁক ১২৩ — অফিস-সময়ের বাইরে / জরুরি মাঠ-ভিজিটের বাড়তি চার্জ (০ = নেই)
        ['key' => 'service.after_hours_fee', 'label' => 'service::settings.after_hours_fee', 'type' => 'number', 'default' => 0, 'group' => 'service'],
        ['key' => 'service.emergency_fee', 'label' => 'service::settings.emergency_fee', 'type' => 'number', 'default' => 0, 'group' => 'service'],
        // ⭐ ফাঁক ১২১ — "না" বলা কাজের কথা কত দিন পরে একবার SMS (০ = বন্ধ)
        ['key' => 'service.declined_remind_days', 'label' => 'service::settings.declined_remind_days', 'type' => 'integer', 'default' => 0, 'group' => 'service'],
        // ⭐ ফাঁক ১১৯ — হাতে দেওয়ার কত মাস পরে রক্ষণাবেক্ষণের SMS, যন্ত্রের ধরন ধরে (০ = বন্ধ)
        // ⭐ ফাঁক ১৪০ — ঠিক-করা দেওয়ার দিন, যন্ত্রের ধরন ধরে (০ = দেওয়া হয় না)
        ...array_map(fn (string $t): array => ['key' => 'service.promise_days.'.$t, 'label' => 'service::settings.promise_days_'.$t, 'type' => 'integer', 'default' => 0, 'group' => 'service'],
            \App\Modules\Service\Models\JobCard::DEVICE_TYPES),
        ['key' => 'service.maintenance_months.phone', 'label' => 'service::settings.maintenance_months_phone', 'type' => 'integer', 'default' => 0, 'group' => 'service'],
        ['key' => 'service.maintenance_months.tablet', 'label' => 'service::settings.maintenance_months_tablet', 'type' => 'integer', 'default' => 0, 'group' => 'service'],
        ['key' => 'service.maintenance_months.laptop', 'label' => 'service::settings.maintenance_months_laptop', 'type' => 'integer', 'default' => 0, 'group' => 'service'],
        ['key' => 'service.maintenance_months.watch', 'label' => 'service::settings.maintenance_months_watch', 'type' => 'integer', 'default' => 0, 'group' => 'service'],
        ['key' => 'service.maintenance_months.other', 'label' => 'service::settings.maintenance_months_other', 'type' => 'integer', 'default' => 0, 'group' => 'service'],
        // ⭐ ফাঁক ১১৫ — যন্ত্রাংশের দামের ধাপ (কেনা দাম ধরে হার; প্রতি লাইনে "সীমা:হার", শেষে "*:হার"; খালি = বিক্রয়মূল্য)
        ['key' => 'service.parts_markup', 'label' => 'service::settings.parts_markup', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true],
        ['key' => 'service.parts_markup_round', 'label' => 'service::settings.parts_markup_round', 'type' => 'integer', 'default' => 0, 'group' => 'service'],
        // ⭐ ফাঁক ১২২ — গ্রেডের মজুরির হার, শতাংশে (১০০ = তালিকার দাম; নিচে দিলেও ১০০ ধরা হয়)
        ['key' => 'service.labour.rate.senior', 'label' => 'service::settings.labour_rate_senior', 'type' => 'number', 'default' => 100, 'group' => 'service'],
        ['key' => 'service.labour.rate.expert', 'label' => 'service::settings.labour_rate_expert', 'type' => 'number', 'default' => 100, 'group' => 'service'],
        ['key' => 'service.labour_cost_per_hour', 'label' => 'service::settings.labour_cost_per_hour', 'type' => 'number', 'default' => 0, 'group' => 'service'],
        // ⭐ ফাঁক ১১০ — রোগনির্ণয়ের চেকলিস্ট, যন্ত্রের ধরন ধরে (প্রতি লাইনে একটা; খালি = ঠিক-করা তালিকা)
        ['key' => 'service.diag.required', 'label' => 'service::settings.diag_required', 'type' => 'boolean', 'default' => false, 'group' => 'service'],
        ['key' => 'service.diag.checks.phone', 'label' => 'service::settings.diag_checks_phone', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true],
        ['key' => 'service.diag.checks.tablet', 'label' => 'service::settings.diag_checks_tablet', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true],
        ['key' => 'service.diag.checks.laptop', 'label' => 'service::settings.diag_checks_laptop', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true],
        ['key' => 'service.diag.checks.watch', 'label' => 'service::settings.diag_checks_watch', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true],
        ['key' => 'service.sms.on_late', 'label' => 'service::settings.sms_on_late', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ১৯৩
        ['key' => 'service.handover_photo_required', 'label' => 'service::settings.handover_photo_required', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ১৯৯
        ['key' => 'service.clock.auto_stop_at', 'label' => 'service::settings.clock_auto_stop_at', 'type' => 'string', 'default' => '', 'group' => 'service'], // ⭐ ফাঁক ২০০
        ['key' => 'service.handoff_note_required', 'label' => 'service::settings.handoff_note_required', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ১৮৭
        ['key' => 'service.board.wip_limits', 'label' => 'service::settings.wip_limits', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true], // ⭐ ফাঁক ১৮৪
        // ⭐ ফাঁক ১৭২ — কাজের ধাপের ছাঁচ, যন্ত্রের ধরন ধরে
        ['key' => 'service.steps.phone', 'label' => 'service::settings.steps_phone', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true],
        ['key' => 'service.steps.tablet', 'label' => 'service::settings.steps_tablet', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true],
        ['key' => 'service.steps.laptop', 'label' => 'service::settings.steps_laptop', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true],
        ['key' => 'service.steps.watch', 'label' => 'service::settings.steps_watch', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true],
        ['key' => 'service.steps.other', 'label' => 'service::settings.steps_other', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true],
        ['key' => 'service.diag.checks.other', 'label' => 'service::settings.diag_checks_other', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true],
        // ⭐ ফাঁক ১১২ — জমায় অ্যাক্টিভেশন-লকের অবস্থা বাধ্যতামূলক কি না (ফোন, ট্যাবলেট, ঘড়ি)
        // ⭐ ফাঁক ১১৬ — পরিত্যক্ত যন্ত্র মজুদে তোলার আগে ডেটা মোছা বাধ্যতামূলক কি না
        ['key' => 'service.wipe_before_stock', 'label' => 'service::settings.wipe_before_stock', 'type' => 'boolean', 'default' => false, 'group' => 'service'],
        ['key' => 'service.activation_lock_required', 'label' => 'service::settings.activation_lock_required', 'type' => 'boolean', 'default' => false, 'group' => 'service'],
        ['key' => 'service.refurb_markup', 'label' => 'service::settings.refurb_markup', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true], // ⭐ ফাঁক ১৪৭
        ['key' => 'service.pickup_slots', 'label' => 'service::settings.pickup_slots', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ১৪৫
        ['key' => 'service.pickup_slot_minutes', 'label' => 'service::settings.pickup_slot_minutes', 'type' => 'integer', 'default' => 30, 'group' => 'service'],
        ['key' => 'service.pickup_slot_capacity', 'label' => 'service::settings.pickup_slot_capacity', 'type' => 'integer', 'default' => 3, 'group' => 'service'],
        ['key' => 'service.heard_from_required', 'label' => 'service::settings.heard_from_required', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ১৩৭
        ['key' => 'service.job_labels', 'label' => 'service::settings.job_labels', 'type' => 'string', 'default' => "VIP\nCorporate\nDealer", 'group' => 'service', 'multiline' => true], // ⭐ ফাঁক ১৫৩
        ['key' => 'service.intake_photo_required', 'label' => 'service::settings.intake_photo_required', 'type' => 'boolean', 'default' => false, 'group' => 'service'],
        ['key' => 'service.fault_codes', 'label' => 'service::settings.fault_codes', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true],
        ['key' => 'service.fault_sop', 'label' => 'service::settings.fault_sop', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true], // ⭐ ফাঁক ১৬৫
        ['key' => 'service.field.holidays', 'label' => 'service::settings.field_holidays', 'type' => 'string', 'default' => '', 'group' => 'service'], // ⭐ ফাঁক ৩৩৮
        ['key' => 'service.field.safety_checks', 'label' => 'service::settings.field_safety_checks', 'type' => 'string', 'default' => '', 'group' => 'service'], // ⭐ ফাঁক ৩২৮
        ['key' => 'service.field.checklist', 'label' => 'service::settings.field_checklist', 'type' => 'string', 'default' => '', 'group' => 'service'],
        ['key' => 'service.field.after_photo', 'label' => 'service::settings.field_after_photo', 'type' => 'boolean', 'default' => false, 'group' => 'service'],
        ['key' => 'service.kpi.target.tat_avg', 'label' => 'service::settings.kpi_target_tat_avg', 'type' => 'number', 'default' => 0, 'group' => 'service'], // ⭐ ফাঁক ২২৫
        ['key' => 'service.kpi.target.promise_kept', 'label' => 'service::settings.kpi_target_promise_kept', 'type' => 'number', 'default' => 0, 'group' => 'service'], // ⭐ ফাঁক ২২৫
        ['key' => 'service.kpi.target.first_time_fix', 'label' => 'service::settings.kpi_target_first_time_fix', 'type' => 'number', 'default' => 0, 'group' => 'service'], // ⭐ ফাঁক ২২৫
        ['key' => 'service.kpi.target.comeback_rate', 'label' => 'service::settings.kpi_target_comeback_rate', 'type' => 'number', 'default' => 0, 'group' => 'service'], // ⭐ ফাঁক ২২৫
        ['key' => 'service.kpi.target.avg_ticket', 'label' => 'service::settings.kpi_target_avg_ticket', 'type' => 'number', 'default' => 0, 'group' => 'service'], // ⭐ ফাঁক ২২৫
        ['key' => 'service.kpi.target.csat', 'label' => 'service::settings.kpi_target_csat', 'type' => 'number', 'default' => 0, 'group' => 'service'], // ⭐ ফাঁক ২২৫
        ['key' => 'service.kpi.weekly_notice', 'label' => 'service::settings.kpi_weekly_notice', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ২২৮
        ['key' => 'service.tech.hours_per_week', 'label' => 'service::settings.tech_hours_per_week', 'type' => 'integer', 'default' => 48, 'group' => 'service'], // ⭐ ফাঁক ২৩০
        ['key' => 'service.field.arrive_grace_minutes', 'label' => 'service::settings.field_arrive_grace', 'type' => 'integer', 'default' => 15, 'group' => 'service'], // ⭐ ফাঁক ২২৪
        ['key' => 'service.kpi.first_response_hours', 'label' => 'service::settings.kpi_first_response_hours', 'type' => 'integer', 'default' => 4, 'group' => 'service'], // ⭐ ফাঁক ২৩৫
        ['key' => 'service.equipment.due_days', 'label' => 'service::settings.equipment_due_days', 'type' => 'integer', 'default' => 14, 'group' => 'service'], // ⭐ ফাঁক ২৩৬
        ['key' => 'service.equipment.due_notice', 'label' => 'service::settings.equipment_due_notice', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ২৩৭
        ['key' => 'service.ready.bulk_remind_days', 'label' => 'service::settings.ready_bulk_remind_days', 'type' => 'integer', 'default' => 3, 'group' => 'service'], // ⭐ ফাঁক ২৩৮
        ['key' => 'service.intake.warranty_proof', 'label' => 'service::settings.intake_warranty_proof', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ২৪৪
        ['key' => 'service.field.km_rate', 'label' => 'service::settings.field_km_rate', 'type' => 'number', 'default' => 0, 'group' => 'service'], // ⭐ ফাঁক ২৪৫
        ['key' => 'service.skills.expiry_notice', 'label' => 'service::settings.skills_expiry_notice', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ২৬৮
        ['key' => 'service.equipment.repeat_jobs', 'label' => 'service::settings.equipment_repeat_jobs', 'type' => 'integer', 'default' => 3, 'group' => 'service'], // ⭐ ফাঁক ২৯২
        ['key' => 'service.equipment.default_interval_months', 'label' => 'service::settings.equipment_default_interval', 'type' => 'integer', 'default' => 0, 'group' => 'service'], // ⭐ ফাঁক ৩১৫
        ['key' => 'service.field.visit_reminder_sms', 'label' => 'service::settings.field_visit_reminder_sms', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ৩১৭
        ['key' => 'service.equipment.warranty_sms', 'label' => 'service::settings.equipment_warranty_sms', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ২৯৮
        ['key' => 'service.field.day_plan_notice', 'label' => 'service::settings.field_day_plan_notice', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ২৮২
        ['key' => 'service.field.arrival_window_minutes', 'label' => 'service::settings.field_arrival_window', 'type' => 'integer', 'default' => 0, 'group' => 'service'], // ⭐ ফাঁক ২৬৯
        ['key' => 'service.equipment.customer_sms', 'label' => 'service::settings.equipment_customer_sms', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ২৭৩
        ['key' => 'service.equipment.customer_remind_days', 'label' => 'service::settings.equipment_customer_remind_days', 'type' => 'integer', 'default' => 7, 'group' => 'service'],
        ['key' => 'service.field.no_access_photo', 'label' => 'service::settings.field_no_access_photo', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ৩৫০
        ['key' => 'service.field.low_rating_notice', 'label' => 'service::settings.field_low_rating_notice', 'type' => 'integer', 'default' => 0, 'group' => 'service'], // ⭐ ফাঁক ৩৪৭
        ['key' => 'service.equipment.down_notice', 'label' => 'service::settings.equipment_down_notice', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ৩৪২
        ['key' => 'service.field.recommendation_notice', 'label' => 'service::settings.field_recommendation_notice', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ৩৬১
        ['key' => 'service.tool.calibration_notice', 'label' => 'service::settings.tool_calibration_notice', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ৩২২
        ['key' => 'service.tool.loan_days', 'label' => 'service::settings.tool_loan_days', 'type' => 'integer', 'default' => 7, 'group' => 'service'], // ⭐ ফাঁক ২৬৭
        ['key' => 'service.field.on_way_sms', 'label' => 'service::settings.field_on_way_sms', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ২৫৮
        ['key' => 'service.aging.notice', 'label' => 'service::settings.aging_notice', 'type' => 'boolean', 'default' => false, 'group' => 'service'], // ⭐ ফাঁক ২৫৭
        ['key' => 'service.aging.notice_days', 'label' => 'service::settings.aging_notice_days', 'type' => 'integer', 'default' => 14, 'group' => 'service'],
        ['key' => 'service.qc.checks.other', 'label' => 'service::settings.qc_checks_other', 'type' => 'string', 'default' => '', 'group' => 'service'],
        // ⭐ S4 — বিলের সেবা পণ্য (মজুদ নেই, `is_service`) কোড দিয়ে; ডায়াগনসিস ফি মেরামত হলে মাফ (দোকানের সাধারণ নিয়ম)
        ['key' => 'service.labour_code', 'label' => 'service::settings.labour_code', 'type' => 'string', 'default' => '', 'group' => 'service'],
        ['key' => 'service.diagnosis_code', 'label' => 'service::settings.diagnosis_code', 'type' => 'string', 'default' => '', 'group' => 'service'],
        // ⭐ S5 — কাজ শেষে মতামতের SMS; নিতে না এলে কবে কবে মনে করানো; কত দিনে "পড়ে থাকা"
        ['key' => 'service.sms.feedback', 'label' => 'service::settings.sms_feedback', 'type' => 'boolean', 'default' => true, 'group' => 'service'],
        ['key' => 'service.remind_days', 'label' => 'service::settings.remind_days', 'type' => 'string', 'default' => '30,60,90', 'group' => 'service'],
        ['key' => 'service.abandon_days', 'label' => 'service::settings.abandon_days', 'type' => 'integer', 'default' => 90, 'group' => 'service'],
        // ⭐ S5 — মেরামতের ওয়ারেন্টি, দিনে (দামের তালিকার কাজে নিজের দিন থাকলে সেটাই)
        // ⭐ ফাঁক ১২৬ — ওয়ারেন্টি কার্ডের শর্ত (প্রতি লাইনে একটা; খালি = ঠিক-করা শর্ত)
        ['key' => 'service.warranty_terms', 'label' => 'service::settings.warranty_terms', 'type' => 'string', 'default' => '', 'group' => 'service', 'multiline' => true],
        ['key' => 'service.repair_warranty_days', 'label' => 'service::settings.repair_warranty_days', 'type' => 'integer', 'default' => 30, 'group' => 'service'],
        // ⭐ S5 — ওয়ারেন্টির কাজের যন্ত্রাংশ কোন কারণ-কোডে বেরোবে (মজুদ বের করার কারণ, যার হিসাব = ওয়ারেন্টি খরচ)
        ['key' => 'service.warranty_reason', 'label' => 'service::settings.warranty_reason', 'type' => 'string', 'default' => '', 'group' => 'service'],
        // ⭐ S6 — আনা-নেওয়ার খরচের সেবা পণ্য
        ['key' => 'service.sms.visit_reminder', 'label' => 'service::settings.sms_visit_reminder', 'type' => 'boolean', 'default' => true, 'group' => 'service'],
        ['key' => 'service.contract_code', 'label' => 'service::settings.contract_code', 'type' => 'string', 'default' => '', 'group' => 'service'],
        // ⭐ ফাঁক ৮৫ — চুক্তির নিয়মিত রক্ষণাবেক্ষণের কাজ নিজে খোলা, ভিজিটের এত দিন আগে ([[ContractVisits]])
        ['key' => 'service.pm.auto_job', 'label' => 'service::settings.pm_auto_job', 'type' => 'boolean', 'default' => true, 'group' => 'service'],
        ['key' => 'service.pm.lead_days', 'label' => 'service::settings.pm_lead_days', 'type' => 'integer', 'default' => 3, 'group' => 'service'],
        ['key' => 'service.trip_code', 'label' => 'service::settings.trip_code', 'type' => 'string', 'default' => '', 'group' => 'service'],
        // ⭐ ফাঁক ৫৫ — নিতে না আসা যন্ত্র রাখার খরচ (দিনের দাম ০ = বন্ধ); [[StorageFee]]
        // ⭐ ফাঁক ৮১ — "হ্যাঁ"-র সময় কোটেশনের কত % অগ্রিম (০ = চাওয়া হয় না); কম থাকলে কাজ আটকে থাকে, ঘড়ি থামে
        ['key' => 'service.deposit_percent', 'label' => 'service::settings.deposit_percent', 'type' => 'integer', 'default' => 0, 'group' => 'service'],
        // ⭐ ফাঁক ৯৩ — গ্রাহকের নিজের পাতা (/repair/my/{কোম্পানি}), ফোনে এককালীন কোড
        // ⭐ ফাঁক ১০৫ — অপেক্ষার ঘরের পর্দার কিয়স্ক-চাবি (খালি = বন্ধ; বদলালে পুরোনো টিভির ঠিকানা বন্ধ)
        ['key' => 'service.queue_token', 'label' => 'service::settings.queue_token', 'type' => 'string', 'default' => '', 'group' => 'service'],
        ['key' => 'service.portal.enabled', 'label' => 'service::settings.portal_enabled', 'type' => 'boolean', 'default' => false, 'group' => 'service'],
        ['key' => 'service.storage_fee_per_day', 'label' => 'service::settings.storage_fee_per_day', 'type' => 'number', 'default' => 0, 'group' => 'service'],
        ['key' => 'service.storage_free_days', 'label' => 'service::settings.storage_free_days', 'type' => 'integer', 'default' => 30, 'group' => 'service'],
        ['key' => 'service.storage_fee_cap', 'label' => 'service::settings.storage_fee_cap', 'type' => 'number', 'default' => 0, 'group' => 'service'],
        ['key' => 'service.storage_code', 'label' => 'service::settings.storage_code', 'type' => 'string', 'default' => '', 'group' => 'service'],
        // ⭐ ফাঁক ৬৪ — জমার সাথে সাথে দক্ষতা আর হাতের কাজ দেখে টেকনিশিয়ান বসানো ([[Technician::best()]]); ০ = হাতের কাজের সীমা নেই
        // ⭐ ফাঁক ৭২ — টেকনিশিয়ান নিজে কারো হাতে না থাকা কাজ নিতে পারেন কি না (ডিফল্ট বন্ধ — ভাগ করার কাজ ডেস্কের)
        ['key' => 'service.self_take', 'label' => 'service::settings.self_take', 'type' => 'boolean', 'default' => false, 'group' => 'service'],
        ['key' => 'service.auto_assign', 'label' => 'service::settings.auto_assign', 'type' => 'boolean', 'default' => false, 'group' => 'service'],
        ['key' => 'service.auto_assign_skilled_only', 'label' => 'service::settings.auto_assign_skilled_only', 'type' => 'boolean', 'default' => true, 'group' => 'service'],
        ['key' => 'service.auto_assign_max', 'label' => 'service::settings.auto_assign_max', 'type' => 'integer', 'default' => 0, 'group' => 'service'],
        ['key' => 'service.fee_waived_on_repair', 'label' => 'service::settings.fee_waived_on_repair', 'type' => 'boolean', 'default' => true, 'group' => 'service'],
        /*
         * ⭐ SLA — প্রতি ধাপে সময়ের লক্ষ্য, ঘণ্টায় (পরিকল্পনার অংশ ৪); ব্র্যান্ডে পাঠানো ৩৩৬ (১৪ দিন)। ⓘ ডিফল্ট মোবাইল রিপেয়ারের সাধারণ মান (RepairDesk/
         *   ServiceM8-এর ধাঁচে): জমা থেকে টেকনিশিয়ানের হাতে ২ ঘণ্টা, রোগনির্ণয় ২৪, সম্মতি ৪৮, যন্ত্রাংশ ৭২, মেরামত ২৪, যাচাই ৪,
         *   প্রস্তুত থেকে নিতে আসা ৭২। জরুরি কাজে অর্ধেক; ০ = সেই ধাপে লক্ষ্য নেই।
         */
        ...array_map(fn (string $state, int $hours): array => ['key' => 'service.sla.'.$state, 'label' => 'service::settings.sla_'.$state,
            'type' => 'integer', 'default' => $hours, 'group' => 'service'],
            JobCard::BOARD, [2, 24, 48, 72, 24, 4, 336, 72]),
        // ⭐ ফাঁক ৫ — SLA-র আগাম সতর্ক আর ওপরে পাঠানো ([[SlaWatch]])
        // ⭐ ফাঁক ৭৬ — টেকনিশিয়ানের ব্যস্ততার হিসাবে দিনে কত ঘণ্টা কাজ
        // ⭐ ফাঁক ৯১ — দোকানের খোলা ঘণ্টা: সময়সীমা কেবল এই সময়ে গোনা ("10:00"/"20:00"; খালি = ২৪ ঘণ্টা), সাপ্তাহিক বন্ধ ("fri"), ছুটির তারিখ
        ['key' => 'service.hours.open', 'label' => 'service::settings.hours_open', 'type' => 'string', 'default' => '', 'group' => 'service'],
        ['key' => 'service.hours.close', 'label' => 'service::settings.hours_close', 'type' => 'string', 'default' => '', 'group' => 'service'],
        ['key' => 'service.hours.closed_days', 'label' => 'service::settings.hours_closed_days', 'type' => 'string', 'default' => '', 'group' => 'service'],
        ['key' => 'service.hours.holidays', 'label' => 'service::settings.hours_holidays', 'type' => 'string', 'default' => '', 'group' => 'service'],
        ['key' => 'service.work_hours_per_day', 'label' => 'service::settings.work_hours_per_day', 'type' => 'integer', 'default' => 8, 'group' => 'service'],
        ['key' => 'service.work_hours_per_week', 'label' => 'service::settings.work_hours_per_week', 'type' => 'integer', 'default' => 48, 'group' => 'service'], // ⭐ ফাঁক ৩১৯
        ['key' => 'service.sla.warn_minutes', 'label' => 'service::settings.sla_warn_minutes', 'type' => 'integer', 'default' => 60, 'group' => 'service'],
        ['key' => 'service.sla.escalate_after', 'label' => 'service::settings.sla_escalate_after', 'type' => 'integer', 'default' => 4, 'group' => 'service'],
    ],

    // ⓘ জব নম্বর — কোম্পানি-ব্যাপী সিরিজ নিজে তৈরি হয়; শাখা ধরে আলাদা চাইলে মাস্টার ডাটার নম্বর সিরিজে
    'doc_types' => [
        JobCard::DOC_TYPE => 'service::doc.job',
        // ⭐ S6 — সেবা চুক্তি
        \App\Modules\Service\Models\Contract::DOC_TYPE => 'service::doc.contract',
    ],

    'drill_sources' => [
        'service_job' => JobCard::class,
    ],

    // ⓘ টাকা নড়ে বিক্রয় আর কাউন্টারে — এখানে নয় ([[EveryModuleSaysWhereMoneyMovesTest]])
    'moves_money' => [],

    // ⭐ sv24a — একই নামের প্যাকেজ দুইবার নয় ("৩ বার স্ক্রিন প্রোটেক্টর") — DuplicationEngine
    'duplicates' => [
        ['model' => \App\Modules\Service\Models\Package::class, 'name' => ['name_en', 'name_bn']],
    ],
];
