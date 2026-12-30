<?php

declare(strict_types=1);

/*
 * ⭐ বিউটি ও ওয়েলনেস — সেলুন, পার্লার, স্পা, নেইল, ক্লিনিক, চেইন ও ফ্র্যাঞ্চাইজ (মালিকের চূড়ান্ত পরিকল্পনা v3.0, ১৯ ডিসেম্বর ২০২৬)।
 * নকশা: docs/Beauty — B0 design (ERD, permissions, booking engine, API, split).md · মিলানো: Fresha, Zenoti, Phorest, Mindbody,
 * Booker, Boulevard, Vagaro, Mangomint, Meevo, Square Appointments, Timely, GlossGenius।
 *
 * ⛔ খাতা রাখে না — বিল বিক্রয়/POS, মাল মজুদ, বেতন-হাজিরা HR, সই অনুমোদন, খবর নোটিশ/SMS। বুকিং ইঞ্জিন Core-এ ([[\App\Core\Booking\Booker]])।
 * ⛔ গ্রাহক কোম্পানিতে একজন (একটাই প্রোফাইল, সব শাখায়) — বিক্রয়/ডিপোর এক-শাখা-এক-গ্রাহক নিয়মে হাত দেয় না।
 * ⓘ চার ভাগে কাজ: কাঠামো + বুকিং + ক্যালেন্ডার (CO), সামনের ডেস্ক (abos-64: Routes/front-desk.php), গ্রাহক/সদস্যপদ/প্যাকেজ (CRM),
 *   ডিজিটাল/API (Commerce), কমিশন/রোস্টার/ফ্র্যাঞ্চাইজ/একাডেমি (Service Mgt: Routes/franchise.php)।
 */
$menu = [
    'transactions' => [
        // ⭐ সেলুন কাউন্টার — এক কাউন্টার ইঞ্জিনেরই দরজা, আলাদা কাউন্টার নয় (মালিক, ২২ ডিসেম্বর ২০২৬: "সেলুনের কাউন্টারটা কাউন্টার হিসাবেই রাখো, একটা মেনু সেলুন কাউন্টার")
        ['label' => 'beauty::menu.salon_counter', 'icon' => 'cash', 'route' => 'sales.pos.index', 'route_params' => ['counter' => 1], 'permission' => 'sales.pos',
            'from' => 'sales', 'setting' => 'sales.screen_pos', 'opens' => ['sales.pos.*', 'sales.print.invoice', 'sales.invoice.show', 'sales.doctor.quick']],
        ['label' => 'beauty::menu.calendar', 'icon' => 'calendar', 'route' => 'beauty.calendar', 'permission' => 'beauty.appointment.view'],
        ['label' => 'beauty::menu.today', 'icon' => 'clock', 'route' => 'beauty.today', 'permission' => 'beauty.appointment.update'],
        ['label' => 'beauty::menu.waitlist', 'icon' => 'inbox', 'route' => 'beauty.waitlist.index', 'permission' => 'beauty.appointment.create'],
        // plan rows 17/73 - the guests' "1" / "2" replies
        ['label' => 'beauty::menu.replies', 'icon' => 'chat', 'route' => 'beauty.replies.index', 'permission' => 'beauty.appointment.view'],
        ['label' => 'beauty::menu.group', 'icon' => 'people', 'route' => 'beauty.group.index', 'permission' => 'beauty.appointment.create'],
        ['label' => 'beauty::menu.classes', 'icon' => 'people', 'route' => 'beauty.classes', 'permission' => 'beauty.appointment.view'],
        // ⭐ স্পা-দিনের যাত্রাপথ — এখন কোথায় (§13-94)
        ['label' => 'beauty::menu.journey', 'icon' => 'swap', 'route' => 'beauty.journey.desk', 'permission' => 'beauty.appointment.view'],
        ['label' => 'beauty::menu.queue', 'icon' => 'list', 'route' => 'beauty.queue.index', 'permission' => 'beauty.queue.manage'],
        ['label' => 'beauty::menu.consent', 'icon' => 'check-circle', 'route' => 'beauty.consent.index', 'permission' => 'beauty.queue.manage'],
        ['label' => 'beauty::menu.my_day', 'icon' => 'person', 'route' => 'beauty.my_day', 'permission' => 'beauty.commission.view_own'],
        // ⭐ দোকান চালানো — খোলা/বন্ধ/পরিচ্ছন্নতার চেকলিস্ট (§13-90) আর ঘটনার খাতা (§13-91)
        ['label' => 'beauty::menu.shop_checks', 'icon' => 'check', 'route' => 'beauty.shop_check.today', 'permission' => 'beauty.checklist.do'],
        ['label' => 'beauty::menu.linen', 'icon' => 'refresh', 'route' => 'beauty.linen.index', 'permission' => 'beauty.linen.move'],
        ['label' => 'beauty::menu.incidents', 'icon' => 'bell', 'route' => 'beauty.incident.index', 'permission' => 'beauty.incident.report'],
        // ⭐ গ্রাহক-পাতা — কোম্পানি-জোড়া এক প্রোফাইল (CRM-এর ভাগ)
        ['label' => 'beauty::menu.customers', 'icon' => 'customer', 'route' => 'beauty.customer.index', 'permission' => 'beauty.view'],
    ],
    'master' => [
        ['label' => 'beauty::menu.services', 'master_list' => true, 'icon' => 'list', 'route' => 'beauty.service.index', 'permission' => 'beauty.service.view'],
        ['label' => 'beauty::menu.professionals', 'master_list' => true, 'icon' => 'people', 'route' => 'beauty.professional.index', 'permission' => 'beauty.professional.view'],
        ['label' => 'beauty::menu.resources', 'master_list' => true, 'icon' => 'grid', 'route' => 'beauty.resource.index', 'permission' => 'beauty.resource.manage'],
        ['label' => 'beauty::menu.branches', 'master_list' => true, 'icon' => 'home', 'route' => 'beauty.branch.index', 'permission' => 'beauty.settings'],
        // the brand and its online booking address, and the Book Now links (D6) - neither was in the menu before the 19 Dec demo walk
        ['label' => 'beauty::menu.brands', 'master_list' => true, 'icon' => 'star', 'route' => 'beauty.brand.index', 'permission' => 'beauty.settings'],
        ['label' => 'beauty::menu.book_now', 'icon' => 'link', 'route' => 'beauty.book_now', 'permission' => 'beauty.settings'],
        // ⭐ ফ্র্যাঞ্চাইজ (Service Mgt) — চুক্তি, রয়্যালটি, পরিদর্শন
        ['label' => 'beauty::menu.franchise', 'master_list' => true, 'icon' => 'building', 'route' => 'beauty.franchise.index', 'permission' => 'beauty.franchise.view'],
        ['label' => 'beauty::menu.redemptions', 'icon' => 'swap', 'route' => 'beauty.franchise.redemptions', 'permission' => 'beauty.franchise.view'],
        ['label' => 'beauty::menu.inspections', 'icon' => 'check', 'route' => 'beauty.franchise.inspections', 'permission' => 'beauty.franchise.view'],
        ['label' => 'beauty::menu.academy', 'master_list' => true, 'icon' => 'book', 'route' => 'beauty.academy.index', 'permission' => 'beauty.academy.manage'],
        ['label' => 'beauty::menu.rota', 'icon' => 'calendar', 'route' => 'beauty.rota.index', 'permission' => 'beauty.rota.view'],
        ['label' => 'beauty::menu.rota_attendance', 'icon' => 'clock', 'route' => 'beauty.rota.attendance', 'permission' => 'beauty.rota.manage', 'needs_module' => 'hr'],
        ['label' => 'beauty::menu.backbar', 'icon' => 'inventory', 'route' => 'beauty.backbar.restock', 'permission' => 'beauty.backbar.restock', 'needs_module' => 'inventory'],
        ['label' => 'beauty::menu.shop_checklists', 'master_list' => true, 'icon' => 'list', 'route' => 'beauty.shop_check.lists', 'permission' => 'beauty.checklist.manage'],
        // ⭐ গ্রাহক ধরে রাখা (B4) — মতামত আর হারিয়ে যাওয়া গ্রাহক
        ['label' => 'beauty::menu.reviews', 'icon' => 'star', 'route' => 'beauty.review.index', 'permission' => 'beauty.review.view'],
        ['label' => 'beauty::menu.lapsed', 'icon' => 'megaphone', 'route' => 'beauty.lapsed.index', 'permission' => 'beauty.retention.manage'],
        ['label' => 'beauty::menu.renewals', 'icon' => 'refresh', 'route' => 'beauty.renewal.index', 'permission' => 'beauty.membership.renewals'],
        ['label' => 'beauty::menu.offers', 'icon' => 'promotion', 'route' => 'beauty.offer.index', 'permission' => 'beauty.offer.manage'],
        // ⭐ কর্পোরেট বাকি (পরিকল্পনা ৫৭)
        ['label' => 'beauty::menu.corporate', 'master_list' => true, 'icon' => 'building', 'route' => 'beauty.corporate.index', 'permission' => 'beauty.corporate.manage'],
        // ⭐ হোটেলের স্পা — রুমের চার্জ মেলানো (সারি 95)
        ['label' => 'beauty::menu.room_charges', 'icon' => 'building', 'route' => 'beauty.pms.charges', 'permission' => 'beauty.pms.view'],
        // ⭐ আগাম বিক্রির পরিকল্পনা (CRM-এর ভাগ) — বেচা গ্রাহকের পাতা থেকে
        // plan row 51 - off-peak prices online
        ['label' => 'beauty::menu.off_peak', 'master_list' => true, 'icon' => 'promotion', 'route' => 'beauty.off_peak', 'permission' => 'beauty.price.manage'],
        // ⭐ প্যাকেজ আর সদস্যপদ বানানোর আসল পাতা (মালিক, CO ২০ ডিসেম্বর ২০২৬) — পুরনো এক-পাতার ছক এখানে ফেরে
        ['label' => 'beauty::menu.package_plans', 'master_list' => true, 'icon' => 'receipt', 'route' => 'beauty.package_plan.index', 'permission' => 'beauty.package.view'],
        ['label' => 'beauty::menu.membership_plans', 'master_list' => true, 'icon' => 'star', 'route' => 'beauty.membership_plan.index', 'permission' => 'beauty.membership.view'],
        ['label' => 'beauty::menu.commission', 'icon' => 'wallet', 'route' => 'beauty.commission.index', 'permission' => 'beauty.commission.view_own'],
        ['label' => 'beauty::menu.commission_plans', 'master_list' => true, 'icon' => 'scale', 'route' => 'beauty.commission.plans', 'permission' => 'beauty.commission.approve'],
    ],
    'reports' => [
        // ⭐ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): রিপোর্টের পাতা আর দিনশেষ মেনুতে; বাকি নয়টা রিপোর্ট সেন্টারে (`center_only`) — আগাম টাকার দুটো সেখানেও কেবল নিজের চাবিতে
        ['label' => 'beauty::menu.reports', 'icon' => 'reports', 'route' => 'beauty.report.index', 'permission' => 'beauty.report.view'],
        // ⭐ মালিকের দিন-শেষ — শাখা ধরে এক পর্দায়
        ['label' => 'beauty::menu.day_end', 'icon' => 'moon', 'route' => 'beauty.report.day_end', 'permission' => 'beauty.report.day_end'],
        // ⭐ আগাম দায় (খাতার সাথে) আর মেয়াদ — একই পাতার ভাগ, নিজের চাবিতে
        ['center_only' => true, 'label' => 'beauty::menu.liability_report', 'icon' => 'wallet', 'route' => 'beauty.report.index', 'route_params' => ['tab' => 'liability'], 'permission' => 'beauty.report.prepaid'],
        ['center_only' => true, 'label' => 'beauty::menu.expiry_report', 'icon' => 'clock', 'route' => 'beauty.report.index', 'route_params' => ['tab' => 'expiry'], 'permission' => 'beauty.report.prepaid'],
        // ⭐ রিপোর্ট সেন্টারের তিনটা — সূচি করে ইমেইলে (পরিকল্পনা §13-80); স্লাগ [[BeautyReportCenterController::SLUGS]]-এর হুবহু
        ['center_only' => true, 'label' => 'beauty::menu.rc_bookings', 'icon' => 'calendar', 'route' => 'beauty.report.show', 'route_params' => ['slug' => 'bookings'], 'permission' => 'beauty.report.view'],
        ['center_only' => true, 'label' => 'beauty::menu.rc_prepaid_sold', 'icon' => 'receipt', 'route' => 'beauty.report.show', 'route_params' => ['slug' => 'prepaid-sold'], 'permission' => 'beauty.report.view'],
        ['center_only' => true, 'label' => 'beauty::menu.group_report', 'icon' => 'building', 'route' => 'beauty.report.group', 'permission' => 'beauty.report.view'],
        ['center_only' => true, 'label' => 'beauty::menu.rc_by_brand', 'icon' => 'promotion', 'route' => 'beauty.report.show', 'route_params' => ['slug' => 'by-brand'], 'permission' => 'beauty.report.view'],
        // ⭐ কে কোন ব্যাচ পেলেন — ব্যাচ ফেরত ডাকলে (§13 সারি 97)
        ['center_only' => true, 'label' => 'beauty::menu.rc_batch_trace', 'icon' => 'search', 'route' => 'beauty.report.show', 'route_params' => ['slug' => 'batch-trace'], 'permission' => 'beauty.report.view'],
        // ⭐ হারানো ওয়াক-ইন, কারণ ধরে (§13 সারি 26)
        ['center_only' => true, 'label' => 'beauty::menu.rc_walk_ins_lost', 'icon' => 'person', 'route' => 'beauty.report.show', 'route_params' => ['slug' => 'walk-ins-lost'], 'permission' => 'beauty.report.view'],
        ['center_only' => true, 'label' => 'beauty::menu.rc_commission', 'icon' => 'wallet', 'route' => 'beauty.report.show', 'route_params' => ['slug' => 'commission'], 'permission' => 'beauty.commission.view'],
    ],
];

return [
    'code' => 'beauty',

    'name' => [
        'en' => 'Beauty & Wellness',
        'bn' => 'বিউটি ও ওয়েলনেস',
    ],

    'editions' => [
        'abos' => ['name' => ['en' => 'Beauty & Wellness', 'bn' => 'বিউটি ও ওয়েলনেস'], 'menu' => $menu],
        'managio' => ['name' => ['en' => 'Beauty & Wellness', 'bn' => 'বিউটি ও ওয়েলনেস'], 'menu' => $menu],
    ],

    'version' => '0.1.0',

    'depends_on' => ['master_data', 'accounts', 'inventory', 'sales', 'customer', 'hr', 'promotion'],

    // ⓘ ব্যবসার ভাগে, সার্ভিসের পরে
    'nav' => ['section' => 'business', 'order' => 73],

    'permissions' => [
        'beauty.view',
        'beauty.service.view',
        'beauty.service.manage',
        'beauty.price.manage',
        'beauty.resource.manage',
        'beauty.professional.view',
        'beauty.professional.manage',
        'beauty.rota.view',
        'beauty.rota.manage',
        'beauty.appointment.view',
        'beauty.appointment.create',
        'beauty.appointment.update',
        'beauty.appointment.cancel',
        'beauty.appointment.override',
        'beauty.queue.manage',
        'beauty.checkout',
        'beauty.quote.manage', // abos-64 — ব্রাইডাল কোটেশন আর কিস্তির পে-লিংক (সারি 52)
        'beauty.membership.view',
        'beauty.membership.sell',
        'beauty.package.view',
        'beauty.package.sell',
        // ⭐ প্যাকেজ আর সদস্যপদ বানানো, বদলানো, কপি, চালু/বন্ধ ([[\App\Modules\Beauty\Http\Controllers\Plans\PackagePlanController]])
        'beauty.package.manage',
        'beauty.membership.manage',
        // ⭐ কর্পোরেট বাকি (পরিকল্পনা ৫৭) — প্রতিষ্ঠানের খাতা, কর্মী, মাসের কাগজ ([[\App\Modules\Beauty\Http\Controllers\CorporateController]])
        'beauty.corporate.manage',
        // ⭐ হোটেলের স্পা (সারি 95) — রুমের চার্জের দিন-শেষের মেলানো দেখা, আর শাখার PMS সংযোগ ও মেলানোর কাজ ([[\App\Modules\Beauty\Http\Controllers\PmsController]])
        'beauty.pms.view',
        'beauty.pms.manage',
        // ⭐ CRM — দুটো প্রোফাইল এক করা আর পরিবারের অ্যাকাউন্ট ([[CustomerProfiles]])
        'beauty.customer.merge',
        'beauty.customer.family',
        // ⭐ B4 — মতামত দেখা (খারাপ মতামতের নোটিশও এই চাবিতে) আর হারিয়ে যাওয়া গ্রাহককে ডাকা
        'beauty.review.view',
        'beauty.retention.manage',
        // ⭐ অফার — জন্মদিন/বিবাহবার্ষিকী আর ফেরানো; ফল দেখা আর তালিকা থেকে পাঠানো
        'beauty.offer.manage',
        // ⭐ সদস্যপদের নবায়ন — ডেস্কের তালিকা আর পে-লিংক পাঠানো
        'beauty.membership.renewals',
        'beauty.commission.view_own',
        'beauty.commission.view',
        'beauty.commission.approve',
        'beauty.consent.view_sensitive',
        // ⭐ ক্লিনিক্যালের মুখের চার্ট দেখা ও লেখা (সারি 97) — নিজের করা লাইনে কর্মী চাবি ছাড়াই
        'beauty.clinical.chart',
        // ⭐ পুরনো খাতার প্যাকেজের বাকি আমদানি — খাতায় খোলা জের বসায় (পরিকল্পনা §৭-১৮; [[PackageBalanceImporter]])
        'beauty.package.import',
        'beauty.franchise.view',
        'beauty.franchise.manage',
        'beauty.franchise.royalty',
        'beauty.inspection.manage',
        'beauty.academy.manage',
        'beauty.report.view',
        'beauty.report.prepaid',
        'beauty.report.day_end',
        'beauty.checklist.do',
        'beauty.checklist.manage',
        'beauty.incident.report',
        'beauty.incident.close',
        'beauty.backbar.restock',
        'beauty.linen.move',
        'beauty.linen.manage',
        'beauty.settings',
    ],

    // ⓘ নকশার অংশ ২ — রিসেপশন, স্টাইলিস্ট/থেরাপিস্ট, শাখার ম্যানেজার, ফ্র্যাঞ্চাইজ অ্যাডমিন, অডিটর (শুধু দেখা); সুপার অ্যাডমিন সব পান
    'role_templates' => [
        'Beauty Reception' => ['beauty.view', 'beauty.service.view', 'beauty.professional.view', 'beauty.rota.view', 'beauty.appointment.view', 'beauty.appointment.create', 'beauty.appointment.update', 'beauty.appointment.cancel', 'beauty.queue.manage', 'beauty.checkout', 'beauty.quote.manage', 'beauty.membership.view', 'beauty.membership.sell', 'beauty.package.view', 'beauty.package.sell', 'beauty.customer.family', 'beauty.checklist.do', 'beauty.incident.report', 'beauty.linen.move'],
        'Stylist / Therapist' => ['beauty.view', 'beauty.service.view', 'beauty.appointment.view', 'beauty.commission.view_own', 'beauty.rota.view'],
        'Beauty Manager' => ['beauty.view', 'beauty.service.view', 'beauty.service.manage', 'beauty.price.manage', 'beauty.resource.manage', 'beauty.professional.view', 'beauty.professional.manage', 'beauty.rota.view', 'beauty.rota.manage', 'beauty.appointment.view', 'beauty.appointment.create', 'beauty.appointment.update', 'beauty.appointment.cancel', 'beauty.appointment.override', 'beauty.queue.manage', 'beauty.checkout', 'beauty.quote.manage', 'beauty.membership.view', 'beauty.membership.sell', 'beauty.package.view', 'beauty.package.sell', 'beauty.package.manage', 'beauty.membership.manage', 'beauty.customer.merge', 'beauty.customer.family', 'beauty.review.view', 'beauty.retention.manage', 'beauty.offer.manage', 'beauty.membership.renewals', 'beauty.commission.view_own', 'beauty.commission.view', 'beauty.commission.approve', 'beauty.consent.view_sensitive', 'beauty.inspection.manage', 'beauty.report.view', 'beauty.report.prepaid', 'beauty.report.day_end', 'beauty.corporate.manage', 'beauty.pms.view', 'beauty.pms.manage', 'beauty.checklist.do', 'beauty.checklist.manage', 'beauty.incident.report', 'beauty.incident.close', 'beauty.backbar.restock', 'beauty.clinical.chart', 'beauty.linen.move', 'beauty.linen.manage'],
        'Franchise Admin' => ['beauty.view', 'beauty.report.view', 'beauty.report.prepaid', 'beauty.franchise.view', 'beauty.franchise.manage', 'beauty.franchise.royalty', 'beauty.inspection.manage'],
        'Beauty Auditor' => ['beauty.view', 'beauty.service.view', 'beauty.professional.view', 'beauty.rota.view', 'beauty.appointment.view', 'beauty.membership.view', 'beauty.package.view', 'beauty.commission.view', 'beauty.franchise.view', 'beauty.report.view', 'beauty.report.prepaid', 'beauty.report.day_end', 'beauty.pms.view'],
    ],

    'menu' => $menu,

    // ⭐ রিপোর্ট সেন্টারে নিবন্ধন — সূচি, রপ্তানি, ফোন একই সংজ্ঞা থেকে ([[BeautyCenterReports]])
    'reports' => [
        \App\Modules\Beauty\Reports\BeautyCenterReports::class,
    ],

    /*
     * ⭐ Core ইঞ্জিনের দরজা — ইঞ্জিন এক জায়গায় (Core), টেবিল এখানে (মালিক, ১৯ ডিসেম্বর ২০২৬: "ইঞ্জিন দিয়ে চালাও সব কিছু, সেন্ট্রালি")।
     */
    // ⭐ Service Mgt — বিল পাকা হলে কমিশন, ফেরতে উল্টো ([[BeautyCommissionFeed]])
    // ⓘ আগাম-ইঞ্জিন (বিউটির দোকান) যা ঘোষণা করে — ব্যবহার উল্টালে কমিশনের মতো শ্রোতারা নিজের দিক ফেরায়
    'events' => [
        \App\Core\Events\PrepaidUseReversed::class,
    ],
    /* ⭐ গ্রাহকের তথ্যের অনুরোধে বিউটির ভাগ — অ্যালার্জি, ফর্মুলা, সম্মতিপত্র, ছবি, রিভিউ (পরিকল্পনা ৪৩; [[BeautyPersonalData]]) */
    'personal_data' => [
        \App\Modules\Beauty\Customers\BeautyPersonalData::class,
    ],

    /* ⭐ CRM-এর ভাগে বিউটির নিয়ম — শেষ আসা, হারিয়ে যাওয়া, সেবা, জীবনভর খরচ (পরিকল্পনা ৭১; [[BeautySegmentRules]]) */
    'segment_rules' => [
        \App\Modules\Beauty\Customers\BeautySegmentRules::class,
    ],

    /* ⭐ "নিজের রিপোর্ট"-এ বিউটির তথ্য — বুকিং, সেবার সারি, কমিশন, আগাম বিক্রি (পরিকল্পনার সারি ৮১; [[BeautyBuilderObjects]]) */
    'builder_objects' => [
        \App\Modules\Beauty\Reports\BeautyBuilderObjects::class,
    ],

    /* ⭐ পুরনো সেলুনের খাতা — অতিথি আর প্যাকেজের বাকি, Core-এর ইমপোর্টে (আগে দেখা, ভুল সারির তালিকা; পরিকল্পনা §৭-১৮, ১৯ ডিসেম্বর ২০২৬) */
    'imports' => [
        'beauty_guests' => \App\Modules\Beauty\Imports\GuestImporter::class,
        'beauty_packages' => \App\Modules\Beauty\Imports\PackageBalanceImporter::class,
        // ⭐ পুরনো খাতার আগাম বুকিং (§৭-১৮) — ডেস্কের বুকিং-ইঞ্জিন দিয়ে, সারি ধরে
        'beauty_bookings' => \App\Modules\Beauty\Imports\BookingImporter::class,
    ],

    'listeners' => [
        // ⛔ আবার বাঁধা সবার আগে — কমিশন তার পরে "কে করলেন" পড়ে (দুটোই sync)
        \App\Modules\Sales\Events\InvoiceConfirmed::class => [\App\Modules\Beauty\Listeners\RebindWhoDidItWhenTheBillIsConfirmed::class, \App\Modules\Beauty\Listeners\SettleTheSalonBillWhenItIsConfirmed::class, \App\Modules\Beauty\Listeners\EarnCommissionWhenTheBillIsPaid::class, \App\Modules\Beauty\Listeners\GiveTheReferrerTheirCreditOnTheFirstBill::class, \App\Modules\Beauty\Listeners\SendTheRoomChargeWhenTheBillIsConfirmed::class],
        \App\Modules\Sales\Events\InvoiceCancelled::class => [\App\Modules\Beauty\Listeners\GivePrepaidBackWhenTheBillIsCancelled::class,
            \App\Modules\Beauty\Listeners\TakeCommissionBackWhenTheBillIsCancelled::class, \App\Modules\Beauty\Listeners\GiveTheBackbarBackWhenTheBillIsCancelled::class],
        \App\Modules\Sales\Events\SalesReturnConfirmed::class => [\App\Modules\Beauty\Listeners\TakeCommissionBackWhenTheBillComesBack::class, \App\Modules\Beauty\Listeners\GiveTheBackbarBackWhenTheBillComesBack::class, \App\Modules\Beauty\Listeners\GivePrepaidBackWhenTheBillComesBack::class],
        \App\Core\Events\PrepaidUseReversed::class => [\App\Modules\Beauty\Listeners\TakeCommissionBackWhenASessionIsReversed::class],
    ],

    // plan rows 17/73 - a guest's "1" / "2" reply ([[\App\Core\Services\InboundReplyBook]])
    // ⭐ বিউটির রাখা বিলের দাম কাউন্টার আবার কষে না, আর ইঞ্জিনের দাম-বসানো সারি দাম-নিয়মের মাফ পায় ([[BeautyPricedBills]]; বাঁধন নয় — রেস্টুরেন্টও পাশে বসে)
    'priced_bills' => [
        \App\Modules\Beauty\Services\BeautyPricedBills::class,
    ],

    'inbound_replies' => [
        \App\Modules\Beauty\Services\Digital\StopReplies::class, // "STOP" আগে — বিজ্ঞাপন বন্ধ
        \App\Modules\Beauty\Services\Digital\TwoWayReplies::class,
    ],

    'bindings' => [
        \App\Core\Engines\Booking\Contracts\BookingStore::class => \App\Modules\Beauty\Booking\BeautyBookingStore::class,
        \App\Core\Engines\Booking\Contracts\ReminderSource::class => \App\Modules\Beauty\Booking\BeautyReminders::class,
        \App\Core\Engines\Schedule\Contracts\WorkingTimeSource::class => \App\Modules\Beauty\Booking\BeautyWorkingTime::class,
        \App\Core\Engines\Pricing\Contracts\PriceSource::class => \App\Modules\Beauty\Booking\BeautyPrices::class,
        // ⭐ আগাম-ইঞ্জিন (CRM-এর অংশ, নকশা §6) — প্যাকেজ/সদস্যপদ/ওয়ালেট বিউটির টেবিলে, দায় হিসাবের খাতে
        \App\Core\Engines\Prepaid\Contracts\PrepaidStore::class => \App\Modules\Beauty\Prepaid\BeautyPrepaidStore::class,
        \App\Core\Engines\Retention\Contracts\RetentionSource::class => \App\Modules\Beauty\Retention\BeautyRetentionSource::class,
        \App\Core\Engines\Prepaid\Contracts\PrepaidBooks::class => \App\Modules\Beauty\Prepaid\BeautyPrepaidBooks::class,
        // ⭐ abos-64 — লাইন আর সম্মতির ইঞ্জিন ([[QueueEngine]], [[ConsentEngine]])
        \App\Core\Engines\Queue\Contracts\QueueStore::class => \App\Modules\Beauty\Queue\BeautyQueueStore::class,
        \App\Core\Engines\Consent\Contracts\ConsentStore::class => \App\Modules\Beauty\Consent\BeautyConsentStore::class,
        \App\Core\Engines\Booking\Contracts\StartCheck::class => \App\Modules\Beauty\Booking\BeautyStartCheck::class,
        \App\Core\Engines\Waitlist\Contracts\WaitlistStore::class => \App\Modules\Beauty\Waitlist\BeautyWaitlistStore::class, // abos-64 — অপেক্ষার তালিকা
        \App\Core\Engines\Backbar\Contracts\BackbarStore::class => \App\Modules\Beauty\Backbar\BeautyBackbarStore::class, // abos-64 — সেবায় মাল খরচ
        \App\Core\Engines\Booking\Contracts\ServiceDone::class => \App\Modules\Beauty\Backbar\BeautyServiceDone::class,
        \App\Core\Engines\VisitRecord\Contracts\VisitRecordStore::class => \App\Modules\Beauty\VisitRecord\BeautyVisitRecordStore::class, // সেবার পরের নোট আর ছবি
        \App\Core\Engines\Kiosk\Contracts\KioskStore::class => \App\Modules\Beauty\Kiosk\BeautyKioskStore::class, // শাখার ট্যাবলেটে নিজে চেক-ইন
        \App\Core\Engines\Queue\Contracts\TicketDone::class => \App\Modules\Beauty\Backbar\BeautyTicketDone::class, // ওয়াক-ইন টোকেন শেষ → ব্যাকবারের মাল
        \App\Core\Engines\Booking\Contracts\SlotFreed::class => \App\Modules\Beauty\Waitlist\BeautySlotFreed::class, // বাতিল/না-আসা → অপেক্ষার প্রথম জনকে SMS
        \App\Core\Engines\Settlement\Contracts\SettlementStore::class => \App\Modules\Beauty\Franchise\BeautySettlementStore::class, // Service Mgt — রয়্যালটি, ক্রস-রিডেম্পশন
        \App\Core\Engines\Commission\Contracts\CommissionStore::class => \App\Modules\Beauty\Commission\BeautyCommissionStore::class, // Service Mgt — কমিশন, টিপ পুল, ভাড়া
        \App\Core\Contracts\PayrollExtras::class => \App\Modules\Beauty\Commission\BeautyPayrollExtras::class, // কমিশন আর টিপ বেতনে (HR)
        \App\Core\Engines\Rota\Contracts\RotaStore::class => \App\Modules\Beauty\Rota\BeautyRotaStore::class, // Service Mgt — রোস্টার, বদলি
        \App\Core\Engines\Quote\Contracts\QuoteStore::class => \App\Modules\Beauty\Quote\BeautyQuoteStore::class, // abos-64 — ব্রাইডাল কোটেশন, কিস্তি
        \App\Core\Engines\Enrolment\Contracts\EnrolmentStore::class => \App\Modules\Beauty\Academy\BeautyEnrolmentStore::class, // Service Mgt — একাডেমি
        // Beauty digital — one customer per company by phone (CRM extends it)
        \App\Core\Contracts\CustomerByPhone::class => \App\Modules\Beauty\Customers\CustomerByPhoneLookup::class,
    ],

    /*
     * ⛔ ডিফল্টে বন্ধ (Service/Restaurant/Commerce-এর ছাঁচ) — Adi, Managio, MRG-এ নিজে আসে না; বিউটির ছয় ধরনের কোম্পানি খুললে চালু হয়ে আসে
     *    ([[config/business_kinds.php]])।
     */
    'settings' => [
        ['key' => 'beauty.enabled', 'label' => 'beauty::settings.enabled', 'type' => 'boolean', 'default' => false, 'group' => 'screens'],
        // ⛔ স্বয়ংক্রিয় SMS কেবল চালু করলে (মালিকের নিয়ম) — টোকেন ডাকলে, আর ওয়েটলিস্টে জায়গা খালি হলে
        ['key' => 'beauty.queue_sms', 'label' => 'beauty::settings.queue_sms', 'type' => 'boolean', 'default' => false, 'group' => 'beauty'],
        // ⭐ ক্লিনিক্যাল সুইচ (পরিকল্পনা §2, §12 "প্রতিটা সেলুনকে ক্লিনিক ধরে নেওয়া নয়") — চালু করলে ক্লিনিক্যাল সেবায় মুখের চার্ট
        ['key' => 'beauty.clinical', 'label' => 'beauty::settings.clinical', 'type' => 'boolean', 'default' => false, 'group' => 'beauty'],
        ['key' => 'beauty.waitlist_sms', 'label' => 'beauty::settings.waitlist_sms', 'type' => 'boolean', 'default' => false, 'group' => 'beauty'],
        // ⓘ অগ্রিম (সদস্যপদ/প্যাকেজ/গিফট) কোম্পানির এক দায়; সেবা দিলে আয় কোন শাখার — যে শাখা সেবা দিল (served) না যে বিক্রি করল (sold)
        ['key' => 'beauty.revenue_branch', 'label' => 'beauty::settings.revenue_branch', 'type' => 'choice', 'options' => ['served', 'sold'], 'option_label' => 'beauty::settings.revenue_branch_', 'default' => 'served', 'group' => 'beauty'],
        ['key' => 'beauty.breakage', 'label' => 'beauty::settings.breakage', 'type' => 'choice', 'options' => ['on_expiry', 'never'], 'option_label' => 'beauty::settings.breakage_', 'default' => 'on_expiry', 'group' => 'beauty'],
        ['key' => 'beauty.slot_minutes', 'label' => 'beauty::settings.slot_minutes', 'type' => 'integer', 'default' => 5, 'group' => 'beauty'],
        ['key' => 'beauty.hold_minutes', 'label' => 'beauty::settings.hold_minutes', 'type' => 'integer', 'default' => 10, 'group' => 'beauty'],
        // D3 - web deposit, percent of the booking's price (owner decision 19 Dec: 0 = no deposit); asked only with a gateway
        ['key' => 'beauty.web_deposit_percent', 'label' => 'beauty::settings.web_deposit_percent', 'type' => 'string', 'default' => '0', 'group' => 'beauty'],
        // plan §13 row 20 - deposit only from new guests (and from one who once did not come); off = everyone pays it
        ['key' => 'beauty.web_deposit_new_only', 'label' => 'beauty::settings.web_deposit_new_only', 'type' => 'boolean', 'default' => false, 'group' => 'beauty'],
        // D5 - gift card amounts sold on the site (comma list; empty = none) and their life in days (0 = no end)
        ['key' => 'beauty.web_gift_amounts', 'label' => 'beauty::settings.web_gift_amounts', 'type' => 'string', 'default' => '1000,2000,5000', 'group' => 'beauty'],
        ['key' => 'beauty.web_sell_plans', 'label' => 'beauty::settings.web_sell_plans', 'type' => 'boolean', 'default' => true, 'group' => 'beauty'],
        ['key' => 'beauty.web_wallet_amounts', 'label' => 'beauty::settings.web_wallet_amounts', 'type' => 'string', 'default' => '1000,2000,5000', 'group' => 'beauty'],
        ['key' => 'beauty.web_gift_days', 'label' => 'beauty::settings.web_gift_days', 'type' => 'integer', 'default' => 365, 'group' => 'beauty'],
        // plan row 74 - fill an empty hour: online times within these hours at this percent off (0 = off)
        // plan rows 17/73 - the guest answers the WhatsApp reminder: 1 confirms, 2 cancels (default off)
        ['key' => 'beauty.two_way', 'label' => 'beauty::settings.two_way', 'type' => 'boolean', 'default' => false, 'group' => 'beauty'],
        ['key' => 'beauty.last_minute_percent', 'label' => 'beauty::settings.last_minute_percent', 'type' => 'string', 'default' => '0', 'group' => 'beauty'],
        ['key' => 'beauty.last_minute_hours', 'label' => 'beauty::settings.last_minute_hours', 'type' => 'integer', 'default' => 3, 'group' => 'beauty'],
        ['key' => 'beauty.remind_hours', 'label' => 'beauty::settings.remind_hours', 'type' => 'integer', 'default' => 24, 'group' => 'beauty'],
        // ⭐ সামনের ডেস্ক (abos-64, fe/beauty-foh)
        ['key' => 'beauty.queue_token', 'label' => 'beauty::settings.queue_token', 'type' => 'string', 'default' => '', 'group' => 'beauty', 'super_admin_only' => true],
        ['key' => 'beauty.queue_avg_min', 'label' => 'beauty::settings.queue_avg_min', 'type' => 'integer', 'default' => 20, 'group' => 'beauty'],
        ['key' => 'beauty.queue_chairs', 'label' => 'beauty::settings.queue_chairs', 'type' => 'integer', 'default' => 1, 'group' => 'beauty'],
        // ⭐ সেবা শেষে বিল (abos-64) — সার্ভিস চার্জ সেবার লাইনের ওপর শতাংশে (০ = নেই); কোডটা প্রথম বিলে নিজে বসে
        ['key' => 'beauty.service_charge_percent', 'label' => 'beauty::settings.service_charge_percent', 'type' => 'string', 'default' => '0', 'group' => 'beauty', 'super_admin_only' => true],
        ['key' => 'beauty.service_charge_code', 'label' => 'beauty::settings.service_charge_code', 'type' => 'string', 'default' => '', 'group' => 'beauty', 'super_admin_only' => true],
        // ⭐ ফ্র্যাঞ্চাইজ (Service Mgt, fe/beauty-ops) — দাম বেঁধে দেওয়া আইনে ঝুঁকি (EU 2022/720, প্রতিযোগিতা আইন ২০১২), তাই ডিফল্ট বন্ধ
        ['key' => 'beauty.franchise.cooling_days', 'label' => 'beauty::settings.franchise_cooling_days', 'type' => 'integer', 'default' => 14, 'group' => 'beauty'],
        ['key' => 'beauty.franchise.vat_percent', 'label' => 'beauty::settings.franchise_vat_percent', 'type' => 'string', 'default' => '15', 'group' => 'beauty'],
        ['key' => 'beauty.franchise.wht_percent', 'label' => 'beauty::settings.franchise_wht_percent', 'type' => 'string', 'default' => '10', 'group' => 'beauty'],
        ['key' => 'beauty.franchise.bida_cap_percent', 'label' => 'beauty::settings.franchise_bida_cap_percent', 'type' => 'string', 'default' => '6', 'group' => 'beauty'],
        ['key' => 'beauty.franchise.redemption_percent', 'label' => 'beauty::settings.franchise_redemption_percent', 'type' => 'string', 'default' => '100', 'group' => 'beauty'],
        ['key' => 'beauty.franchise.fixed_price', 'label' => 'beauty::settings.franchise_fixed_price', 'type' => 'boolean', 'default' => false, 'group' => 'beauty'],
        // ⭐ Service Mgt — ফ্রিল্যান্সারের নিষ্পত্তি (মালিক, ১৯ ডিসেম্বর: "কাজের অনুপাতে প্রতিটা কাজের সাথে টাকা"; দিন শেষে নগদে)
        ['key' => 'beauty.freelance_settle', 'label' => 'beauty::settings.freelance_settle', 'type' => 'select', 'options' => ['per_job', 'daily', 'weekly', 'monthly'], 'option_label' => 'beauty::settings.settle.', 'default' => 'monthly', 'group' => 'beauty'],
        // ⭐ B4 গ্রাহক ধরে রাখা — ⛔ সব ডিফল্ট বন্ধ: মালিক চালু না করলে গ্রাহককে কোনো SMS নয়; বিজ্ঞাপন সম্মতি ছাড়া কখনো নয়
        ['key' => 'beauty.retention.review', 'label' => 'beauty::settings.retention_review', 'type' => 'boolean', 'default' => false, 'group' => 'beauty'],
        ['key' => 'beauty.retention.review_hours', 'label' => 'beauty::settings.retention_review_hours', 'type' => 'integer', 'default' => 3, 'group' => 'beauty'],
        ['key' => 'beauty.retention.rebook', 'label' => 'beauty::settings.retention_rebook', 'type' => 'boolean', 'default' => false, 'group' => 'beauty'],
        ['key' => 'beauty.retention.promo_gap_days', 'label' => 'beauty::settings.retention_promo_gap_days', 'type' => 'integer', 'default' => 0, 'group' => 'beauty'],
        ['key' => 'beauty.retention.greet', 'label' => 'beauty::settings.retention_greet', 'type' => 'boolean', 'default' => false, 'group' => 'beauty'],
        // ⭐ অফার (CO, ১৯ ডিসেম্বর ২০২৬) — ⛔ ডিফল্ট বন্ধ; ছাড় = শতাংশ আর/বা কুপন-অফারের কোড (Promotion মডিউল); SMS-সম্মতি ছাড়া নয়
        // ⭐ সদস্যপদের নবায়ন — ⛔ নিজে-চলা SMS ডিফল্ট বন্ধ; grace-এর দিনে পে-লিংক চলে
        ['key' => 'beauty.renewal.on', 'label' => 'beauty::settings.renewal_on', 'type' => 'boolean', 'default' => false, 'group' => 'beauty'],
        ['key' => 'beauty.renewal.days_before', 'label' => 'beauty::settings.renewal_days_before', 'type' => 'integer', 'default' => 7, 'group' => 'beauty'],
        ['key' => 'beauty.renewal.grace_days', 'label' => 'beauty::settings.renewal_grace_days', 'type' => 'integer', 'default' => 7, 'group' => 'beauty'],
        ['key' => 'beauty.offer.greet.on', 'label' => 'beauty::settings.offer_greet_on', 'type' => 'boolean', 'default' => false, 'group' => 'beauty'],
        ['key' => 'beauty.offer.greet.days_before', 'label' => 'beauty::settings.offer_greet_days_before', 'type' => 'integer', 'default' => 3, 'group' => 'beauty'],
        ['key' => 'beauty.offer.greet.coupon', 'label' => 'beauty::settings.offer_coupon', 'type' => 'string', 'default' => '', 'group' => 'beauty'],
        ['key' => 'beauty.offer.greet.valid_days', 'label' => 'beauty::settings.offer_greet_valid_days', 'type' => 'integer', 'default' => 14, 'group' => 'beauty'],
        ['key' => 'beauty.offer.winback.on', 'label' => 'beauty::settings.offer_winback_on', 'type' => 'boolean', 'default' => false, 'group' => 'beauty'],
        ['key' => 'beauty.offer.winback.band', 'label' => 'beauty::settings.offer_winback_band', 'type' => 'integer', 'default' => 90, 'group' => 'beauty'],
        ['key' => 'beauty.offer.winback.coupon', 'label' => 'beauty::settings.offer_coupon', 'type' => 'string', 'default' => '', 'group' => 'beauty'],
        ['key' => 'beauty.offer.winback.valid_days', 'label' => 'beauty::settings.offer_winback_valid_days', 'type' => 'integer', 'default' => 30, 'group' => 'beauty'],
        ['key' => 'beauty.freelance_wht_percent', 'label' => 'beauty::settings.freelance_wht_percent', 'type' => 'string', 'default' => '0', 'group' => 'beauty'],
        // ⓘ নমুনা সালন একবারই বসেছে কি না ([[BeautyDemoSeeder::MARK]]) — কমান্ড লেখে, কেউ হাতে বদলায় না
        // ⓘ বসায় কেবল `beauty:demo` — সেটিংসের পাতায় লেখার ঘর নয় (CO 19 ডিসেম্বর; owned_by: পাতা আঁকে না, পাঠালে স্পষ্ট "না")
        ['key' => 'beauty.demo_seeded_at', 'label' => 'beauty::settings.demo_seeded_at', 'type' => 'string', 'default' => '', 'group' => 'beauty',
            'owned_by' => 'artisan:beauty:demo', 'owned_where' => 'beauty::settings.demo_seeded_where'],
    ],
    // ⓘ নামওয়ালা মাস্টারের নকল-পাহারা ([[EveryMasterNamesItsDuplicateGuardTest]])
    'duplicates' => [
        ['model' => \App\Modules\Beauty\Models\Brand::class, 'name' => ['name_en', 'name_bn']],
        ['model' => \App\Modules\Beauty\Models\ServiceCategory::class, 'name' => ['name_en', 'name_bn']],
        ['model' => \App\Modules\Beauty\Models\Service::class, 'name' => ['name_en', 'name_bn']],
        // ⓘ B1 মাস্টার (abos-64) — কর্মী, দক্ষতা, রিসোর্সের ধরন, রিসোর্স (রিসোর্স শাখার ভেতরে মেলে, [[ResourceController]])
        ['model' => \App\Modules\Beauty\Models\Professional::class, 'name' => ['display_name']],
        ['model' => \App\Modules\Beauty\Models\Skill::class, 'name' => ['name']],
        ['model' => \App\Modules\Beauty\Models\ResourceType::class, 'name' => ['name']],
        ['model' => \App\Modules\Beauty\Models\Resource::class, 'name' => ['name']],
    ],
];
