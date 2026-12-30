<?php

declare(strict_types=1);

use App\Core\Contracts\ConsentRecorder;
use App\Core\Contracts\CustomerConsent;
use App\Core\Contracts\DealStageGate;
use App\Core\Contracts\DealTeams;
use App\Core\Contracts\RecordRules;
use App\Core\Events\ApprovalDecided;
use App\Modules\Crm\Assistant\HotLeadsTool;
use App\Modules\Crm\Assistant\MyDayTool;
use App\Modules\Crm\Assistant\OpenTicketsTool;
use App\Modules\Crm\Assistant\SatisfactionTool;
use App\Modules\Crm\Dashboard\CrmWidgets;
use App\Modules\Crm\Imports\ConsentImporter;
use App\Modules\Crm\Imports\KbArticleImporter;
use App\Modules\Crm\Imports\LeadImporter;
use App\Modules\Crm\Listeners\ApproveTheSignedCampaign;
use App\Modules\Crm\Listeners\EraseTheSignedPersonalData;
use App\Modules\Crm\Listeners\PostTheSignedSocialPost;
use App\Modules\Crm\Listeners\RunLeadWorkflows;
use App\Modules\Crm\Listeners\ScoreAndPlaceTheLead;
use App\Modules\Crm\Models\CustomerTier;
use App\Modules\Crm\Models\CustomObject;
use App\Modules\Crm\Models\Mark;
use App\Modules\Crm\Models\ScoreRule;
use App\Modules\Crm\Models\SiteView;
use App\Modules\Crm\Models\SiteVisitor;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Panels\CrmFacts;
use App\Modules\Crm\Panels\CrmPanels;
use App\Modules\Crm\Services\CrmConsentRecorder;
use App\Modules\Crm\Services\CrmCustomerConsent;
use App\Modules\Crm\Services\CrmExportRules;
use App\Modules\Crm\Services\RecordRuleBook;
use App\Modules\Crm\Services\StageGates;
use App\Modules\Crm\Services\Teams;
use App\Modules\Crm\Widgets\CrmDealsSummary;
use App\Modules\Crm\Widgets\CrmTicketsSummary;
use App\Modules\Sales\Events\LeadWritten;

/**
 * CRM — গ্রাহক সম্পর্ক ব্যবস্থাপনা, ধাপ C1: ভিত, পর্দা ছাড়া (মালিকের OK, ১৬ ডিসেম্বর ২০২৬)।
 *
 * পরিকল্পনা: মালিকের-ফাইল/CRM-ও-ডিজিটাল-কমার্স-পরিকল্পনা-১১-ডিসেম্বর · মিলানো: মালিকের-ফাইল/CRM-মিলানো-১৬-ডিসেম্বর।
 * সূত্র: NEXUS CRM (V845 স্তর ও চিহ্ন, V609 সম্মতি)। নিয়মগুলো এখানে PHP-তে নতুন করে লেখা, কোড কপি করা হয়নি।
 *
 * ⭐ C1-এ যা আছে: এক গ্রাহকের এক টাইমলাইন ([[CustomerTimeline]]), স্তরের সিঁড়ি আর রাতের বসানো ([[TierPlacement]]),
 * চিহ্ন ([[CustomerMarks]]), আর SMS/WhatsApp/মেইল/ফোনে সম্মতির খাতা ([[ConsentRegister]])।
 *
 * ⛔ মালিকের নিয়ম (১২ ডিসেম্বর): একই গ্রাহক প্রতিটা শাখায় আলাদা ID আর আলাদা হিসাব। তাই এখানকার প্রতিটা সারি
 * একটা শাখার একটা গ্রাহক-ID ধরে রাখা হয়। শাখা পেরিয়ে মেলানো বা যোগ করা হয় না, সম্মতিও শাখা ধরে।
 *
 * ⓘ পর্দা: অভিযোগ (১৭ ডিসেম্বর ২০২৬, মালিকের আদেশ CO-র মাধ্যমে); বাকি পর্দা একটার পর একটা।
 */
return [
    'code' => 'crm',

    'name' => [
        'en' => 'CRM',
        'bn' => 'CRM',
    ],

    'version' => '0.1.0',

    /* ⓘ বিক্রির ভেতরে বসবে; মেনু খালি থাকায় এখন সাইডবারে কিছু আঁকা হয় না। */
    // ⭐ নিজের মডিউল — বিক্রয়ের ভেতরে থাকায় খুঁজে পাওয়া যেত না (মালিক, ২১ ডিসেম্বর ২০২৬: "CRM-টাও পাইলাম না"; 8af57593a)।
    // ⓘ জায়গা ব্যবসার ভাগে সবার আগে (৫) — একমাত্র লেখা ক্রম commit ffa61fb45-এর "20 Dec list" (CRM, Customer, Sales, …); ২১ ডিসেম্বরের
    //   কথা কেবল "খুঁজে পাইনি" নিয়ে, জায়গা নিয়ে নয়, তাই ৮af57593a-র "বিক্রয়ের ঠিক পরে" (২৫) কারো লেখা ক্রম নয় (CO, ২২ ডিসেম্বর)
    'nav' => ['section' => 'business', 'order' => 5],

    'depends_on' => ['customer', 'sales', 'promotion', 'master_data', 'inventory'],

    /* ⭐ পর্দা শুরু: অভিযোগ (CO-র মাধ্যমে মালিকের আদেশ, ১৭ ডিসেম্বর ২০২৬ — "কেউ বসে থাকবে না") */
    'menu' => [
        'transactions' => [
            /* ⭐ পঞ্চম ফাঁক ৩১ — আজকের কাজ: এক কর্মীর এক তালিকা */
            ['label' => 'crm::today.title', 'icon' => 'inbox', 'route' => 'crm.today.index',
                'permission' => 'crm.today.view'],
            /* ⭐ C4 — এক ইনবক্স: সব মাধ্যমের কথা এক জায়গায় (১৭ ডিসেম্বর ২০২৬) */
            ['label' => 'crm::inbox.inbox', 'icon' => 'inbox', 'route' => 'crm.inbox.index',
                'permission' => 'crm.inbox.view'],
            ['label' => 'crm::desk.tickets', 'icon' => 'messaging', 'route' => 'crm.ticket.index',
                'permission' => 'crm.ticket.view'],
            ['label' => 'crm::deskset.title', 'icon' => 'help', 'route' => 'crm.desk.setup',
                'permission' => 'crm.desk.manage'],
            ['label' => 'crm::landing.title', 'master_list' => true, 'icon' => 'documents', 'route' => 'crm.landing.index',
                'permission' => 'crm.campaign.view'],
            ['label' => 'crm::object.title', 'master_list' => true, 'icon' => 'documents', 'route' => 'crm.object.index',
                'permission' => 'crm.object.view'],
            ['label' => 'crm::workflow.title', 'icon' => 'reports', 'route' => 'crm.workflow.index',
                'permission' => 'crm.workflow.view'],
            ['label' => 'crm::social.title', 'icon' => 'messaging', 'route' => 'crm.social.index',
                'permission' => 'crm.social.view'],
            ['label' => 'crm::event.title', 'icon' => 'messaging', 'route' => 'crm.event.index',
                'permission' => 'crm.event.view'],
            /* ⭐ দোকান যাচাই — মাঠের জরিপ, কাগজের ফর্মের জায়গায় (২১ ডিসেম্বর ২০২৬) */
            ['label' => 'crm::shop_visit.title', 'icon' => 'people', 'route' => 'crm.shop_visit.index',
                'permission' => 'crm.visit.view_own'],
            /* ⭐ চালু করার সারি — রাজি হওয়া দোকান, পাঁচ ধাপে (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৬ ক) */
            ['label' => 'crm::onboarding.title', 'icon' => 'check-circle', 'route' => 'crm.onboarding.index',
                'permission' => 'crm.visit.view_all'],
            ['label' => 'crm::activity.title', 'icon' => 'inbox', 'route' => 'crm.activity.index',
                'permission' => 'crm.activity.view'],
            ['label' => 'crm::booking.title', 'master_list' => true, 'icon' => 'inbox', 'route' => 'crm.booking.index',
                'permission' => 'crm.booking.view'],
            /* ⭐ জ্ঞানভাণ্ডার — ডেস্কের উত্তর, আর গ্রাহকের সাহায্য পোর্টালে */
            ['label' => 'crm::kb.kb', 'master_list' => true, 'icon' => 'documents', 'route' => 'crm.kb.index',
                'permission' => 'crm.kb.view'],
            /* ⭐ CSAT আর NPS */
            ['label' => 'crm::survey.title', 'icon' => 'reports', 'route' => 'crm.survey.index',
                'permission' => 'crm.survey.view'],
            /* ⭐ গ্রাহকের ব্যক্তিগত তথ্যের অনুরোধ */
            ['label' => 'crm::privacy.title', 'icon' => 'documents', 'route' => 'crm.privacy.index',
                'permission' => 'crm.privacy.manage'],
            /* ⭐ চতুর্থ ফাঁক ৩০ — রপ্তানির খাতা */
            ['label' => 'crm::exports.menu', 'icon' => 'reports', 'route' => 'crm.exports.index',
                'permission' => 'crm.export.log'],
            /* ⭐ চতুর্থ ফাঁক ২৬ — ঘর-স্তরের অনুমতি */
            ['label' => 'crm::fields.menu', 'icon' => 'settings', 'route' => 'crm.fields.index',
                'permission' => 'crm.fields.manage'],
            /* ⭐ চতুর্থ ফাঁক ২৪ — একসাথে অনেকগুলো বদল */
            ['label' => 'crm::bulk.title', 'icon' => 'people', 'route' => 'crm.bulk.index',
                'permission' => 'crm.bulk.change'],
            /* ⭐ লিড বণ্টনের নিয়ম (পঞ্চম ফাঁক ৩৭-এর পর্দা) */
            ['label' => 'crm::assignment.title', 'icon' => 'people', 'route' => 'crm.assignment.index',
                'permission' => 'crm.assignment.manage'],
            /* ⭐ পঞ্চম ফাঁক ৩৯ — হারানো ডিল ফেরানো */
            ['label' => 'crm::winback.title', 'icon' => 'calendar', 'route' => 'crm.winback.index',
                'permission' => 'crm.winback.manage'],
            /* ⭐ পঞ্চম ফাঁক ৩৮ — শেয়ারিং নিয়ম */
            ['label' => 'crm::sharing.title', 'icon' => 'people', 'route' => 'crm.sharing.index',
                'permission' => 'crm.sharing.manage'],
            /* ⭐ পঞ্চম ফাঁক ৩৩ — দোকানের CRM */
            ['label' => 'crm::outlet.title', 'master_list' => true, 'icon' => 'people', 'route' => 'crm.outlet.index',
                'permission' => 'crm.outlet.view'],
            /* ⭐ পঞ্চম ফাঁক ৩২ — আবার কেনার মনে করানো */
            ['label' => 'crm::repurchase.title', 'icon' => 'calendar', 'route' => 'crm.repurchase.index',
                'permission' => 'crm.repurchase.manage'],
            /* ⭐ তৃতীয় ফাঁক ২০ — পার্টনার আর ডিল রেজিস্ট্রেশন */
            ['label' => 'crm::partners.title', 'master_list' => true, 'icon' => 'people', 'route' => 'crm.partners.index',
                'permission' => 'crm.partners.manage'],
            /* ⭐ তৃতীয় ফাঁক ১৯ — রেকর্ডের নিয়ম */
            ['label' => 'crm::rules.title', 'icon' => 'documents', 'route' => 'crm.rules.index',
                'permission' => 'crm.rules.manage'],
            /* ⭐ তৃতীয় ফাঁক ১৮ — ওয়েবসাইটের পাতা-দেখা */
            ['label' => 'crm::visits.title', 'icon' => 'people', 'route' => 'crm.visits.index',
                'permission' => 'crm.visits.view'],
            /* ⭐ তৃতীয় ফাঁক ১৬ — লিড আর সুযোগের হাতবদল */
            ['label' => 'crm::handover.title', 'icon' => 'people', 'route' => 'crm.handover.index',
                'permission' => 'crm.handover.manage'],
            /* ⭐ তৃতীয় ফাঁক ১৫ — ক্রস-সেলের ফাঁকা ঘর */
            ['label' => 'crm::crosssell.title', 'icon' => 'star', 'route' => 'crm.crosssell.index',
                'permission' => 'crm.crosssell.view'],
            /* ⭐ তৃতীয় ফাঁক ১৩ — কাজের লক্ষ্য */
            ['label' => 'crm::goal.title', 'icon' => 'star', 'route' => 'crm.goal.index',
                'permission' => 'crm.goal.view'],
            /* ⭐ তৃতীয় ফাঁক ১১ — গ্রাহক আর লিডের মানুষেরা */
            ['label' => 'crm::contact.title', 'master_list' => true, 'icon' => 'people', 'route' => 'crm.contact.index',
                'permission' => 'crm.contact.view'],
            /* ⭐ দ্বিতীয় ফাঁক ৯ — ভিজিটিং কার্ড থেকে লিড: মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬) — এখন উপরের + বোতামে ([[config/create_menu.php]] 'crm_card') */
            /* ⭐ দ্বিতীয় ফাঁক ৫ — প্লেবুক */
            ['label' => 'crm::playbook.title', 'master_list' => true, 'icon' => 'documents', 'route' => 'crm.playbook.index',
                'permission' => 'crm.playbook.manage'],
            /* ⭐ দ্বিতীয় ফাঁক ৪ — রেকর্ড থেকে পাঠানো মেইল, খোলা/ক্লিক */
            ['label' => 'crm::email.title', 'icon' => 'mail', 'route' => 'crm.email.index',
                'permission' => 'crm.email.send'],
            /* ⭐ দ্বিতীয় ফাঁক ৩ — ওয়েবসাইটের চ্যাট-উইজেট */
            ['label' => 'crm::chat.widgets', 'icon' => 'messaging', 'route' => 'crm.chat.index',
                'permission' => 'crm.chat.manage'],
            /* ⭐ C5 — প্রচারণা, গ্রাহকের ভাগ, ওয়েব-ফর্ম (এক চাবিতে) */
            ['label' => 'crm::campaign.campaigns', 'icon' => 'messaging', 'route' => 'crm.campaign.index',
                'permission' => 'crm.campaign.view'],
            ['label' => 'crm::segment.segments', 'master_list' => true, 'icon' => 'inbox', 'route' => 'crm.segment.index',
                'permission' => 'crm.campaign.view'],
            ['label' => 'crm::webform.forms', 'master_list' => true, 'icon' => 'mail', 'route' => 'crm.webform.index',
                'permission' => 'crm.campaign.view'],
        ],
        /* ⭐ সপ্তম তালিকা ২ — CRM-এর রিপোর্টগুলো রিপোর্ট সেন্টারে ([[ReportCenterController]] 'reports' দল পড়ে) */
        'reports' => [
            // ⭐ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): পূর্বাভাস আর সকালের পাতা মেনুতে থাকে, বাকি রিপোর্ট রিপোর্ট সেন্টারে (`center_only`) — এই এক সারি সেখানে নেয়
            ['label' => 'crm::menu.all_reports', 'icon' => 'reports', 'route' => 'reports.center', 'route_params' => ['module' => 'crm'], 'permission' => 'crm.forecast.view'],
            /* ⭐ C6 — বিক্রির পূর্বাভাস */
            ['label' => 'crm::forecast.forecast', 'icon' => 'reports', 'route' => 'crm.forecast.index',
                'permission' => 'crm.forecast.view'],
            /* ⭐ চতুর্থ ফাঁক ২৯ — সম্ভাব্য দ্বিগুণ */
            ['center_only' => true, 'label' => 'crm::duplicates.menu', 'icon' => 'reports', 'route' => 'crm.duplicates.index',
                'permission' => 'crm.duplicates.view'],
            /* ⭐ চতুর্থ ফাঁক ২৫ — ডেটার মান */
            ['center_only' => true, 'label' => 'crm::quality.title', 'icon' => 'reports', 'route' => 'crm.quality.index',
                'permission' => 'crm.quality.view'],
            /* ⭐ পঞ্চম ফাঁক ৩৫ — মালিকের সকালের পাতা */
            ['label' => 'crm::morning.title', 'icon' => 'reports', 'route' => 'crm.morning.index',
                'permission' => 'crm.morning.view'],
            /* ⭐ পঞ্চম ফাঁক ৩৪ — কোহর্ট */
            ['center_only' => true, 'label' => 'crm::cohort.title', 'icon' => 'reports', 'route' => 'crm.cohort.index',
                'permission' => 'crm.cohort.view'],
            /* ⭐ চতুর্থ ফাঁক ২২ — স্পিড-টু-লিড */
            ['center_only' => true, 'label' => 'crm::speed.title', 'icon' => 'reports', 'route' => 'crm.speed.index',
                'permission' => 'crm.speed.view'],
            /* ⭐ চতুর্থ ফাঁক ২১ — পাইপলাইন পরিদর্শন */
            ['center_only' => true, 'label' => 'crm::pipeline.title', 'icon' => 'reports', 'route' => 'crm.pipeline.inspect',
                'permission' => 'crm.pipeline.inspect'],
            /* ⭐ তৃতীয় ফাঁক ১৭ — আয়ের কিস্তি */
            ['center_only' => true, 'label' => 'crm::revenue.title', 'icon' => 'reports', 'route' => 'crm.revenue.index',
                'permission' => 'crm.revenue.view'],
            /* ⭐ তৃতীয় ফাঁক ১২ — গ্রাহকের স্বাস্থ্য */
            ['center_only' => true, 'label' => 'crm::health.title', 'icon' => 'alert-triangle', 'route' => 'crm.health.index',
                'permission' => 'crm.health.view'],
            /* ⭐ দ্বিতীয় ফাঁক ৬ — নিজের রিপোর্ট */
            ['center_only' => true, 'label' => 'crm::builder.title', 'icon' => 'reports', 'route' => 'crm.builder.index',
                'permission' => 'crm.report.build'],
            /* ⭐ দ্বিতীয় ফাঁক ১ — হার-জিত (সেখান থেকে ধাপের শর্ত) */
            ['center_only' => true, 'label' => 'crm::stage.win_loss', 'icon' => 'reports', 'route' => 'crm.deal_stage.win_loss',
                'permission' => 'crm.win_loss.view'],
            /* ⭐ দ্বিতীয় ফাঁক ২ — আটকে থাকা ডিল */
            ['center_only' => true, 'label' => 'crm::alert.stuck', 'icon' => 'reports', 'route' => 'crm.deal_stage.stuck',
                'permission' => 'crm.win_loss.view'],
            /* ⭐ C7 — জেতা চুক্তির কৃতিত্বের ভাগ */
            ['center_only' => true, 'label' => 'crm::credit.title', 'icon' => 'reports', 'route' => 'crm.credit.index',
                'permission' => 'crm.credit.view'],
        ],
    ],

    /* ⭐ সম্মতির খাতা অন্য মডিউলের জন্য — কমার্সের কার্ট-রিমাইন্ডার CRM-এর "না" মানে ([[CrmCustomerConsent]]) */
    // ⭐ সপ্তম তালিকা ১ — হোমের CRM সংখ্যা ([[CrmWidgets]])
    'widgets' => [
        CrmWidgets::class,
    ],

    // ⭐ সপ্তম তালিকা ৫ — ফোনের হোম-স্ক্রিনে সুযোগ আর অভিযোগ ([[WidgetSummaries]])
    'phone_widgets' => [
        CrmDealsSummary::class,
        CrmTicketsSummary::class,
    ],

    'bindings' => [
        CustomerConsent::class => CrmCustomerConsent::class,
        /* ⭐ দ্বিতীয় ফাঁক ১ — সুযোগের ধাপের শর্ত আর ধাপ বদলের খাতা ([[StageGates]]) */
        DealStageGate::class => StageGates::class,
        /* ⭐ দ্বিতীয় ফাঁক ১০ — সুযোগ আর গ্রাহকের দল ([[Teams]]) */
        DealTeams::class => Teams::class,
        /* ⭐ তৃতীয় ফাঁক ১৯ — লিড আর গ্রাহকের রেকর্ডের নিজের নিয়ম ([[RecordRuleBook]]) */
        RecordRules::class => RecordRuleBook::class,
        /* ⭐ দোকানের চেকআউট/অ্যাকাউন্টে ক্রেতার হ্যাঁ/না একই খাতায় ([[CrmConsentRecorder]], কমার্স D6) */
        ConsentRecorder::class => CrmConsentRecorder::class,
    ],

    /* ⭐ চতুর্থ ফাঁক ৩০ — CRM-এর তালিকা নামাতে আলাদা চাবি আর সারির সীমা ([[CrmExportRules]]); bindings-এ নয়, [[ExportRuleBook]]-এ পাশাপাশি */
    'export_rules' => [
        CrmExportRules::class,
    ],

    /*
     * ⭐ ভূমিকার ছাঁচে CRM-এর চাবি — আজকের কাজ (পঞ্চম ফাঁক ৩১; abos-64-এর পর্যালোচনা, ১৮ ডিসেম্বর ২০২৬)। ছাঁচ নাম ধরে সব মডিউলের
     *   সাথে জোড়া লাগে; এখানে কেবল নিজের দিন দেখা আর কাজ দেখা — দলের দিন বাছা (crm.activity.manage) মালিক হাতে দেন।
     */
    'role_templates' => [
        'Manager' => ['crm.today.view', 'crm.activity.view', 'crm.outlet.view', 'crm.cohort.view', 'crm.visit.create', 'crm.visit.view_own', 'crm.visit.view_all', 'crm.visit.edit_after_lock'],
        'Field Sales' => ['crm.today.view', 'crm.activity.view', 'crm.visit.create', 'crm.visit.view_own'],
    ],

    /* ⭐ লিড একসাথে CSV থেকে — ABOS-এর ইমপোর্টের ইঞ্জিনে (১৭ ডিসেম্বর ২০২৬; [[LeadImporter]]) */
    'imports' => [
        'lead' => LeadImporter::class,
        /* ⭐ পুরনো ব্যবস্থার সম্মতি (শাখা ধরে) আর জ্ঞানভাণ্ডারের লেখা (খসড়া হয়ে) — ১৮ ডিসেম্বর ২০২৬ */
        'crm_consent' => ConsentImporter::class,
        'crm_kb' => KbArticleImporter::class,
    ],

    /* ⭐ কোপাইলটের দরজা — CRM-এর প্রশ্ন, কেবল পড়ার, প্রতিটা নিজের চাবি আর দেয়ালের পেছনে ([[ToolRegistry]]; ১৯ ডিসেম্বর ২০২৬) */
    'assistant_tools' => [
        MyDayTool::class,
        HotLeadsTool::class,
        OpenTicketsTool::class,
        SatisfactionTool::class,
    ],

    'listeners' => [
        /* ⭐ লিড লেখা হলে স্কোর, আর নতুন লিডে নাম না থাকলে বণ্টনের নিয়মে মালিক (C2) */
        LeadWritten::class => [ScoreAndPlaceTheLead::class, RunLeadWorkflows::class],
        /* ⭐ প্রচারণার শেষ সই পড়লে অনুমোদিত, "না" হলে খসড়ায় ([[ApproveTheSignedCampaign]]) */
        ApprovalDecided::class => [ApproveTheSignedCampaign::class, EraseTheSignedPersonalData::class, PostTheSignedSocialPost::class],
    ],

    /* ⭐ অনুমোদনের ছক — Approval Centre-এর পর্দায় কাজটা দেখায়; কোম্পানি ছক না বসালে জমা দেওয়াই অনুমোদন ([[Campaigns::submit()]]) */
    'approvals' => [
        'campaign' => 'crm::campaign.approval_action',
        'data_erase' => 'crm::privacy.approval_action',
        'social_post' => 'crm::social.approval_action',
    ],

    /* ⓘ CRM-এর তিন অনুমোদনের কোনোটাই খাতায় টাকা নড়ায় না (ক্যাম্পেইন পাঠানো, তথ্য মোছা, সামাজিক পোস্ট) — দেখে বলা, ভুলে নয় ([[BulkApproval::movesMoney()]]) */
    'moves_money' => [],

    /* ⓘ অনুমতি আসবে পর্দার সাথে — যাচাই না হওয়া অনুমতি ভূমিকার পর্দায় মিথ্যা টিক হত। */
    /* ⓘ অডিট নেই, ইচ্ছাকৃত — দুই জায়গায়: এখানে আর EveryChangeableRowRemembersWhoChangedItTest::EXEMPT-এ */
    /*
     * ⭐ CRM-এর সেটিং — ঘোষণা ছাড়া SettingsService::set() চাবি নেয় না (চতুর্থ ফাঁক ২৬)।
     * ⓘ কলের রেকর্ডের দুটো চাবি আগে কেবল পড়া হত, ঘোষণা ছিল না — "আমার দিন"-এর রেকর্ড-নিয়ম সংরক্ষণ তাই ভাঙত; এখন ঘোষিত।
     * ⓘ সবগুলো নিজের পর্দায় বদলায় (`owned_by`) — সেটিংসের পাতা আঁকে না।
     */
    'settings' => [
        ['key' => 'crm.fields.guard', 'label' => 'crm::fields.setting', 'type' => 'boolean', 'default' => false,
            'group' => 'general', 'owned_by' => 'crm.fields.index', 'owned_where' => 'crm::fields.owned_where'],
        ['key' => 'crm.call.recording', 'label' => 'crm::fields.recording', 'type' => 'boolean', 'default' => false,
            'group' => 'general', 'owned_by' => 'crm.activity.index', 'owned_where' => 'crm::fields.recording_where'],
        ['key' => 'crm.call.recording_days', 'label' => 'crm::fields.recording_days', 'type' => 'integer', 'default' => 90,
            'group' => 'general', 'owned_by' => 'crm.activity.index', 'owned_where' => 'crm::fields.recording_where'],
        /* ⭐ পঞ্চম ফাঁক ৩৩ — দোকানের CRM-এর তিন নিয়ম ([[OutletBoard::SETTINGS]]) */
        ['key' => 'crm.outlet.quiet_days', 'label' => 'crm::outlet.knobs.quiet_days', 'type' => 'integer', 'default' => 30,
            'group' => 'general', 'owned_by' => 'crm.outlet.index', 'owned_where' => 'crm::outlet.setting_where'],
        ['key' => 'crm.outlet.gap_days', 'label' => 'crm::outlet.knobs.gap_days', 'type' => 'integer', 'default' => 90,
            'group' => 'general', 'owned_by' => 'crm.outlet.index', 'owned_where' => 'crm::outlet.setting_where'],
        ['key' => 'crm.outlet.gap_pct', 'label' => 'crm::outlet.knobs.gap_pct', 'type' => 'integer', 'default' => 50,
            'group' => 'general', 'owned_by' => 'crm.outlet.index', 'owned_where' => 'crm::outlet.setting_where'],
        // whether the sample CRM is in ([[CrmDemoSeeder::MARK]]) - only `crm:demo` writes it, never a box on the settings page
        ['key' => 'crm.demo_seeded_at', 'label' => 'crm::fields.demo_seeded_at', 'type' => 'string', 'default' => '',
            'group' => 'general', 'owned_by' => 'artisan:crm:demo', 'owned_where' => 'crm::fields.demo_seeded_where'],
        /* ⭐ দোকান যাচাই — কোন প্লেবুকের প্রশ্ন, কত মিটারে "আগে এসেছি", কাগজ কত দিন পরে তোলা চলে, GPS কত মিটারে দুর্বল */
        ['key' => 'crm.visit_playbook_id', 'label' => 'crm::shop_visit.set_playbook', 'type' => 'integer', 'default' => 0, 'group' => 'general'],
        ['key' => 'crm.visit_near_m', 'label' => 'crm::shop_visit.set_near_m', 'type' => 'integer', 'default' => 50, 'group' => 'general'],
        ['key' => 'crm.visit_paper_days', 'label' => 'crm::shop_visit.set_paper_days', 'type' => 'integer', 'default' => 14, 'group' => 'general'],
        ['key' => 'crm.visit_gps_warn_m', 'label' => 'crm::shop_visit.set_gps_warn_m', 'type' => 'integer', 'default' => 100, 'group' => 'general'],
        // ⭐ যাচাইকারীর লক্ষ্য (পরিকল্পনা ৮) — দিনে কত যাচাই, সপ্তাহে কত গরম দোকান; ০ = লক্ষ্য নেই
        ['key' => 'crm.visit_target_day', 'label' => 'crm::shop_visit.set_target_day', 'type' => 'integer', 'default' => 0, 'group' => 'general'],
        ['key' => 'crm.visit_target_week_hot', 'label' => 'crm::shop_visit.set_target_week_hot', 'type' => 'integer', 'default' => 0, 'group' => 'general'],
        ['key' => 'crm.visit_edit_hours', 'label' => 'crm::shop_visit.set_edit_hours', 'type' => 'integer', 'default' => 24, 'group' => 'general'],
        // ⭐ চালু করার সারিতে কত দিন একই ধাপে থাকলে লাল (মালিক, ২২ ডিসেম্বর ২০২৬)
        ['key' => 'crm.onboarding_stuck_days', 'label' => 'crm::onboarding.set_stuck_days', 'type' => 'integer', 'default' => 3, 'group' => 'general'],
        ['key' => 'crm.visit_hot_from', 'label' => 'crm::shop_visit.set_hot_from', 'type' => 'integer', 'default' => 70, 'group' => 'general'],
        ['key' => 'crm.visit_warm_from', 'label' => 'crm::shop_visit.set_warm_from', 'type' => 'integer', 'default' => 40, 'group' => 'general'],
    ],

    'audit_exempt' => [
        SiteVisitor::class => 'a consenting website visitor — personal data; forget and the 180-day purge must truly erase, so no audit shadow',
        SiteView::class => 'one page view of a visitor — append-only, never changes; personal data, erased for real',
    ],

    // ⭐ দোকান যাচাইয়ের নিজের নম্বর (DJ-…) — ঘোষিত থাকলে পুরনো কোম্পানিতেও সিরিজ নিজে বসে ([[NumberSeriesProvisioner::knows()]])
    'doc_types' => [
        'DJ' => 'crm::shop_visit.doc',
    ],

    'permissions' => [
        /* গ্রাহকের পাতায় ৩৬০° টাইমলাইন — বিলের টাকাও দেখায়, তাই আলাদা চাবি */
        'crm.timeline.view',
        /* অভিযোগ: দেখা-লেখা-উত্তর; কারো হাতে দেওয়া আলাদা চাবিতে */
        'crm.ticket.view',
        'crm.ticket.manage',
        /* ডেস্কের সাজ: কে ধরেন, দক্ষতা, ভার, দলনেতা, দেরির ঘণ্টা — দেখা আর বদল এক চাবিতে */
        'crm.desk.manage',
        /* আমার দিন: নিজের কাজ আর কলের খাতা; দলের যে কারো দিন আর কারো নামে কাজ আলাদা চাবিতে */
        'crm.activity.view',
        'crm.activity.manage',
        /* ইভেন্ট: দেখা আর দরজায় কোড; বানানো, বন্ধ, না-আসা লেখা আলাদা চাবিতে */
        /* ফেসবুক পেজের পোস্ট: দেখা; লেখা-জমা-বাতিল আলাদা চাবিতে; পেজের টোকেন জোড়া আরেক চাবিতে (পোস্টের অনুমোদন সইয়ে) */
        /* নিয়ম: দেখা আর চলার খাতা; বানানো, বদল, চালু/বন্ধ আলাদা চাবিতে */
        /* নিজের ধরনের রেকর্ড: নিজের দায়িত্বেরটা দেখা; সবারটা, লেখা-বদল, আর ধরন-ঘর বানানো আলাদা চাবিতে */
        'crm.object.view',
        'crm.object.all',
        'crm.object.write',
        'crm.object.design',
        'crm.workflow.view',
        'crm.workflow.manage',
        /* নিয়মে SMS-এর কাজ রাখা — আলাদা চাবিতে, কারণ নিয়ম নিজে নিজে গ্রাহককে লেখে */
        'crm.workflow.sms',
        /* পুরনো ব্যবস্থার সম্মতি ফাইল থেকে আনা */
        'crm.consent.import',
        'crm.social.view',
        'crm.social.manage',
        'crm.social.connect',
        'crm.event.view',
        'crm.event.manage',
        /* বুকিং লিংক: নিজের লিংক আর সাক্ষাৎ; সবার আর অন্যের নামে লিংক আলাদা চাবিতে */
        'crm.booking.view',
        'crm.booking.manage',
        /* সেবা-চুক্তির CRM শর্ত: ঘণ্টা, অভিযোগের সীমা, CRM-এ কে দেখেন */
        'crm.contract.manage',
        /* ইনবক্স: দেখা; উত্তর-নোট-দায়িত্ব-অবস্থা-অভিযোগ খোলা আর তৈরি উত্তর আলাদা চাবিতে */
        'crm.inbox.view',
        'crm.inbox.manage',
        /* পূর্বাভাস: নিজের সারি ও অনুমান; সবার সারি, অন্যের বদল, তালা, ধাপের শ্রেণি আলাদা চাবিতে */
        'crm.forecast.view',
        'crm.forecast.manage',
        'crm.win_loss.view',
        'crm.stage_rule.manage',
        'crm.chat.manage',
        'crm.email.send',
        'crm.email_template.manage',
        'crm.playbook.manage',
        'crm.playbook.use',
        'crm.report.build',
        'crm.doc.share',
        'crm.card.scan',
        'crm.team.manage',
        'crm.contact.view',
        'crm.contact.manage',
        'crm.health.view',
        'crm.goal.view',
        'crm.goal.manage',
        'crm.crosssell.view',
        'crm.handover.manage',
        'crm.revenue.view',
        'crm.revenue.manage',
        'crm.visits.view',
        'crm.rules.manage',
        'crm.partners.manage',
        'crm.pipeline.inspect',
        'crm.speed.view',
        'crm.today.view',
        'crm.repurchase.manage',
        'crm.outlet.view',
        'crm.outlet.manage',
        'crm.cohort.view',
        'crm.morning.view',
        'crm.sharing.manage',
        'crm.assignment.manage',
        'crm.winback.manage',
        'crm.bulk.change',
        'crm.quality.view',
        /* ⭐ চতুর্থ ফাঁক ২৬ — ঘর-স্তরের অনুমতি: পাহারা চালু থাকলে ফোন/ইমেইল আর টাকার অঙ্ক দেখতে; পাহারা চালু-বন্ধ */
        'crm.fields.contact',
        'crm.fields.value',
        'crm.fields.manage',
        /* ⭐ চতুর্থ ফাঁক ২৯ — সম্ভাব্য দ্বিগুণের রিপোর্ট; "এরা আলাদা" বলা */
        'crm.duplicates.view',
        'crm.duplicates.manage',
        /* ⭐ চতুর্থ ফাঁক ৩০ — CRM-এর তালিকা নামানো (সাধারণ চাবির ওপরে) আর তার খাতা দেখা */
        'crm.export',
        'crm.export.log',
        /* প্রচারণা: দেখা; নতুন-জমা-বাতিল-পাঠানো, ভাগ আর ওয়েব-ফর্ম আলাদা চাবিতে (অনুমোদন সইয়ে, চাবিতে নয়) */
        'crm.campaign.view',
        'crm.campaign.manage',
        /* কোটেশনে গ্রাহকের অনলাইন উত্তরের লিংক বানানো, পাঠানো, বন্ধ করা */
        'crm.quote.share',
        /* কৃতিত্বের ভাগ: নিজের সারি; সবার আর "কারো নামে নয়" আলাদা চাবিতে */
        'crm.credit.view',
        'crm.credit.manage',
        /* জ্ঞানভাণ্ডার: প্রকাশিত পড়া; লেখা, বদল, প্রকাশ, অবসর আলাদা চাবিতে */
        'crm.kb.view',
        'crm.kb.manage',
        /* সন্তুষ্টি: ফল দেখা; জরিপের নিয়ম আলাদা চাবিতে */
        'crm.survey.view',
        'crm.survey.manage',
        /* গ্রাহকের ব্যক্তিগত তথ্য: রপ্তানি আর মোছার অনুরোধ (মোছা সইয়ে) */
        'crm.privacy.manage',
        /* দোকান যাচাই: ফর্ম পূরণ আর নিজের যাচাই দেখা; সবার যাচাই দেখা আলাদা চাবিতে */
        'crm.visit.create',
        'crm.visit.view_own',
        'crm.visit.view_all',
        /* দোকান যাচাই: যাচাইকারীর নিজের সময় পেরোনোর পরে বদলানো — ম্যানেজার */
        'crm.visit.edit_after_lock',
    ],

    /* ⓘ অভিযোগের নম্বর যেকোনো তালিকা থেকে খোলে, আর কোম্পানি নিজের ঘর যোগ করতে পারে ([[CustomFieldService]]) */
    'drill_sources' => [
        'crm_ticket' => Ticket::class,
    ],

    'custom_fields' => ['crm_ticket'],

    /* ⭐ গ্রাহকের পাতায় চালু সেবা-চুক্তি আর খোলা অভিযোগ — গ্রাহক মডিউলের ফাইলে হাত না দিয়ে ([[CrmFacts]]) */
    'facts' => [
        CrmFacts::class,
    ],

    /* ⭐ লিডের পাতায় স্কোর আর একই লিড — বিক্রির পাতা CRM-এর নাম জানে না ([[CrmPanels]], [[PanelRegistry]]) */
    'panels' => [
        CrmPanels::class,
    ],

    'duplicates' => [
        ['model' => CustomerTier::class, 'name' => ['name_en', 'name_bn']],
        ['model' => Mark::class, 'name' => ['name_en', 'name_bn']],
        ['model' => ScoreRule::class, 'name' => ['name_en', 'name_bn']],
        // ⓘ কোম্পানির নিজের রেকর্ডের ধরন — একই নামে দুটো হলে মেনু আর রিপোর্টে কোনটা কোনটা বোঝা যেত না
        ['model' => CustomObject::class, 'name' => ['name_en', 'name_bn']],
    ],

    /* ⓘ C3: প্রতি ১০ মিনিটে সময় পেরোনো টিকিট এক ধাপ উপরে, দেরির সিঁড়ি, আর অপেক্ষার টিকিট কারো হাতে
       ([[TicketDesk::escalate()]], [[SlaWatch]], [[TicketRouting]]) — SlaWatch আর TicketRouting এখন পাঁচ মিনিটের
       crm:clock-এ ([[CrmClock]]); escalate এখনো ঘড়িতে নয়। ডেস্ক সাজানো: crm.desk.setup ([[DeskSetupController]])। */
];
