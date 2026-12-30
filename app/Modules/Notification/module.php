<?php

declare(strict_types=1);
use App\Modules\Notification\Dashboard\NotificationDashboard;
use App\Modules\Notification\Reports\Filters\ChannelFilter;
use App\Modules\Notification\Reports\Filters\ModuleFilter;
use App\Modules\Notification\Reports\Filters\PriorityFilter;
use App\Modules\Notification\Reports\Filters\RecipientFilter;
use App\Modules\Notification\Reports\Filters\StatusFilter;
use App\Modules\Notification\Reports\NotificationReports;
use App\Modules\Notification\Widgets\NoticesSummary;

/**
 * ⭐ বিজ্ঞপ্তি ব্যবস্থাপনা — মালিকের স্পেক, ১০ অক্টোবর ২০২৬ (`docs/cloud-tasks/notification-management-spec-bn.md`)।
 *
 * ── এই মডিউল কী, আর কী নয় ───────────────────────────────────────────
 * খবর পাঠানোর ইঞ্জিন কোরে ([[NotificationService]]) — প্রতিটা মডিউল নিজের ঘটনায় সেটাই ডাকে, আর কোর কোনো মডিউলের নাম
 * জানে না। এই মডিউল সেই ইঞ্জিনের **ব্যবস্থাপনার পর্দাগুলো**: বিজ্ঞপ্তি কেন্দ্র, নিরীক্ষার খাতা, সুইচ — ধাপে ধাপে আরও
 * (মাধ্যম, নিয়ম, টেমপ্লেট, রিপোর্ট)। ⛔ কোনো AI নেই; নিয়ম, সূচি আর শর্ত ছাড়া কিছু নয়। খবর কেবল জানায় — কোনো কাগজ
 * বদলায় না।
 *
 * ⓘ "আমার বিজ্ঞপ্তি" এই মেনুতে নেই: নিজের খবর দেখতে কারও চাবি লাগা উচিত নয়, তাই পাতাটা কোরে (`notifications.index`),
 * প্রতিটা পাতার ঘণ্টা থেকে খোলে।
 */
return [
    'code' => 'notification',
    'name' => ['en' => 'Notifications', 'bn' => 'বিজ্ঞপ্তি'],
    'version' => '1.0.0',
    // ⓘ মেনুতে System-এর নিচে, ক্রম ১৩ — মালিকের কেন্দ্র ১১, ডকুমেন্টস ১২, নোটিফিকেশন ১৩, স্থায়ী সম্পদ ১৪ (fe, ১১ অক্টোবর ২০২৬)
    // ⭐ এক করা মডিউল (মালিক, ২৩ নভেম্বর ২০২৬: "যোগাযোগ = নোটিফিকেশন + বার্তা ও কল"; Odoo Discuss) — বার্তা ভিতরে বসলে নাম "যোগাযোগ"
    'nav' => ['section' => 'system', 'order' => 40, 'merged_label' => 'notification::menu.merged_title'],
    'depends_on' => [],

    // ⭐ ধাপ ৪ — ড্যাশবোর্ড ([[NotificationDashboard]]); চাবি মেনুর ড্যাশবোর্ড সারি থেকে
    'dashboard' => NotificationDashboard::class,

    'menu' => [
        'dashboard' => [
            ['label' => 'notification::dashboard.title', 'icon' => 'dashboard', 'route' => 'module.dashboard',
                'route_params' => ['module' => 'notification'], 'permission' => 'notification.dashboard'],
        ],
        'transactions' => [
            // ⭐ কোম্পানির সব খবর — কে পেলেন, কে পড়লেন (স্পেক §২, §৪)
            ['label' => 'notification::menu.center', 'icon' => 'bell', 'route' => 'notification.center.index', 'permission' => 'notification.center'],
            // ⭐ ধাপ ২ — ডেলিভারির কিউ আর ব্যর্থ-তালিকা
            ['label' => 'notification::menu.queue', 'icon' => 'outbox', 'route' => 'notification.deliveries.queue', 'permission' => 'notification.deliveries'],
            ['label' => 'notification::menu.failed', 'icon' => 'alert-triangle', 'route' => 'notification.deliveries.failed', 'permission' => 'notification.deliveries'],
            // ⭐ ধাপ ৩ — সূচিমতো খবর
            ['label' => 'notification::menu.schedules', 'icon' => 'calendar', 'route' => 'notification.schedules.index', 'permission' => 'notification.schedules'],
            // ⭐ ধাপ ৪ — ওপরে পাঠানো (অনুমোদন ইঞ্জিনের) আর আর্কাইভ
            ['label' => 'notification::menu.escalations', 'icon' => 'alert-triangle', 'route' => 'notification.escalations.index', 'permission' => 'notification.escalations'],
            ['label' => 'notification::menu.archive', 'icon' => 'inbox', 'route' => 'notification.archive.index', 'permission' => 'notification.archive'],
        ],
        'reports' => [
            // ⭐ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): স্পেক §১৭-এর ১৬টা রিপোর্ট মেনুতে নয়, রিপোর্ট সেন্টারে (`center_only`) —
            //   এই এক সারি সেখানে নেয়; রোজের সারসংক্ষেপ, নিরীক্ষা, লগ আর মাধ্যমের স্বাস্থ্য মেনুতেই থাকে
            ['label' => 'notification::menu.all_reports', 'icon' => 'reports', 'route' => 'reports.center', 'route_params' => ['module' => 'notification'], 'permission' => 'notification.reports'],
            // ⭐ কে কখন কোন খবরে কী করলেন (স্পেক §১৩)
            ['label' => 'notification::menu.audit', 'icon' => 'book', 'route' => 'notification.audit.index', 'permission' => 'notification.audit'],
            // ⭐ ধাপ ২ — প্রতিটা চেষ্টা, আর মাধ্যমের স্বাস্থ্য
            ['label' => 'notification::menu.logs', 'icon' => 'list', 'route' => 'notification.deliveries.logs', 'permission' => 'notification.deliveries'],
            ['label' => 'notification::menu.health', 'report_fold' => false, 'icon' => 'check-circle', 'route' => 'notification.deliveries.health', 'permission' => 'notification.deliveries'],
            // ⭐ ধাপ ৪ — স্পেক §১৭-এর ১৭টা রিপোর্ট ([[NotificationReports]])
            ['label' => 'notification::report.menu.summary', 'icon' => 'reports', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'summary'], 'permission' => 'notification.reports'],
            ['center_only' => true, 'label' => 'notification::report.menu.user-wise', 'icon' => 'people', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'user-wise'], 'permission' => 'notification.reports'],
            ['center_only' => true, 'label' => 'notification::report.menu.module-wise', 'icon' => 'grid', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'module-wise'], 'permission' => 'notification.reports'],
            ['center_only' => true, 'label' => 'notification::report.menu.priority-wise', 'icon' => 'star', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'priority-wise'], 'permission' => 'notification.reports'],
            ['center_only' => true, 'label' => 'notification::report.menu.channel-delivery', 'icon' => 'outbox', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'channel-delivery'], 'permission' => 'notification.reports'],
            ['center_only' => true, 'label' => 'notification::report.menu.delivery-status', 'icon' => 'check-circle', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'delivery-status'], 'permission' => 'notification.reports'],
            ['center_only' => true, 'label' => 'notification::report.menu.read-unread', 'icon' => 'eye', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'read-unread'], 'permission' => 'notification.reports'],
            ['center_only' => true, 'label' => 'notification::report.menu.attempt-history', 'icon' => 'list', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'attempt-history'], 'permission' => 'notification.reports'],
            ['center_only' => true, 'label' => 'notification::report.menu.provider-errors', 'icon' => 'alert-triangle', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'provider-errors'], 'permission' => 'notification.reports'],
            ['center_only' => true, 'label' => 'notification::report.menu.retry-dead-letter', 'icon' => 'refresh', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'retry-dead-letter'], 'permission' => 'notification.reports'],
            ['center_only' => true, 'label' => 'notification::report.menu.rule-execution', 'icon' => 'filter', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'rule-execution'], 'permission' => 'notification.reports'],
            ['center_only' => true, 'label' => 'notification::report.menu.template-usage', 'icon' => 'documents', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'template-usage'], 'permission' => 'notification.reports'],
            ['center_only' => true, 'label' => 'notification::report.menu.escalation', 'icon' => 'approval', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'escalation'], 'permission' => 'notification.reports'],
            ['center_only' => true, 'label' => 'notification::report.menu.latency', 'icon' => 'clock', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'latency'], 'permission' => 'notification.reports'],
            ['center_only' => true, 'label' => 'notification::report.menu.channel-availability', 'icon' => 'globe', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'channel-availability'], 'permission' => 'notification.reports'],
            ['center_only' => true, 'label' => 'notification::report.menu.suppression', 'icon' => 'moon', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'suppression'], 'permission' => 'notification.reports'],
            ['center_only' => true, 'label' => 'notification::report.menu.audit', 'icon' => 'book', 'route' => 'notification.report.show',
                'route_params' => ['slug' => 'audit'], 'permission' => 'notification.reports'],
        ],
        'settings' => [
            // ⭐ ধাপ ২ — মাধ্যমের সাজানো আর সংযোগ পরীক্ষা
            ['label' => 'notification::menu.channels', 'icon' => 'settings', 'route' => 'notification.channels.index', 'permission' => 'notification.channels'],
            // ⭐ ধাপ ৩ — নিয়ম, টেমপ্লেট, প্রাপক-দল, নীরব সময় ও সারসংক্ষেপ
            ['label' => 'notification::menu.rules', 'master_list' => true, 'icon' => 'filter', 'route' => 'notification.rules.index', 'permission' => 'notification.rules'],
            ['label' => 'notification::menu.templates', 'master_list' => true, 'icon' => 'documents', 'route' => 'notification.templates.index', 'permission' => 'notification.templates'],
            ['label' => 'notification::menu.groups', 'master_list' => true, 'icon' => 'people', 'route' => 'notification.groups.index', 'permission' => 'notification.recipients'],
            ['label' => 'notification::menu.quiet', 'icon' => 'moon', 'route' => 'notification.quiet.index', 'permission' => 'notification.preferences'],
            // ⭐ পার্টিকে WhatsApp — লেখা (বাংলা/English) আর কে কাকে কী পাঠাল (মালিকের "ok", ১০ নভেম্বর ২০২৬)
            ['label' => 'notification::menu.party_templates', 'master_list' => true, 'icon' => 'documents', 'route' => 'notification.party_templates.index', 'permission' => 'notification.party_templates'],
            ['label' => 'notification::menu.party_messages', 'icon' => 'list', 'route' => 'notification.party_messages.index', 'permission' => 'notification.party_messages'],
            // ⭐ বার্তার পথ — wa.me বোতাম, Meta Cloud API, অফিসের ফোনের সিম; "SMS-এর ফোন" এখন এই পাতার একটা ট্যাব
            //   (ধাপ ৩, মালিকের "ok" ২৩ নভেম্বর ২০২৬, নমুনা HUXqpfhxng8823eEFrvH54 ট্যাব ঘ)
            ['label' => 'notification::party_roads.menu', 'icon' => 'send', 'route' => 'notification.party_roads.index', 'permission' => 'notification.party_roads'],
            // ⭐ নিজে থেকে পাঠানো — বাকির তাগাদা আর টাকা পাওয়ার খবর (ধাপ ৩, নমুনা HUXqpfhxng8823eEFrvH54 ট্যাব ঙ)
            ['label' => 'notification::party_auto.title', 'icon' => 'clock', 'route' => 'notification.party_auto.index', 'permission' => 'notification.party_auto'],
        ],
    ],

    'permissions' => [
        'notification.center',  // বিজ্ঞপ্তি কেন্দ্র দেখা — কোম্পানির খবর, নাগালের শাখার
        'notification.manage',  // কেন্দ্র থেকে আর্কাইভ বা ফেরত
        'notification.audit',   // নিরীক্ষার খাতা দেখা
        'notification.channels',   // মাধ্যম সাজানো, চাবি, সংযোগ পরীক্ষা (ধাপ ২)
        'notification.deliveries', // কিউ, লগ, ব্যর্থ-তালিকা, স্বাস্থ্য দেখা
        'notification.retry',      // হাতে আবার চেষ্টা বা বাতিল
        'notification.rules',      // নিয়ম লেখা ও পরীক্ষা (ধাপ ৩)
        'notification.templates',  // টেমপ্লেট লেখা, পূর্বরূপ, পরীক্ষার পাঠানো
        'notification.templates.publish', // টেমপ্লেট প্রকাশ বা আগের সংস্করণে ফেরা
        'notification.recipients', // প্রাপক-দল
        'notification.schedules',  // সূচিমতো খবর
        'notification.preferences', // কোম্পানির স্বাভাবিক নীরব সময়, কে কী বেছেছেন
        'notification.dashboard',  // ড্যাশবোর্ড (ধাপ ৪)
        'notification.escalations', // অপেক্ষমাণ অনুমোদনের শেষ সময় আর ওপরে পাঠানো
        'notification.archive',    // আর্কাইভ দেখা
        'notification.archive.export', // আর্কাইভ নামানো
        'notification.reports',    // ১৭টা রিপোর্ট দেখা
        'notification.reports.export', // রিপোর্ট CSV/XLSX নামানো
        'notification.party_templates', // পার্টিকে পাঠানোর লেখা (WhatsApp) — বানানো, বদলানো, বন্ধ করা
        'notification.party_messages',  // কে কোন পার্টিকে কোন কাগজ কোন লেখায় পাঠাল — খাতা দেখা
        'notification.sms_gateway',     // অফিসের SMS ফোন বসানো, চাবি, দিনের সীমা, সারি দেখা — কেবল মালিক (কোনো ভূমিকায় নয়)
        'notification.party_roads',     // বার্তার পথ — তিন পথের সুইচ, Meta-র চাবি, সংযোগ পরীক্ষা, খরচ — কেবল মালিক (কোনো ভূমিকায় নয়)
        'notification.party_auto',      // নিজে থেকে পাঠানো — বাকির তাগাদা, টাকা পাওয়ার খবর, বাদ রাখা পার্টি — কেবল মালিক (কোনো ভূমিকায় নয়)
    ],

    'role_templates' => [
        'Notification Watcher' => ['notification.center'],
        'Notification Manager' => ['notification.center', 'notification.manage', 'notification.audit',
            'notification.channels', 'notification.deliveries', 'notification.retry',
            'notification.rules', 'notification.templates', 'notification.templates.publish', 'notification.recipients',
            'notification.schedules', 'notification.preferences',
            'notification.dashboard', 'notification.escalations', 'notification.archive', 'notification.archive.export',
            'notification.reports', 'notification.reports.export'],
        // ⭐ ধাপ ৪ — দেখেন, বিশ্লেষণ করেন, নামান; কিছু বদলান না
        'Notification Analyst' => ['notification.dashboard', 'notification.reports', 'notification.reports.export', 'notification.archive'],
        // ⭐ ধাপ ৩ — লেখেন, প্রকাশ করেন না (প্রকাশ আরেকজন)
        'Notification Writer' => ['notification.rules', 'notification.templates', 'notification.recipients', 'notification.schedules'],
    ],

    'settings' => [
        [
            /*
             * ⛔ ঘণ্টার polling — ডিফল্টে বন্ধ। মালিক চলমান polling ২১ অক্টোবর ২০২৬-এর পরে পর্যন্ত স্থগিত রেখেছেন (cloud task)।
             * ⓘ বন্ধ থাকলে ঘণ্টা পাতা খোলার সময়ের সংখ্যাই দেখায়, আগের মতো।
             */
            'key' => 'notification.bell_polling',
            'label' => 'notification::settings.bell_polling',
            'type' => 'boolean',
            'default' => false,
            'group' => 'bell',
        ],
        [
            // ⓘ কত সেকেন্ড পর পর — ১৫-এর নিচে নয় (সার্ভারেও মিনিটে ৩০ বারের সীমা)
            'key' => 'notification.bell_poll_seconds',
            'label' => 'notification::settings.bell_poll_seconds',
            'type' => 'integer',
            'default' => 60,
            'group' => 'bell',
        ],
        [
            // ⭐ ধাপ ২ — একটা খবর একটা মাধ্যমে সর্বোচ্চ কতবার (১–১০); পেরোলে ব্যর্থ-তালিকা
            'key' => 'notification.max_attempts',
            'label' => 'notification::settings.max_attempts',
            'type' => 'integer',
            'default' => 5,
            'group' => 'delivery',
        ],
        [
            // ⭐ ধাপ ৩ — কোম্পানির স্বাভাবিক নীরব সময় (HH:MM, ঢাকার নয় — কোম্পানির সময় অঞ্চলে); ফাঁকা = নীরব সময় নেই।
            // ⓘ মালিকের প্রশ্ন খোলা: কোন সময়টা স্বাভাবিক হবে — তাই ডিফল্টে ফাঁকা
            'key' => 'notification.quiet_start',
            'label' => 'notification::settings.quiet_start',
            'type' => 'string',
            'default' => '22:00',
            'group' => 'quiet',
        ],
        [
            'key' => 'notification.quiet_end',
            'label' => 'notification::settings.quiet_end',
            'type' => 'string',
            'default' => '08:00',
            'group' => 'quiet',
        ],
        [
            // ⭐ টেমপ্লেট যিনি লিখলেন তিনি নিজে প্রকাশ করেন না — দ্বিতীয় একজন (স্পেক §৯গ "Approval"); একা চালানো কোম্পানিতে বন্ধ করা যায়
            'key' => 'notification.templates_four_eyes',
            'label' => 'notification::settings.templates_four_eyes',
            'type' => 'boolean',
            'default' => true,
            'group' => 'delivery',
        ],
        [
            // ⭐ একজনের কাছে দিনে সর্বোচ্চ কয়টা খবর বাইরের মাধ্যমে (০ = সীমা নেই); জরুরি কখনো আটকায় না — স্পেক §১৪
            'key' => 'notification.daily_limit',
            'label' => 'notification::settings.daily_limit',
            'type' => 'integer',
            'default' => 0,
            'group' => 'delivery',
        ],
        [
            // ⭐ ধাপ ৪ — এত দিনের পুরনো পড়া খবর নিজে আর্কাইভে (০ = কখনো নয়)
            'key' => 'notification.archive_after_days',
            'label' => 'notification::settings.archive_after_days',
            'type' => 'integer',
            'default' => 180,
            'group' => 'retention',
        ],
        [
            // ⓘ এত দিনের পুরনো ডেলিভারির খাতা আর আর্কাইভ মোছা (০ = কিছুই মোছা নয়; বসালে কমপক্ষে ৯০)। মালিকের ডিফল্ট ১ বছর (fe মারফত, ১১ অক্টোবর ২০২৬)
            'key' => 'notification.retention_days',
            'label' => 'notification::settings.retention_days',
            'type' => 'integer',
            'default' => 365,
            'group' => 'retention',
        ],

        // ── ⭐ বার্তার পথ — ধাপ ৩ (মালিকের "ok" ২৩ নভেম্বর ২০২৬, নমুনা HUXqpfhxng8823eEFrvH54 ট্যাব ঘ; [[PartyMessageDispatcher]]) ──
        ['key' => 'notification.party.wame', 'label' => 'notification::party_roads.settings.wame', 'type' => 'boolean', 'default' => true, 'group' => 'party_roads'],
        ['key' => 'notification.party.sms', 'label' => 'notification::party_roads.settings.sms', 'type' => 'boolean', 'default' => true, 'group' => 'party_roads'],
        ['key' => 'notification.party.default_locale', 'label' => 'notification::party_roads.settings.default_locale', 'type' => 'select',
            'options' => ['bn', 'en'], 'option_label' => 'notification::party_roads.order.', 'default' => 'bn', 'group' => 'party_roads'],
        // ⓘ Meta-র প্রতি বার্তার হার — মালিক পরে বসাবেন; ফাঁকা থাকলে খরচের ঘরে কোনো দাম বানানো হয় না
        ['key' => 'notification.party.cloud_rate', 'label' => 'notification::party_roads.settings.cloud_rate', 'type' => 'string', 'default' => '', 'group' => 'party_roads'],

        // ── ⭐ নিজে থেকে পাঠানো — ধাপ ৩ (নমুনা HUXqpfhxng8823eEFrvH54 ট্যাব ঙ; [[PartyAutoSend]]) ──
        ['key' => 'notification.auto.due.enabled', 'label' => 'notification::party_auto.settings.due_enabled', 'type' => 'boolean', 'default' => false, 'group' => 'party_auto'],
        ['key' => 'notification.auto.due.after_days', 'label' => 'notification::party_auto.settings.due_after_days', 'type' => 'integer', 'default' => 7, 'group' => 'party_auto'],
        ['key' => 'notification.auto.due.every_days', 'label' => 'notification::party_auto.settings.due_every_days', 'type' => 'integer', 'default' => 7, 'group' => 'party_auto'],
        ['key' => 'notification.auto.due.min_due', 'label' => 'notification::party_auto.settings.due_min_due', 'type' => 'string', 'default' => '5000', 'group' => 'party_auto'],
        ['key' => 'notification.auto.due.time', 'label' => 'notification::party_auto.settings.due_time', 'type' => 'string', 'default' => '10:00', 'group' => 'party_auto'],
        ['key' => 'notification.auto.due.days', 'label' => 'notification::party_auto.settings.due_days', 'type' => 'string', 'default' => 'sat_thu', 'group' => 'party_auto'],
        ['key' => 'notification.auto.due.template_id', 'label' => 'notification::party_auto.settings.due_template_id', 'type' => 'integer', 'default' => 0, 'group' => 'party_auto'],
        ['key' => 'notification.auto.paid.enabled', 'label' => 'notification::party_auto.settings.paid_enabled', 'type' => 'boolean', 'default' => false, 'group' => 'party_auto'],
        ['key' => 'notification.auto.paid.when', 'label' => 'notification::party_auto.settings.paid_when', 'type' => 'string', 'default' => 'posted', 'group' => 'party_auto'],
        ['key' => 'notification.auto.paid.min_amount', 'label' => 'notification::party_auto.settings.paid_min_amount', 'type' => 'string', 'default' => '0', 'group' => 'party_auto'],
        ['key' => 'notification.auto.paid.template_id', 'label' => 'notification::party_auto.settings.paid_template_id', 'type' => 'integer', 'default' => 0, 'group' => 'party_auto'],
        ['key' => 'notification.auto.paid.with_link', 'label' => 'notification::party_auto.settings.paid_with_link', 'type' => 'boolean', 'default' => true, 'group' => 'party_auto'],
        ['key' => 'notification.auto.quiet', 'label' => 'notification::party_auto.settings.quiet', 'type' => 'boolean', 'default' => true, 'group' => 'party_auto'],
        ['key' => 'notification.auto.once_a_day', 'label' => 'notification::party_auto.settings.once_a_day', 'type' => 'boolean', 'default' => true, 'group' => 'party_auto'],
        ['key' => 'notification.auto.optout', 'label' => 'notification::party_auto.settings.optout', 'type' => 'boolean', 'default' => true, 'group' => 'party_auto'],
        ['key' => 'notification.auto.per_branch', 'label' => 'notification::party_auto.settings.per_branch', 'type' => 'boolean', 'default' => false, 'group' => 'party_auto'],
        ['key' => 'notification.auto.branch_rules', 'label' => 'notification::party_auto.settings.branch_rules', 'type' => 'json', 'default' => null, 'group' => 'party_auto'],
    ],

    // ⭐ ধাপ ৪ — রিপোর্ট আর তার ছাঁকনি
    'report_filters' => [
        'notify_channel_id' => ChannelFilter::class,
        'notify_priority_id' => PriorityFilter::class,
        'notify_status_id' => StatusFilter::class,
        'notify_module_id' => ModuleFilter::class,
        'notify_recipient_id' => RecipientFilter::class,
    ],

    'reports' => [
        NotificationReports::class,
    ],

    // ⓘ নতুন দুই মডেল (NotificationEvent, NotificationAuditLog) কোরের — তাদের অডিট-ছাড় EveryChangeableRowRemembersWhoChangedItTest-এ

    // ⭐ ফোনের হোম-স্ক্রিনে ৭ নোটিশ (a6, ২০ অক্টোবর ২০২৬) — ফোনের সুইচ system_admin-এর, এই মডিউলেরটা ফোনে ডিফল্ট বন্ধ
    'phone_widgets' => [
        NoticesSummary::class,
    ],
];
