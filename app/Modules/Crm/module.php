<?php

declare(strict_types=1);

use App\Modules\Crm\Models\CustomerTier;
use App\Modules\Crm\Models\Mark;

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
 * ⓘ মেনু নেই: প্রতিটা পর্দা আগে নমুনা, তারপর মালিকের OK, তারপর কোড।
 */
return [
    'code' => 'crm',

    'name' => [
        'en' => 'CRM',
        'bn' => 'CRM',
    ],

    'version' => '0.1.0',

    /* ⓘ বিক্রির ভেতরে বসবে; মেনু খালি থাকায় এখন সাইডবারে কিছু আঁকা হয় না। */
    'nav' => ['section' => 'business', 'order' => 53, 'under' => 'sales'],

    'depends_on' => ['customer', 'sales', 'promotion'],

    'menu' => [],

    /* ⭐ লিড একসাথে CSV থেকে — ABOS-এর ইমপোর্টের ইঞ্জিনে (১৭ ডিসেম্বর ২০২৬; [[LeadImporter]]) */
    'imports' => [
        'lead' => \App\Modules\Crm\Imports\LeadImporter::class,
    ],

    'listeners' => [
        /* ⭐ লিড লেখা হলে স্কোর, আর নতুন লিডে নাম না থাকলে বণ্টনের নিয়মে মালিক (C2) */
        \App\Modules\Sales\Events\LeadWritten::class => [\App\Modules\Crm\Listeners\ScoreAndPlaceTheLead::class, \App\Modules\Crm\Listeners\RunLeadWorkflows::class],
    ],

    /* ⓘ অনুমতি আসবে পর্দার সাথে — যাচাই না হওয়া অনুমতি ভূমিকার পর্দায় মিথ্যা টিক হত। */
    'permissions' => [],

    'duplicates' => [
        ['model' => CustomerTier::class, 'name' => ['name_en', 'name_bn']],
        ['model' => Mark::class, 'name' => ['name_en', 'name_bn']],
        ['model' => \App\Modules\Crm\Models\ScoreRule::class, 'name' => ['name_en', 'name_bn']],
    ],

    /* ⓘ C3: প্রতি ১০ মিনিটে সময় পেরোনো টিকিট এক ধাপ উপরে, দেরির সিঁড়ি, আর অপেক্ষার টিকিট কারো হাতে
       ([[TicketDesk::escalate()]], [[SlaWatch]], [[TicketRouting]]) — চালানোর কমান্ড আসবে পর্দার সাথে। */
];
