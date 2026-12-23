<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * যে তালিকার শেষ নেই, তার পাতাও শেষ হয় না।
 *
 * ── ⛔ নিরীক্ষার ফলাফল, ১২ সেপ্টেম্বর ২০২৬ ────────────────────────────
 * *"৩৪টি তালিকায় পেজিনেশন নেই"* — আর কার্যক্ষমতার নম্বর ৭.০।
 *
 * ⭐ সংখ্যাটা সত্যি ছিল, কিন্তু **ঝুঁকিটা নয়**। ১৭ সেপ্টেম্বর একটা একটা
 * করে খুলে দেখা গেছে: বেশিরভাগ তালিকারই স্বাভাবিক সীমা আছে — কোম্পানির
 * সংখ্যা, ভূমিকার সংখ্যা, আজকের শিফট, চলতি মাসের লক্ষ্য। ⓘ ওগুলোয় পাতা
 * ভাগ করা মানে পাঁচ সারির তালিকায় "১–৫ / ৫" লিখে রাখা — কাজ বাড়ে, লাভ নেই।
 *
 * ⛔ সত্যিকারের ঝুঁকি পাওয়া গেছে **একটাই** ([[BankFacilityController]]):
 * ব্যাংক-সুবিধা জমতেই থাকে, কারণ প্রতিটা নবায়ন একটা নতুন সারি আর
 * পুরনোগুলো ইতিহাস হিসেবে থেকে যায়। ⓘ ওটায় পাতা ভাগ বসেছে।
 *
 * ── ⭐ তাহলে এই ফাইলটা কেন ────────────────────────────────────────────
 * কারণ *"আমি দেখেছি, ঠিক আছে"* কোনো প্রমাণ নয় — ওটা একটা স্মৃতি, আর
 * স্মৃতি কমিটের সাথে থাকে না। ⚠️ ছয় মাস পর কেউ আবার নিরীক্ষা করে একই
 * ২৮টা পাবেন, আর আবার একই দিন খরচ করবেন।
 *
 * ⛔ আরও খারাপ: আগামীকাল কেউ একটা **নতুন** তালিকা বসাবেন যেটা সত্যিই
 * বাড়ে, আর সেটা এই ২৮-এর ভিড়ে মিশে যাবে। ⓘ ভিড়ের ভিতরে একটা সত্যিকারের
 * বিপদ লুকানো সবচেয়ে সহজ।
 *
 * ⭐ তাই নিয়মটা এখন যন্ত্রের হাতে: **পাতা ভাগ করো, নয়তো কারণ লেখো।**
 * তৃতীয় কোনো পথ নেই।
 */
final class TheListThatGrowsForeverAndThePageThatNeverEndsTest extends TestCase
{
    /**
     * যে তালিকাগুলো ইচ্ছাকৃতভাবে পুরোটা দেখায় — আর কেন।
     *
     * ⚠️ এখানে নাম বসানোর আগে **একবার ভাবুন**: তালিকাটার কি সত্যিই একটা
     * সীমা আছে, নাকি আজ ছোট বলে ছোট মনে হচ্ছে? ⛔ "আজ মাত্র ২০টা সারি"
     * কোনো কারণ নয়; "একটা কোম্পানিতে গুদাম দশটার বেশি হয় না" কারণ।
     *
     * @var array<class-string, string>
     */
    private const WHOLE_ON_PURPOSE = [
        // ── রেস্টুরেন্ট (ক্রয়ের রেস্টুরেন্ট ভাগ আর কাউন্টার, মালিক ২২ ডিসেম্বর ২০২৬) ──────────
        'App\Modules\Restaurant\Http\Controllers\CounterController' => 'কাউন্টারের কাজের পর্দা, তালিকা নয়: এক শাখার চালু টেবিল (মেঝেতে যতগুলো আছে), বসা অর্ডারের মেনু-কার্ড, আর শেষ ৩০টা খোলা অর্ডার (limit) — টেবিলের সংখ্যা মেঝের মাপে বাঁধা।',
        'App\Modules\Restaurant\Http\Controllers\MarketListController' => 'হিসাব, তালিকা নয়: আগামী ১–১৪ দিনের বাজার — মেনুর প্রতিটা কাঁচামাল একবার করে (গত ১–৬০ দিনের বিক্রি থেকে); সারি কাঁচামালের সংখ্যায় বাঁধা, দিন গেলে বাড়ে না।',
        // ── সীমাটা হিসাববর্ষের, তাই বছরে বারোটার বেশি বাড়ে না ──────────
        'App\Modules\Accounts\Http\Controllers\PeriodLockController' => 'হিসাববর্ষের মাসগুলো — বছরে বারোটা।',
        'App\Modules\Accounts\Http\Controllers\YearEndController' => 'কেবল চলতি বছর, একটাই।',

        // ⓘ ১৮ নভেম্বর ২০২৬ (জমার ধাপ গ; Mac run of 0de6763e9) — ব্যাংকের সাথে মেলানোর টেবিল
        // ⓘ ১২ ডিসেম্বর ২০২৬ (r156b Core) — একই বোর্ড Architecture-এর EveryListScreenPaginatesTest-এ 'sales_intel.board.index' নামে, একই কারণে (coordinator's delegated OK)
        'App\Modules\SalesIntel\Http\Controllers\DepotBoardController' => 'বাঁধা — ডিপো ও SR-এর মাসের চিত্র (SI নমুনা v6 পর্দা ২৮): ডিপোর সারি ডিপো × পথের যোগফল (groupBy, ডিপোর সংখ্যায় বাড়ে, এন্ট্রিতে নয়), সেরা SR limit(10), অপেক্ষার ঘর একটা count; ⚠️ পাতা ভাগ করলে ভাগের % আর মোট মিলত না।',
        'App\Modules\Sales\Http\Controllers\DepositMatchController' => 'মেলানোর কাজের টেবিল — কেবল এখনো না-মেলা জমার খবর আর ব্যাংক-বিবরণীর না-মেলা সারি, প্রতিটা সবচেয়ে পুরনো ২০০টা (limit 200); মিললেই সরে যায়, জমে না। পাতায় ভাঙলে একটা খবর আর তার ব্যাংকের সারি আলাদা পাতায় পড়ত, মেলানোই যেত না।',

        // ⓘ ১৪ নভেম্বর ২০২৬ (fe, রিলিজ 1.2.0; Mac run of b09c322b1) — মাঠকর্মীর গাছ
        'App\Modules\Customer\Http\Controllers\FieldForceController' => 'মাঠকর্মীর গাছ — কে কার অধীনে; গাছ পাতায় ভাঙলে উপরওয়ালা এক পাতায় আর তার লোক আরেক পাতায় পড়ত। সারি কোম্পানির বিক্রয়ের লোক — কর্মী নিয়োগে বাড়ে, লেনদেনে নয়।',

        // ⓘ ১৯ অক্টোবর ২০২৬ (a5) — খাতার পাতা ভাগ এখন [[AccountLedger::page()]]-এ, তাই কন্ট্রোলারে আর `paginate(` নেই
        'App\Modules\Accounts\Http\Controllers\ChartOfAccountsController' => 'হিসাবের ছক গাছ আকারে — দল আর তার সন্তান একসাথে না দেখালে গাছটাই ভাঙে, আর দলের জের সন্তানদের যোগ; খাত বাড়ে ব্যবসার ধরনে, লেনদেনে নয়। খাতের খাতা নিজে ৫০-এ ভাগ (AccountLedger::page())।',
        'App\Modules\Approval\Http\Controllers\ApprovalDelegationApiController' => 'বাঁধা — এই মানুষটার দেওয়া সর্বশেষ ১০০টা ভার (limit 100), আর তাঁর হাতে এখন চালু ভারগুলো (মেয়াদ ফুরোলেই সরে, জমে না); সাথে বাছাইয়ের জন্য কোম্পানির কর্মীরা (কর্মীসংখ্যায় বাঁধা)। EveryListScreenPaginatesTest-এর একই ঘোষণা।',

        // ⓘ বিজ্ঞপ্তির মাধ্যম কোডে নিবন্ধিত — নতুন মাধ্যম কেবল কোড লিখে আসে (১২ অক্টোবর ২০২৬, বিজ্ঞপ্তি মডিউল)
        'App\Modules\Notification\Http\Controllers\NotificationChannelController' => 'কোডে নিবন্ধিত মাধ্যমগুলো (ইমেইল, এসএমএস, পুশ, অ্যাপ) — সারি নয়, তালিকা কোডের সাথে বাঁধা।',
        // ⓘ ২৩ নভেম্বর ২০২৬ (1.3.10) — বার্তার পাতা
        // ⓘ ২৮ নভেম্বর ২০২৬ (মালিকের সিদ্ধান্ত ১-খ, ছাদ ৫৭২ → ৫৭৩ তাঁর ok-এ) — মেইল: ঠিকানা আর টেমপ্লেট আসলেই পাতা ভাগ করে; কেবল এটা ছাড়
        'App\Modules\Mail\Http\Controllers\MailController' => 'পাতাটা নিজে কোনো তালিকা আনে না — কেবল মেনু আর দুইটা চাবি; চিঠি আসে messages() দরজা থেকে, সার্ভারেই পাতা ভাগ (ImapMailServer::list, page × per)।',
        'App\Modules\Messaging\Http\Controllers\MessengerPageController' => 'পাতাটা নিজে কোনো তালিকা আনে না — কথোপকথন আসে বার্তার দরজা থেকে, একবারে ৫০টা (MessengerService::LIST_PAGE), বার্তা ১০০/২০০-তে বাঁধা; unread() কেবল একটা বাজতে থাকা কল (first())।',

        // ── প্রতিষ্ঠানের নিজের সাজানো, আর সাজানো জিনিস গোনা যায় ────────
        'App\Modules\MasterData\Http\Controllers\NumberSeriesController' => 'প্রতি কাগজের ধরনে একটা সিরিজ — সংখ্যাটা ধরনের সংখ্যায় বাঁধা।',
        'App\Modules\SystemAdmin\Http\Controllers\RoleController' => 'ভূমিকা হাতে বানানো হয় — ডজনখানেক।',
        'App\Modules\Backup\Http\Controllers\DestinationController' => 'ব্যাকআপের গন্তব্য দুই-তিনটা; বেশি হলে সেটাই ভুল।',

        // ── ফাইল বা কাগজের সংখ্যা যেখানে নীতিই বেঁধে দেয় ────────────────
        'App\Modules\Backup\Http\Controllers\BackupController' => 'রাখার মেয়াদ (keep_days) নিজেই সীমা — পুরনোগুলো মুছে যায়।',
        'App\Modules\SystemAdmin\Http\Controllers\ImportController' => 'ইমপোর্ট করা যায় এমন ধরনের তালিকা — কোডে লেখা।',

        /*
         * ── ⭐ তারিখ বা অবস্থাই যেখানে সীমা ─────────────────────────────
         *
         * ⓘ এই দলটার তালিকা কাল বড় হয় না, কারণ কালকের প্রশ্নটাই আলাদা:
         * "আজকের শিফট", "এখনো বসানো হয়নি এমন মাল", "চলতি মাসের লক্ষ্য"।
         * ⚠️ সারি জমে ডাটাবেজে, কিন্তু **পর্দায় নয়**।
         */
        'App\Modules\Sales\Http\Controllers\ShiftController' => 'আজকের শিফট — তারিখেই বাঁধা।',
        'App\Modules\Sales\Http\Controllers\SalesTargetController' => 'চলতি মাসের স্কোরবোর্ড — মাস ও কর্মীর সংখ্যায় বাঁধা।',
        'App\Modules\Sales\Http\Controllers\PrintQueueController' => 'ছাপার অপেক্ষায় থাকা কাজ — ছাপা হলেই সারি চলে যায়।',
        'App\Modules\Inventory\Http\Controllers\StockPlacementController' => 'এখনো বসানো হয়নি এমন মাল — বসালেই তালিকা থেকে যায়।',
        'App\Modules\Governance\Http\Controllers\SessionController' => 'ব্যবহারকারীর নিজের চালু সেশন — কয়েকটা যন্ত্র।',

        /*
         * ── ⛔ যেখানে পাতা ভাগ করলে পর্দাটাই ভেঙে যেত ───────────────────
         *
         * ⚠️ এই দলটা সবচেয়ে জরুরি, কারণ এখানে পাতা ভাগ করা কেবল অপ্রয়োজনীয়
         * নয় — **ক্ষতিকর**।
         */
        'App\Modules\Inventory\Http\Controllers\LabelController' => 'চেকবক্সে পণ্য বাছার পর্দা — পাতা বদলালে আগের পাতার বাছাই হারাত।',
        'App\Modules\Sales\Http\Controllers\PosController' => 'কাউন্টারের ক্যাটালগ — খোঁজা তাৎক্ষণিক হতে হয়, পাতা ভাগ করলে প্রতিটা বিক্রিতে অপেক্ষা।',
        'App\Modules\Restaurant\Http\Controllers\KitchenBoardController' => 'রান্নাঘরের বোর্ড — সব কাজ একসাথে দেখাই উদ্দেশ্য।',
        'App\Modules\Inventory\Http\Controllers\StorageLocationController' => 'গুদামের তাকের ক্রম — হাঁটার পথ ধরে সাজানো, ভাগ করলে পথ ভাঙত।',

        // ── তালিকা নয়, হিসাবের পাতা: যোগফল ও কয়েকটা সারি ───────────────
        'App\Modules\Finance\Http\Controllers\ExpenseController' => 'খাত ধরে যোগফলের পাতা — সারির তালিকা নয়।',
        'App\Modules\Finance\Http\Controllers\IncomeController' => 'খাত ধরে যোগফলের পাতা — সারির তালিকা নয়।',
        'App\Modules\Finance\Http\Controllers\PlanController' => 'পরিকল্পনার ধাপ কোডে লেখা, স্থির।',
        'App\Modules\Finance\Http\Controllers\HandLoanController' => 'চালু হাতধার — শোধ হলে তালিকা থেকে যায়।',
        'App\Modules\Inventory\Http\Controllers\StockOverviewController' => 'মজুদের ড্যাশবোর্ড — যোগফল ও গুদামের ড্রপডাউন।',
        // ⭐ অফিসের SMS ফোন (নমুনা ধাপ ২, ১১ নভেম্বর ২০২৬)
        'App\Modules\Notification\Http\Controllers\SmsPhoneController' => 'অফিসের SMS ফোন — কোম্পানিতে এক-দুইটা, মালিক হাতে বসান; SMS-এর সারি নিজেই শেষ ৫০-এ কাটা (RECENT)।',

        /*
         * ── ⭐ ১০ অক্টোবর ২০২৬-এ যোগ — প্রতিটা পড়ে দেখা, "আজ সারি কম" নয় ───────────────
         */
        'App\Modules\Approval\Http\Controllers\ApprovalLimitController' => 'রোল × শাখা × পথের সীমা — হাতে বসানো নিয়ম, অনুমোদনের পথের মতোই ডজনখানেক।',
        'App\Modules\Approval\Http\Controllers\ApprovalExceptionController' => 'কেবল খোলা সমস্যা, ঠিক হলেই তালিকা থেকে যায়; প্রতিটা খোঁজ নিজেই সীমাবদ্ধ (LOOK_AT = ২০০)।',
        'App\Modules\Finance\Http\Controllers\AccountAnalysisController' => 'একটা খাতের এক সময়ের বিশ্লেষণ — যোগফলের পাতা, সারির তালিকা নয়।',
        'App\Modules\Finance\Http\Controllers\CarrierAndLabourController' => 'পক্ষ ধরে যোগফল — এক পক্ষ এক সারি; একজনের খতিয়ান নিজেই পাতা ভাগ করে।',
        'App\Modules\Finance\Http\Controllers\CfoController' => 'মালিকের ড্যাশবোর্ড — কার্ডের সংখ্যা কোডে স্থির।',
        'App\Modules\Finance\Http\Controllers\RiskController' => 'ঝুঁকির খোঁজ কোডে স্থির; ঋণ-সুবিধা প্রতি সুবিধা এক সারি।',
        'App\Modules\Governance\Http\Controllers\RetentionController' => 'কোন তথ্য কতদিন রাখা হয় — কোডে লেখা স্থির তালিকা।',
        'App\Modules\Sales\Http\Controllers\SaleTrackingController' => 'খোঁজার উত্তর (JSON) — নিজেই ১০০-তে কাটা; পর্দা নয়।',
        'App\Modules\Sales\Http\Controllers\SalesOverviewController' => 'বিক্রয়ের ড্যাশবোর্ড — এক সময়ের যোগফল আর কার্ড।',
        // ⓘ EveryListScreenPaginatesTest::NOT_REALLY_A_LIST-এর একই কারণ — দুই পাহারা এক কথা বলে
        'App\Modules\Sales\Http\Controllers\CustomerTargetController' => 'ফর্ম — একটাই POST, প্রতি ডিলারের এক সারি; পাতা বদলালে ভরা ঘরগুলো নীরবে হারাত। সারি বাড়ে ডিলারের সংখ্যায়, দিনে নয়।',
        'App\Modules\Sales\Http\Controllers\DeliveryOrderController' => 'তালিকাই নেই — index() চালানের তালিকায় পাঠায়, সেটা পাতা ভাগ করে।',

        // ⓘ fc20 (abos-64, ১৯ ডিসেম্বর ২০২৬) — বোর্ড আর দিনে-বাঁধা পাতা; একই কারণ Architecture-এর EveryListScreenPaginatesTest-এ
        'App\Modules\Restaurant\Http\Controllers\AnalyticsController' => 'তালিকা নয় — রান্নাঘরের টিকিটের সারসংক্ষেপ (৭/৩০/৯০ দিন), সারি পদের সংখ্যায়',
        'App\Modules\Restaurant\Http\Controllers\EquipmentController' => 'রান্নাঘরের যন্ত্র — একটা রেস্তোরাঁয় কয়েক ডজন; সার্ভিস কাছে যেগুলোর সেগুলো উপরে সাজাতে পুরোটা লাগে',
        'App\Modules\Restaurant\Http\Controllers\HygieneController' => 'একটা দিনের স্বাস্থ্যবিধির খাতা — তারিখে বাঁধা, দিনে কয়েকটা মাপ',
        'App\Modules\Restaurant\Http\Controllers\OnlineChannelController' => 'অনলাইন অর্ডারের চ্যানেল — হাতে লেখা কয়েকটা সারি (Foodpanda, Pathao…)',
        'App\Modules\Restaurant\Http\Controllers\PaymentController' => 'একটা দিনের টাকার পাতা — তারিখে বাঁধা, আর নিচের যোগ (পথে পথে, ওয়েটারে ওয়েটারে) পুরো দিনের; পাতা ভাগ করলে যোগ ভুল হত',
        'App\Modules\Restaurant\Http\Controllers\ServiceController' => 'পরিবেশনের বোর্ড — কেবল তৈরি টিকিট আর চলতি টেবিল; পরিবেশন হলেই সরে যায় (দূরের অর্ডার ৩০টায় বাঁধা)',
        'App\Modules\Service\Http\Controllers\FieldVisitController' => 'একটা দিনের মাঠের কাজ — তারিখে বাঁধা, সাথে আগের দিনের খোলা ভিজিট (যেগুলো এখনো করার); বন্ধ হলেই সরে যায়',
        'App\Modules\Service\Http\Controllers\LoanerController' => 'ধারের যন্ত্রের তাক — দোকানের নিজের হাতে-গোনা যন্ত্র, প্রতিটা সারি একটা জিনিস; বিক্রির সাথে বাড়ে না',
        'App\Modules\Service\Http\Controllers\MyJobsController' => 'নিজের হাতের কাজ — কেবল খোলা জব, ৫০টায় বাঁধা',
        'App\Modules\Service\Http\Controllers\TechnicianController' => 'টেকনিশিয়ানের তালিকা — কর্মীর সংখ্যা; সারি ব্যবসার সাথে বাড়ে না',

        // ⓘ গভীর অডিট, ২১ ডিসেম্বর ২০২৬ (Mac run rt21re) — সাজ, বোর্ড, দিন/সপ্তাহ/মাসে বাঁধা পাতা আর limit-এ বাঁধা তালিকা
        'App\Modules\Beauty\Http\Controllers\CorporateController' => 'কর্পোরেট হিসাব — ৫০০-তে বাঁধা (limit), একটা সেলুনে হাতে গোনা কয়েকটা কোম্পানি',
        'App\Modules\Beauty\Http\Controllers\Masters\BookNowController' => 'অনলাইন বুকিংয়ের সাজ — ব্র্যান্ড ধরে একটা করে সারি, তালিকা নয়',
        'App\Modules\Beauty\Http\Controllers\RenewalController' => 'আজকের নবায়নের ডেস্ক — একটা দিনে বাঁধা; পুরনোরা রিপোর্টে',
        'App\Modules\Beauty\Http\Controllers\Retention\OfferController' => 'ফেরানোর অফারের সাজ — হাতে লেখা কয়েকটা অফার',
        'App\Modules\Beauty\Http\Controllers\Rota\RotaController' => 'এক সপ্তাহের রোস্টার — সপ্তাহে বাঁধা, কর্মী × ৭ দিন',
        'App\Modules\Commerce\Http\Controllers\CourierController' => 'কুরিয়ারের সাজ — কয়েকটা কুরিয়ার, দোকান আর এলাকা; তালিকা নয়',
        'App\Modules\Commerce\Http\Controllers\FlowController' => 'স্বয়ংক্রিয় কাজের নিয়ম (হাতে লেখা কয়েকটা) আর শেষ ৫০টা চলা — limit(50)',
        'App\Modules\Commerce\Http\Controllers\GatewayController' => 'পেমেন্ট গেটওয়ের সাজ — প্রতি গেটওয়ে এক সারি',
        'App\Modules\Commerce\Http\Controllers\ListingPhotoController' => 'একটা পণ্যের ছবি — পণ্যে বাঁধা, ListingPhotos::MAX পর্যন্ত',
        'App\Modules\Commerce\Http\Controllers\MarketplaceController' => 'মার্কেটপ্লেসের সংযোগ (কয়েকটা) আর শেষ ৫০টা অর্ডার — limit(50)',
        'App\Modules\Commerce\Http\Controllers\PickListController' => 'তোলার তালিকা — MAX_ORDERS অর্ডারে বাঁধা, ছাপার জন্য পুরোটা এক পাতায়',
        'App\Modules\Commerce\Http\Controllers\QuickController' => 'দ্রুত ডেলিভারির বোর্ড — হাব আর চালু রাইডার, কেবল চলতি কাজ',
        'App\Modules\Commerce\Http\Controllers\ReportController' => 'রিপোর্টের সারসংক্ষেপ — তারিখে বাঁধা অঙ্ক, তালিকা নয়',
        'App\Modules\Crm\Http\Controllers\ActivityController' => 'আমার দিন — আজ পর্যন্ত বাকি (২০০-তে বাঁধা) আর আজ শেষ করা (৫০-এ বাঁধা)',
        'App\Modules\Crm\Http\Controllers\DataQualityController' => 'ডেটার মানের সারসংক্ষেপ — গোনা, তালিকা নয়',
        'App\Modules\Crm\Http\Controllers\DealCreditController' => 'এক মাসের কৃতিত্বের ভাগ — মাসে বাঁধা, মানুষ ধরে এক সারি',
        'App\Modules\Crm\Http\Controllers\DeskSetupController' => 'ডেস্কের সদস্য — দলের মানুষ, কয়েক জন',
        'App\Modules\Crm\Http\Controllers\FieldAccessController' => 'ঘর-স্তরের অনুমতির সাজ — ভূমিকা × ঘর, তালিকা নয়',
        'App\Modules\Crm\Http\Controllers\ForecastController' => 'এক মাসের পূর্বাভাস — মাসে বাঁধা, মানুষ ধরে এক সারি',
        'App\Modules\Crm\Http\Controllers\GoalController' => 'এক মাসের লক্ষ্যের বোর্ড — মাসে বাঁধা, মানুষ ধরে এক সারি',
        'App\Modules\Crm\Http\Controllers\HandoverController' => 'হাতবদলের ফর্ম — কার কাছ থেকে কার কাছে; সংখ্যা দেখায়, তালিকা নয়',
        'App\Modules\Crm\Http\Controllers\MorningController' => 'মালিকের সকালের পাতা — সারসংক্ষেপ, তালিকা নয়',
        'App\Modules\Pos\Http\Controllers\CardSettleController' => 'কার্ড/বিকাশের টাকা মেলানো — একটা মাধ্যমের খোলা clearing সারিগুলো; মেলানো হলে সরে যায়',
        'App\Modules\Service\Http\Controllers\JobFieldController' => 'জব কার্ডের নিজের ঘরের সাজ — যন্ত্রের ধরন ধরে কয়েকটা ঘর',
        'App\Modules\Service\Http\Controllers\RecallController' => 'রিকল ডেস্ক — নতুন রিকলের ফর্ম আর শেষ ৩০টা (limit)',
        'App\Modules\Service\Http\Controllers\TimesheetController' => 'এক সপ্তাহের সময়ের খাতা — সপ্তাহে বাঁধা',
        'App\Modules\SystemAdmin\Http\Controllers\OwnBackupController' => 'নিজের ব্যাকআপ — তিনটা বাক্স (নামানো, পেনড্রাইভ, সার্ভার), তালিকা নয়',
        // ── উৎপাদনের পরিকল্পনার বোর্ড (Production Suite, ২২–২৩ ডিসেম্বর ২০২৬) ──────────
        'App\Modules\Production\Http\Controllers\CapacityController' => 'ধারণক্ষমতার ছক — কাজের জায়গা × এক সপ্তাহ/মাসের দিন (কারখানার মেশিন-লাইনের সংখ্যায় বাঁধা); সামনের বন্ধের দিন limit(100); পাতায় ভাঙলে এক দিনের ভরাট দুই পাতায় পড়ত',
        'App\Modules\Production\Http\Controllers\MaintenanceController' => 'রক্ষণাবেক্ষণের বোর্ড — কাজের জায়গার পরিকল্পনা (প্রতি মেশিনে কয়েকটা), এখনো খোলা ভাঙন (সারালেই সরে যায়) আর গত ৩০ দিনের শেষ ৫০টা limit(50)',
        'App\Modules\Production\Http\Controllers\MaterialPlanController' => 'হিসাব, তালিকা নয়: খোলা আদেশের কাঁচামালের ঘাটতি (MRP) — প্রতিটা কাঁচামাল এক সারি, পণ্যের সংখ্যায় বাঁধা; পাতায় ভাঙলে "সব কেনো/বানাও" এক পাতার সারিই ধরত',
    ];

    /**
     * ⭐ পাতা ভাগ সেবায় — কন্ট্রোলারে নয় (১০ অক্টোবর ২০২৬)।
     *
     * ⓘ স্ক্যানার কেবল কন্ট্রোলারের ফাইলে `paginate(` খোঁজে; অনেক তালিকা সেবায় পাতা ভাগ করে আর কন্ট্রোলার শুধু ডাকে।
     * ⚠️ ওগুলোকে "পুরোটা ইচ্ছাকৃত"-তে লেখা মিথ্যা হত — তাই আলাদা তালিকা, আর নামা সেবা-পদ্ধতিতে সত্যিই `paginate(` আছে কি না
     * পরীক্ষা নিজেই পড়ে দেখে ([[test_the_service_that_pages_really_pages()]])।
     *
     * @var array<string, string> কন্ট্রোলার => 'সেবা::পদ্ধতি'
     */
    private const PAGED_ELSEWHERE = [
        'App\Modules\Sales\Http\Controllers\ProductTargetController' => 'App\Modules\Sales\Services\ProductTargetService::board',
        'App\Modules\Finance\Http\Controllers\BankChargeController' => 'App\Modules\Finance\Services\BankCharges::rows',
        'App\Modules\Finance\Http\Controllers\BudgetController' => 'App\Modules\Finance\Services\BudgetService::plan',
        'App\Modules\Sales\Http\Controllers\PortalDeliveryOrderController' => 'App\Modules\Sales\Services\CustomerPapers::deliveryOrders',
        'App\Modules\Sales\Http\Controllers\PortalOrderController' => 'App\Modules\Sales\Services\CustomerPapers::salesOrders',
        'App\Modules\Sales\Http\Controllers\PriceBookController' => 'App\Modules\Sales\Services\PriceBookService::lists',
        'App\Modules\Sales\Http\Controllers\PriceListController' => 'App\Modules\Sales\Services\SalePriceBook::list',
    ];

    /**
     * ⭐ পাতা ভাগ করো, নয়তো কারণ লেখো — তৃতীয় পথ নেই।
     */
    public function test_every_list_either_pages_or_says_why_it_does_not(): void
    {
        $undeclared = [];

        foreach ($this->controllersWithAnIndex() as $class => $paginates) {
            if ($paginates || isset(self::WHOLE_ON_PURPOSE[$class]) || isset(self::PAGED_ELSEWHERE[$class])) {
                continue;
            }

            $undeclared[] = $class;
        }

        $this->assertSame([], $undeclared, sprintf(
            "এই তালিকাগুলো পুরোটা দেখায়, আর কোথাও বলা নেই কেন:\n  %s\n\n".
            "⭐ দুইটার একটা করুন —\n".
            "  ১. `->paginate(50)->withQueryString()` বসান, আর পর্দায় `<x-ui.pager :rows=\"…\" />`\n".
            "  ২. অথবা %s::WHOLE_ON_PURPOSE-এ নাম ও **কারণ** লিখুন\n\n".
            '⚠️ "আজ সারি কম" কোনো কারণ নয়। কারণ হলো এমন কিছু যা তালিকাটাকে বড় হতে দেয় না।',
            implode("\n  ", $undeclared),
            class_basename(self::class),
        ));
    }

    /**
     * ⛔ ছাড়ের তালিকাটা যেন পচে না যায়।
     *
     * ── কেন এই দাবিটা আলাদা করে লাগে ──────────────────────────────────
     * ⚠️ একটা ছাড়ের তালিকা নিজের যত্ন নেয় না। ⓘ কন্ট্রোলারটা মুছে গেলে বা
     * পরে পাতা ভাগ বসে গেলে নামটা এখানে পড়ে থাকত, আর পরের পাঠক ভাবতেন
     * ঐ পর্দাটা এখনো পুরোটা দেখায়।
     *
     * ⛔ আর ঐভাবেই একটা পাহারা ধীরে ধীরে একটা রূপকথা হয়ে যায়।
     */
    /**
     * ⭐ যে সেবার নাম পাতা-ভাগ বলে লেখা, সে সত্যিই `paginate(` ডাকে — নামটা পুরনো হলে বা সেবা `get()`-এ ফিরলে লাল।
     */
    public function test_the_service_that_pages_really_pages(): void
    {
        $wrong = [];

        foreach (self::PAGED_ELSEWHERE as $controller => $where) {
            [$class, $method] = explode('::', $where);

            if (! method_exists($class, $method)) {
                $wrong[] = "{$controller} → {$where} — পদ্ধতিটা নেই।";

                continue;
            }

            $m = new \ReflectionMethod($class, $method);
            $lines = array_slice(file((string) $m->getFileName()), $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1);

            if (! str_contains(implode('', $lines), 'paginate(')) {
                $wrong[] = "{$controller} → {$where} — এখানে পাতা ভাগ নেই, পুরোটা দেখায়।";
            }
        }

        $this->assertSame([], $wrong, "পাতা-ভাগের সেবা যা বলে তা করে না:\n  ".implode("\n  ", $wrong));
    }

    public function test_the_excuse_list_does_not_rot(): void
    {
        $found = $this->controllersWithAnIndex();
        $stale = [];

        foreach (self::WHOLE_ON_PURPOSE as $class => $why) {
            if (! isset($found[$class])) {
                $stale[] = $class.' — এই কন্ট্রোলারটা আর নেই, বা তার `index()` নেই।';

                continue;
            }

            if ($found[$class]) {
                $stale[] = $class.' — এখন পাতা ভাগ করে; ছাড়ের দরকার ফুরিয়েছে।';
            }

            if (trim($why) === '') {
                $stale[] = $class.' — কারণটা খালি।';
            }
        }

        $this->assertSame([], $stale, "ছাড়ের তালিকাটা বাস্তবের সাথে মেলে না:\n  ".implode("\n  ", $stale));
    }

    /**
     * ⓘ সেটআপের দাবি — এই ফাইলটা সত্যিই কিছু দেখছে তো?
     *
     * ⚠️ পথটা একদিন বদলালে (`app/Modules` সরে গেলে) স্ক্যানার শূন্য
     * ফেরাত, আর উপরের দুইটা দাবি **চিরকাল সবুজ** থাকত — কিছুই না দেখে।
     * ⛔ আজকের দিনের শিক্ষা: নীরব সবুজই সবচেয়ে বিপজ্জনক।
     */
    public function test_the_scanner_actually_finds_the_screens(): void
    {
        $found = $this->controllersWithAnIndex();

        $this->assertGreaterThan(60, count($found),
            'তালিকার পর্দা এত কম হতে পারে না — স্ক্যানারটাই কিছু খুঁজে পাচ্ছে না।');

        $this->assertContains(true, array_values($found),
            'একটাও পাতা-ভাগ করা পর্দা পাওয়া গেল না — স্ক্যানার `paginate(` চিনছে না।');
    }

    /**
     * প্রতিটা `index()`-ওয়ালা কন্ট্রোলার, আর সে পাতা ভাগ করে কি না।
     *
     * @return array<class-string, bool>
     */
    private function controllersWithAnIndex(): array
    {
        $root = base_path('app/Modules');
        $found = [];

        /** @var iterable<\SplFileInfo> $files */
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));

        foreach ($files as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $path = str_replace('\\', '/', $file->getPathname());

            if (! str_ends_with($path, 'Controller.php') || ! str_contains($path, 'Http/Controllers')) {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            if (! str_contains($source, 'public function index(')) {
                continue;
            }

            if (! preg_match('/namespace\s+([^;]+);/', $source, $m)) {
                continue;
            }

            // ⓘ নিজে বানানো পাতা-ভাগও পাতা-ভাগ — `new LengthAwarePaginator(` (CRM-এর বোর্ডগুলো, গভীর অডিট ২১ ডিসেম্বর ২০২৬)
            $found[trim($m[1]).'\\'.basename($path, '.php')] = str_contains($source, 'paginate(') || str_contains($source, 'new LengthAwarePaginator(');
        }

        ksort($found);

        return $found;
    }
}
