<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use Tests\TestCase;

/**
 * প্রতিটা তালিকার পর্দায় পাতা ভাগ — নিরীক্ষা ১২ সেপ্টেম্বর ২০২৬।
 *
 * ── কেন এই পাহারাটা লাগল ─────────────────────────────────────────────
 * সাতাত্তরটা `index()`-এর চৌত্রিশটায় `->get()` লেখা ছিল — পুরো টেবিল
 * একবারে। আজ ডেটা কম বলে কিছুই দেখা যায় না; ছয় মাস পরে পাতা খুলতে
 * সময় লাগে, আর মেমরি শেষ হলে ৫০০ আসে।
 *
 * ⚠️ কিন্তু সবচেয়ে খারাপ দিকটা ধীরগতি নয়। পর্দাটা **সম্পূর্ণ দেখায়**
 * অথচ চুপচাপ ডেটা লুকিয়ে ফেলতে পারে — আর তখন কেউ একটা তালিকা দেখে
 * সংখ্যা বলেন, ছাপান, বা সিদ্ধান্ত নেন, না জেনে যে নিচে আরও ছিল।
 *
 * ── ⛔ এই পরীক্ষাটা "সবখানে paginate বসাও" বলে না ─────────────────────
 * কাজটা করতে গিয়ে সবচেয়ে বড় শিক্ষাটা এটাই: **যেখানে লাগে না সেখানে
 * পাতা ভাগ বসানো নিজেই একটা বাগ**, আর কয়েকটা ক্ষেত্রে ঠিক সেই নীরব
 * ক্ষতিটাই ঘটাত যেটা ঠেকাতে কাজটা শুরু হয়েছিল।
 *
 * তিনটা উদাহরণ, তিনটাই এই রিপোতে সত্যি:
 *
 *   হাজিরা    পর্দাটা একটাই POST — প্রতি কর্মীর একটা সারি। পাতা ভাগ
 *             করলে কেউ প্রথম পাতার বিশটা ঘর ভরে "পরের পাতা" চাপলে
 *             ভরা ঘরগুলো কোনো চিহ্ন ছাড়াই হারাত।
 *   লেবেল     প্রতি সারিতে একটা টিক-ঘর, নিচে একটাই "ছাপুন"। একই ভুল,
 *             একই নীরবতা।
 *   হাতে-ধার  উপরের তিনটা "মোট" আসে ঠিক নিচের তালিকা থেকেই। পাতা ভাগ
 *             করলে সংখ্যাগুলো এই পাতার হয়ে যেত, অথচ লেবেলে "মোট"।
 *
 * তাই এখানে **দুইটা তালিকা**, আর দুইটাই সমান জরুরি: কোথায় পাতা ভাগ
 * থাকতে হবে, আর কোথায় ইচ্ছাকৃতভাবে নেই — কারণসহ।
 *
 * ── পাতা ভাগ বসানোর দ্বিতীয় দাম, যেটা প্রথমে চোখে পড়ে না ────────────
 * `->get()` একটা Collection দেয়, `->paginate()` একটা paginator। দেখতে
 * এক, কিন্তু **`count()`, `isEmpty()`, `sum()`, `reduce()`, `first()`
 * সবগুলোর অর্থ বদলে যায়** — ওরা তখন কেবল এই পাতার কথা বলে।
 *
 * এই কাজেই তিনটা ধরা পড়েছে, আর তিনটাই সত্যিকারের বাগ হয়ে যেত:
 *
 *   বেতনের খাত    `$heads->isEmpty()` দিয়ে "প্রমিত খাত বসান" বোতামটা
 *                 দেখানো হত — `?page=9`-এ ভরা তালিকাতেও বোতামটা উঠত
 *                 ([[Tests\Feature\Modules\Hr\ThePageWasEmptySoItOfferedToFillTheListTest]])
 *   খোলা মজুদ     মোট মূল্যটা `$entered->reduce()` — আর ওই সংখ্যাটা
 *                 শুরুর দিনের অবশিষ্ট মুনাফায় বসে। পাতার যোগফল হলে
 *                 সেটা পর্দার ভুল নয়, **খাতার ভুল** হত।
 *   ছাপার সারি    `$jobs->isEmpty()` দেখে "সব বেরিয়ে গেছে" লেখা হত।
 *
 * এই পরীক্ষাটা ওগুলো ধরতে পারে না — ওগুলো ভিউয়ের ভেতরের কথা। কিন্তু
 * পরের জন যেন খোঁজে, সেজন্য কথাটা এখানেই লেখা থাকল।
 */
class EveryListScreenPaginatesTest extends TestCase
{
    /**
     * যে `index()`-গুলোয় ইচ্ছাকৃতভাবে পাতা ভাগ নেই — আর কেন।
     *
     * ⚠️ **প্রতিটা সারি একটা সিদ্ধান্ত, আর কারণটা পাশেই লেখা।** একটা
     * নাম নিঃশব্দে এখানে যোগ করা মানে পাহারাটা ওই পর্দার জন্য তুলে
     * নেওয়া, তাই কারণ ছাড়া কিছু এখানে বসে না।
     *
     * কারণগুলো চার ধরনের, আর ধরনটা কারণের শুরুতেই লেখা:
     *
     *   ফর্ম     সারিগুলো একটাই জমা দেওয়ার অংশ — পাতা বদলালে ভরা ঘর হারায়
     *   গাছ/বোর্ড কাটটা পড়ত কাঠামোর মাঝখানে, আর ভাঙা কাঠামো ভুল তথ্য দেয়
     *   মোট      উপরের সংখ্যাগুলো ঠিক এই তালিকা থেকেই গোনা
     *   বাঁধা    সারির সংখ্যা কোডে বা দিনে বাঁধা — ডেটা বাড়লে বাড়ে না
     */
    private const NOT_REALLY_A_LIST = [
        // ⭐ Production Suite (Tab3, 23 Dec 2026) — calendars and a calculation, not stored rows that grow
        'production.capacity.index' => 'the capacity board: each work centre (tens, a factory floor) by the days of the chosen window (7-31 days) - a calendar grid, not a list of records',
        'production.maintenance.index' => 'maintenance by work centre: each centre\'s plans (a handful) with when they fall due, the open breakdowns (one open per centre at most) and the last 30 days\' stops (at most 50) - bounded by the floor and a window, not by time',
        'production.mrp.index' => 'the material plan: one line per finished good with a BOM and one per material it needs, worked out from orders and stock now - a computed plan, not stored rows',
        // ⭐ গভীর অডিট (২১ ডিসেম্বর ২০২৬) — নতুন পাতাগুলো পড়ে লেখা
        // ⭐ ২২ ডিসেম্বর ২০২৬ (মালিকের "সব ক") — দুই নতুন পাতা, কোনোটাই সারির তালিকা নয়
        'restaurant.market.index' => 'the bazar list: one line per ingredient the branch\'s recipes use, worked out from the last days\' sales and today\'s stock - a computed shopping list, not stored rows; tens of lines',
        'restaurant.counter' => 'the restaurant counter: one branch\'s tables (a floor plan), its menu tiles and the open order - a working screen, not a list; a branch has tens of tables, not thousands',
        'crm.onboarding.index' => 'the onboarding board: shops still walking the five steps to going live, one card each per step column; a shop leaves the board once live',
        'system_admin.own_backup.index' => 'one company\'s backup page - a download button, the PC-copy key and the last backup time; no rows at all',
        'pos.card_settle' => 'card/MFS settlement for ONE method: only that method\'s receipts still waiting to be matched (they leave the list once settled), matched against the statement pasted in; the settled ones page in their own list',
        // ⭐ Digital Commerce and CRM screens (ba4, 20 Dec 2026) - settings, boards and reports; the growing ones page
        'commerce.courier.index' => 'courier settings - one row per courier the code knows (CourierAccount::FIELDS, keyed by courier) plus the delivery zones the shop draws by hand; rows do not grow with orders',
        'commerce.gateway.index' => 'payment gateway settings - one row per gateway the code knows (PaymentGateway::FIELDS, keyed by gateway); a form, rows do not grow with sales',
        'commerce.flow.index' => 'automation rules written by hand (a few per shop) and only the last 50 runs (limit 50); older runs are not shown',
        'commerce.listing.photos' => 'the photos of one product - at most ListingPhotos::MAX = 8, kept in their order',
        'commerce.marketplace.index' => 'marketplace links set up by hand (one per marketplace account) plus the last 50 marketplace orders (limit 50) and the edit form',
        'commerce.order.pick_list' => 'a pick sheet - bound to MAX_ORDERS = 200 orders and printed as one sheet; a cut would leave items off the sheet the picker carries',
        'commerce.quick.index' => 'live dispatch board of quick delivery - only waiting and on-the-road orders, they leave the board when delivered; riders are the staff count',
        'commerce.report.index' => 'not a list - sums for a period of at most 366 days (summary, live cards); no rows to page',
        'crm.activity.index' => 'one person\'s day board - due today (limit 200), next 7 days (limit 200) and done today (limit 50); rows leave when done, older work is on the timeline',
        'crm.cohort.index' => 'a report grid - one row per first month inside the chosen span (Cohort::SPANS = 6 or 12 months), counted in memory; the drill-down to the people is crm.cohort.month',
        'crm.credit.index' => 'one month of deal credit - one row per salesperson, and the total under it must be the whole month',
        'crm.desk.setup' => 'help desk settings - the desk members (staff count), hours and priorities; a form, not a list that grows with tickets',
        'crm.fields.index' => 'not a list - one switch for field-level access; the page reads no rows',
        'crm.forecast.index' => 'one month\'s forecast - one row per salesperson (staff count), team total under it must be the whole team',
        'crm.goal.index' => 'one month\'s goal board - one row per salesperson with rank; a cut would break the ranking and the totals',
        'crm.handover.index' => 'a form - choose a leaving person and a receiver; the open work is counted, not listed',
        'crm.morning.index' => 'not a list - the morning summary of one day (yesterday or a day within the last year), cards and short top lists',
        'crm.quality.index' => 'already pages - 25 a page with x-ui.pager (page key "page"), but the paginator is made inside FieldFill::of and LeadFacts::quality, one level under the DataQuality service this guard reads',
        // ⭐ রেস্টুরেন্টের "শীঘ্রই" থেকে আসা পর্দা (মালিক, ১৭ ডিসেম্বর ২০২৬)
        'restaurant.equipment.index' => 'রান্নাঘরের যন্ত্র — একটা রেস্টুরেন্টে কয়েক ডজন; সার্ভিস কাছে যেগুলোর সেগুলো উপরে সাজাতে পুরোটা লাগে',
        'restaurant.hygiene.index' => 'একটা দিনের স্বাস্থ্যবিধির খাতা — দিনে কয়েকটা মাপ, দিন বদলে আগের দিন',
        'restaurant.online.index' => 'অনলাইন অর্ডারের চ্যানেল — হাতে লেখা কয়েকটা সারি (Foodpanda, Pathao…)',
        'restaurant.analytics.index' => 'তালিকা নয় — রান্নাঘরের টিকিটের সারসংক্ষেপ (৭/৩০/৯০ দিন), পাতা ভাগের কিছু নেই',
        // ⓘ fc20 (abos-64, ১৯ ডিসেম্বর ২০২৬) — বোর্ড আর দিনে-বাঁধা পাতা; সত্যিকারের তালিকা দুইটা (মূসক ৬.৩, সার্ভিসের বুকিং) পাতা ভাগ করে
        'restaurant.payment.index' => 'একটা দিনের টাকার পাতা — তারিখে বাঁধা, আর নিচের যোগ (পথে পথে, ওয়েটারে ওয়েটারে) পুরো দিনের; পাতা ভাগ করলে যোগ ভুল হত',
        'restaurant.service.index' => 'পরিবেশনের বোর্ড — কেবল তৈরি টিকিট আর চলতি টেবিল; পরিবেশন হলেই সরে যায় (দূরের অর্ডার ৩০টায় বাঁধা)',
        // ⓘ sv24a (Service Mgt)
        'service.fields' => 'যন্ত্রের ধরন ধরে বাড়তি ঘরের সেটিং — ধরনের সংখ্যা বাঁধা, প্রতি ধরনে হাতে-গোনা ঘর; তালিকা নয়, একটা ফর্ম',
        'service.recall.index' => 'গণ-বার্তার পাতা — ফর্ম আর শেষ ৩০টা পাঠানোর ইতিহাস (limit 30); পুরনো ইতিহাস দেখানো হয় না',
        'service.report.timesheet' => 'এক সপ্তাহের ছক — টেকনিশিয়ান × ৭ দিন; সপ্তাহে বাঁধা, সারি কর্মীর সংখ্যা',
        'service.field.index' => 'একটা দিনের মাঠের কাজ — তারিখে বাঁধা, সাথে আগের দিনের খোলা ভিজিট (যেগুলো এখনো করার); বন্ধ হলেই সরে যায়',
        'service.loaner.index' => 'ধারের যন্ত্রের তাক — দোকানের নিজের হাতে-গোনা যন্ত্র, প্রতিটা সারি একটা জিনিস; বিক্রির সাথে বাড়ে না',
        'service.my.index' => 'নিজের হাতের কাজ — কেবল খোলা জব, ৫০টায় বাঁধা',
        'service.technician.index' => 'টেকনিশিয়ানের তালিকা — কর্মীর সংখ্যা; সারি ব্যবসার সাথে বাড়ে না',
        'api.scim.users' => 'SCIM-এর নিজের পাতা ভাগ (startIndex/count, সর্বোচ্চ ২০০) — Laravel paginate নয়, মান RFC 7644',
        'platform.catalog.setup' => 'ক্যাটালগের দল, শ্রেণি আর ব্র্যান্ড — কয়েকশো সারির ছোট তালিকা, প্ল্যাটফর্মের সাজানোর পর্দা',
        'platform.cbk.index' => 'কোম্পানির ব্যাকআপ ফাইলের তালিকা — রাখার মেয়াদে (২৪ ঘণ্টা + ৩০ দিন) নিজেই ছাঁটা, কয়েক ডজনের বেশি হয় না',
        'platform.int.index' => 'কোম্পানির API চাবি আর হুক — হাতে বানানো কয়েকটা সারি',
        'platform.support' => 'কোম্পানির নিজের টিকিট — সাম্প্রতিক ৫০টা (limit(50)), সবচেয়ে নতুন আগে',
        // Beauty (Architecture reds ba2, Tab2, 20 Dec 2026) - boards bound to a day or a week, and a page of links
        'beauty.book_now' => 'the booking link and QR code of each active brand - a handful of brands, no rows that grow',
        'beauty.rota.index' => 'one week\'s shift grid of one branch - stylists x 7 days, bound to the week',
        // ⭐ মেইল (মালিকের "ok", নমুনা v4, ২৬ নভেম্বর ২০২৬)
        'mail.index' => 'মেইলের খোলস — পাতা নিজে কোনো সারি আনে না; মেইল আসে JSON-এ মেইল সার্ভার থেকে, 50টা করে, পরের পাতা ‹ ›',
        /* ── ফর্ম: পাতা বদলালে ভরা ঘর নীরবে হারায় ───────────────────── */
        /* ── স্থির সংখ্যার তালিকা ── */
        // ⭐ অফিসের SMS ফোন (মালিকের "ok", ১০ নভেম্বর ২০২৬)
        'notification.sms_phones.index' => 'অফিসের নিজের SMS ফোন — হাতে গোনা কয়েকটা; নিচে শেষ কয়েকটা বার্তা limit(RECENT)-এ বাঁধা, পুরো খাতা নয়',
        'notification.channels.index' => 'স্থির চারটা সারি — ইমেইল, Web Push, মোবাইল পুশ, SMS (ChannelRegistry::all()); সারি বাড়ে না, মাধ্যম যোগ হলে কোডে',
        // ⭐ জমার খবর ধাপ গ (১৮ নভেম্বর ২০২৬)
        'sales.claim.match.index' => 'কাজের ডেস্ক — চার ভাগ (প্রস্তাব, মিলেছে, না-মেলা খবর, না-মেলা ব্যাংক-সারি), প্রতিটা limit(200)-এ বাঁধা খোলা কাজ; মিললে বা খাতায় উঠলে সারি নিজেই সরে যায়, ইতিহাস জমার খাতায় (রিপোর্ট, পাতাসহ)',
        'hr.attendance.index' => 'ফর্ম — একটাই POST, প্রতি কর্মীর একটা সারি; পাতা বদলালে ভরা ঘরগুলো নীরবে হারাত। সারি বাড়ে কর্মীসংখ্যায়, দিনে নয়',
        'sales.customer_target.index' => 'ফর্ম — একটাই POST, প্রতি ডিলারের একটা সারি (মাসের লক্ষ্য আর শেষ দিন); পাতা বদলালে ভরা ঘরগুলো নীরবে হারাত। সারি বাড়ে ডিলারের সংখ্যায়, দিনে নয় — attendance-এর একই সমাধান',
        'inventory.label.index' => 'ফর্ম — প্রতি সারিতে টিক-ঘর, নিচে একটাই "ছাপুন"; পাতা বদলালে টিকগুলো হারাত। বড় ক্যাটালগের উত্তর খোঁজা, পাতা ভাগ নয়',
        'sales.pos.index' => 'ফর্ম — কাউন্টারের কার্ট একটাই; পণ্য ও গ্রাহক দুইটাই বাছার ঘর, দেখার তালিকা নয়। ক্যাটালগের সীমা আগে থেকেই আছে (INLINE_CATALOGUE_LIMIT)',

        /* ── গাছ ও বোর্ড: কাট পড়ত কাঠামোর মাঝখানে ──────────────────── */
        // ⭐ ফিল্ড ফোর্সের গাছ (মালিক, ১২ নভেম্বর ২০২৬) — কে কার নিচে; কাটলে ASM থাকত এক পাতায়, তাঁর SR পরের পাতায়। সারি বাড়ে
        //   মাঠকর্মীর সংখ্যায় (কয়েক ডজন), দিনে নয়; ডানের ডিপো আর এলাকার ঘর বাছার জায়গা, দেখার তালিকা নয়
        'customer.fieldforce.index' => 'গাছ — মাঠকর্মী তাঁর উপরওয়ালার নিচে বসেন; কাটলে গাছ ভাঙত। সারি বাড়ে মানুষের সংখ্যায়, দিনে নয়',
        'inventory.warehouse.place.index' => 'গাছ — সন্তান বাবার নিচে বসে; কাটলে তাক দেখা যেত অথচ তার র‍্যাক আগের পাতায়। ভাঙা গাছ পুরো গাছের চেয়ে খারাপ, কারণ ভুল কাঠামো দেখায়',
        'accounts.coa.index' => 'গাছ — হিসাবের ছক, আর master_data.location-এর হুবহু একই সমাধান: TREE_LIMIT ছাড়ালে গাছ আঁকা হয় না, বদলে খোঁজা (ফল ১০০-তে বাঁধা)',
        'inventory.stock.placement' => 'বোর্ড — সারি কাগজ ধরে দলে বাঁধা; কাট পড়ত একটা চালানের মাঝখানে আর ফর্মটা অর্ধেক কাগজ জমা দিত। বসানো শেষ হলে সারি নিজেই চলে যায়',
        'restaurant.kitchen.index' => 'বোর্ড — দেয়ালে ঝোলে, যিনি রাঁধছেন তিনি "পরের পাতা" চাপবেন না; দ্বিতীয় পাতার অর্ডার মানে সেটা কেউ রাঁধবে না',
        // ⭐ বার্তা ও কল (মালিক "ok", ২১ নভেম্বর ২০২৬) — পর্দাটা খালি খোলস, সারি আনে API
        'messaging.index' => 'চ্যাটের খোলস — পাতা নিজে কোনো সারি আনে না; থ্রেড আসে API থেকে limit(MessengerService::LIST_PAGE = 50), খোঁজসহ, আর বার্তা ৩০টা করে উপরে টানলে আগের (before=id), চ্যাটের নিয়মে',

        /* ── সংখ্যার পর্দা: সারি নয়, কার্ড ────────────────────────── */
        'finance.risk' => 'ঝুঁকির বোর্ড — সারির সংখ্যা **গঠনগতভাবে** বাঁধা: সাতটা ঝুঁকি, '
            .'প্রতিটা একটা প্রশ্নের উত্তর (নগদ ফুরাবে কবে, কার বকেয়া বেশি, মজুদ জমে আছে কি না)। '
            .'ব্যবসা যত বড়ই হোক সংখ্যাটা বাড়ে না, কারণ প্রশ্নগুলো কোডে লেখা — '
            .'সারি নয়, উত্তর। ⓘ ভিতরের কোয়েরিগুলো নিজেরাই সীমিত (RiskBoard::risks), '
            .'আর একবারের পূর্বাভাস থেকে তিনটা ঝুঁকি ডেরাইভ হয়',

        'governance.retention.index' => 'নীতির তালিকা — দশটা স্থির সারি, প্রতিটা একটা টেবিলের '
            .'সংরক্ষণ নিয়ম (খতিয়ান, ভাউচার, ব্যাকআপ, রিপোর্ট)। ⓘ সারিগুলো কোডে লেখা '
            .'([[WhatIsKeptHowLong::all]]), ব্যবসার তথ্য থেকে আসে না — তাই ব্যবসা বড় হলে '
            .'সংখ্যাটা এক থাকে, কেবল প্রতিটার পাশের গোনাটা বাড়ে। পাতা ভাগ করলে '
            .'নিরীক্ষকের প্রশ্নের উত্তরটা দুই পাতায় ভাগ হয়ে যেত',

        /*
         * ⭐ রোলের পর্দা আর তালিকা নয় — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ মালিকের প্রশ্ন *"ekoi jinis dui porda keno?"*-র পর তালিকা আর
         * সম্পাদনা এক পর্দা হয়েছে ([[RoleController::index()]])। ⚠️ ছাড়টা
         * আগে `STILL_BEING_DONE`-এ ছিল *"abos-5b-র ভাগে"* লেখা — কাজটা
         * হয়ে যাওয়ার পর ঐ কারণটা আর সত্যি নয়, আর **মিথ্যা কারণসহ ছাড়
         * ছাড়হীনতার চেয়ে খারাপ**: সে চিরকাল বসে থাকে।
         */
        'system_admin.role.index' => 'তালিকা নয়, সম্পাদনার পর্দার বাঁ কলাম — রোল বাছার জায়গা, '
            .'দেখার তালিকা নয়। ⓘ সারি বাড়ে প্রতিষ্ঠান কয়টা ভূমিকা **সংজ্ঞায়িত** করেছে তাতে '
            .'(আজ ১৩টা), ব্যবসার আয়তনে নয় — লেনদেন বা মানুষ বাড়লে সংখ্যাটা বাড়ে না। '
            .'⚠️ পাতা ভাগ করলে দ্বিতীয় পাতার রোলগুলো সম্পাদনার সময় বাঁ কলামে থাকত না, '
            .'অর্থাৎ ঐ রোলগুলোয় যাওয়ার দরজাই বন্ধ হত। খোঁজাটা ঐ কলামেই, জীবন্ত',

        'finance.cfo' => 'ড্যাশবোর্ড — দশ-বারোটা কার্ড, প্রতিটা একটা সংখ্যা (নগদ, পাওনা, দেনা, চলতি অনুপাত)। '
            .'কোনো সারির তালিকা নেই, তাই পাতা ভাগের কিছু নেই; সংখ্যাগুলো খতিয়ানে যোগফল, '
            .'আর ব্যবসা বড় হলেও কার্ডের সংখ্যা বাড়ে না',

        /* ── মোট: উপরের সংখ্যাগুলো ঠিক এই তালিকা থেকেই গোনা ────────── */
        'finance.income.index' => 'মোট — "বিক্রয় কত, বিক্রয় ছাড়া কত" গোনা হয় ঠিক এই সারিগুলোর উপর, আর ওটাই পর্দার আসল প্রশ্ন। সারি ছকের খাত ধরে, ব্যবসার আকারে নয়',
        'accounts.till.index' => 'মোট — সব টিলের মোট ব্যালেন্স গোনা হয় ঠিক এই সারিগুলোর উপর (balancesFor একবারেই আনে); পাতা ভাগ করলে "মোট" লেবেলের নিচে পাতার যোগফল বসত। আর সারি বাড়ে কাউন্টারের সংখ্যায়, লেনদেনে নয়: টিল বসানো হয়, জমে না',

        /*
         * ⓘ `approval.inbox.index` এখানে আর নেই — অনুমোদন পর্দা ভাগ ২, দফা ৬ (২৭ অক্টোবর ২০২৬): ইনবক্স এখন পাতা ভাগ করে,
         * চিপের সংখ্যা তবু পুরো তালিকার (আলাদা group-by), আর নিচে "এই পাতার মোট" ও "সবগুলোর মোট" দুইটাই লেখা।
         */

        /* ── বাঁধা: সারির সংখ্যা কোডে বা দিনে বাঁধা ──────────────────── */
        'finance.account_analysis.index' => 'বাঁধা — তিনটা তালিকারই সীমা ডেটার বাইরে: মাসের সারি বাছা সময়ের (বারো-চব্বিশটা), কাগজের ধরন ছকের গোনা কয়টা, আর পক্ষ আগে থেকেই limit(15)। ব্যবসা বাড়লে সারি বাড়ে না, কেবল সংখ্যাগুলো বড় হয়',
        'finance.expense.index' => 'বাঁধা — heads ছকের 5200-এর নিচের খাত, recent আগে থেকেই limit(20), waiting-এ WAITING_LIMIT আর কাটা পড়লে পর্দায় লেখা থাকে',
        'finance.plan' => 'বাঁধা — FinancePlan-এর স্থির লেখা, ডাটাবেজই ছোঁয় না',
        'accounts.period.index' => 'বাঁধা — একটা অর্থবছরের বারোটা মাস, আর পুরো বছর পাশাপাশি দেখাই পর্দার কাজ',
        'accounts.year_end.index' => 'বাঁধা — বছরে একটা সারি; পঞ্চাশে পৌঁছাতে পঞ্চাশ বছর লাগবে',
        'master_data.series.index' => 'বাঁধা — একটা সারি মানে এক মডিউলের এক ডকুমেন্টের ধরন; তালিকাটা ডাটাবেজ নয়, সোর্স কোড ঠিক করে',
        'sales.do.index' => 'তালিকা নয় — পুরনো ঠিকানা, ৩০১ দিয়ে "ডেলিভারি চালান তালিকা"-র একই ট্যাবে পাঠায় (sales.challan.index, পাতায় ৫০; [[DeliveryOrderController]])',
        'api.sales.tracking.index' => 'বাঁধা — ফোনের ডেলিভারি ট্র্যাকিং: সর্বশেষ ১০০টা বিক্রি (SaleTracking::list() limit = 100), সাথে প্রতিটা ধাপের মোট গোনা; পুরনোটা খোঁজা, ধাপ আর গ্রাহকের ছাঁকনিতে আসে। ওয়েবের একই পাতা ৫০-এ ভাগ (sales.tracking.index)',
        'api.reports.index' => 'বাঁধা — নিবন্ধিত রিপোর্টের সংজ্ঞা (ReportEngine::keys()), ডাটাবেজের সারি নয়; তালিকাটা সোর্স কোড ঠিক করে, ব্যবসা বাড়লে বাড়ে না। প্রতিটা রিপোর্টের নিজের পাতা ১০০-তে বাঁধা (api.reports.show)',
        'api.approval.delegation.index' => 'বাঁধা — এই মানুষটার দেওয়া সর্বশেষ ১০০টা ভার (limit 100), আর তাঁর হাতে এখন চালু ভারগুলো (মেয়াদ ফুরোলেই সরে, জমে না); সাথে বাছাইয়ের জন্য কোম্পানির কর্মীরা, কর্মীসংখ্যায় বাঁধা (a5, ১৭ অক্টোবর ২০২৬)',
        'api.notifications.index' => 'বাঁধা — ফোনের ঘণ্টা: এই মানুষটার সর্বশেষ ৫০টা খবর (NotificationApiController::LIMIT = 50), সাথে না-পড়া গোনা; পুরনোগুলো ওয়েবের ঘণ্টায় (৬ অক্টোবর ২০২৬)',
        'api.party_messages.index' => 'বাঁধা — একটা কাগজের পার্টিকে কী গেল: সর্বশেষ ২০টা (PartyMessageApiController::LIMIT = 20), কাগজের পাতার "পার্টিকে জানানো" ঘর; সব বার্তা ওয়েবের খাতায় পাতা ভাগ করে (notification.party_messages.index, ধাপ ৩)',
        'api.dashboard.index' => 'বাঁধা — নিবন্ধিত মডিউলের ড্যাশবোর্ড (DashboardEngine::overall()), প্রতি মডিউলে একটা সারি; ডাটাবেজের সারি নয়, তালিকাটা মডিউলের সংখ্যা ঠিক করে আর ব্যবসা বাড়লে বাড়ে না (৪ অক্টোবর ২০২৬)',
        'backup.index' => 'বাঁধা — files ডিস্ক থেকে আর keep_days দিন পরে নিজেই মুছে যায়, runs আগে থেকেই limit(20)। "শেষ ব্যাকআপ কবে" উত্তরটা উপরের সারি, তাই পাতা ওল্টানো উল্টো ক্ষতি',
        'backup.destination.index' => 'বাঁধা — গন্তব্য বসানো হয়, জমে না; একটা প্রতিষ্ঠান দুই-তিনটা বসিয়ে বছরের পর বছর ছোঁয় না',
        'governance.session.index' => 'বাঁধা — কেবল নিজের সেশন, আর মেয়াদ শেষে ফ্রেমওয়ার্কের ঝাড়ু মুছে দেয়। সবগুলো একসাথে দেখাই পর্দার কাজ',
        'sales.shift.index' => 'বাঁধা — tills কাউন্টারের সংখ্যায়, closed কেবল আজকের (whereDate); কাল আবার শূন্য থেকে',
        'sales.target.index' => 'বাঁধা — একটা সারি মানে একজন বিক্রয়কর্মী; আর স্কোরবোর্ডের কাজই তুলনা, অর্ধেক দল পরের পাতায় গেলে র‍্যাঙ্কিং অর্থ হারায়',
        'inventory.stock.overview' => 'বাঁধা — ড্যাশবোর্ড; সবই সংখ্যা, নয়তো আগে থেকেই ৮-এ বাঁধা (lowStock, recentMovements)',
        'sales_intel.board.index' => 'বাঁধা — ডিপো ও SR-এর মাসের চিত্র (SI নমুনা v6 পর্দা ২৮): ডিপোর সারি ডিপো × পথের যোগফল (groupBy, ডিপোর সংখ্যায় বাড়ে, এন্ট্রিতে নয়), সেরা SR limit(10), অপেক্ষার ঘর একটা count; ⚠️ পাতা ভাগ করলে ভাগের % আর মোট মিলত না',
        'sales.overview' => 'বাঁধা — ড্যাশবোর্ড; কার্ডগুলো যোগফল, দৈনিক ধারা ৩০ দিন ও মাসিক ১২ মাসে বাঁধা (SalesAnalytics::DAYS/MONTHS), সেরা গ্রাহক/পণ্য/ধীর পণ্য limit(SalesAnalytics::TOP = 10); বিক্রেতা, এরিয়া আর শাখার সারি বাড়ে কর্মী, এরিয়া আর শাখার সংখ্যায়, লেনদেনে নয়। ⚠️ পাতা ভাগ করলে ভাগগুলোর যোগফল আর নিট বিক্রয় মিলত না (TheSalesScreenCountsWhatTheBooksSayTest)',
        // ⓘ মালিকের সিদ্ধান্ত, ২৪ নভেম্বর ২০২৬ (owner, 24 Nov 2026; abos-08 জানাল)
        'system_admin.import.index' => 'তালিকা নয় — ImportController@index কোনো কোয়েরি চালায় না; kinds() কোডে লেখা ইমপোর্টের ধরন, ফল কেবল সেশনের একটা মান (owner, 24 Nov 2026)',
    ];

    /**
     * ⏳ এখনো ভাঙা — আর এই তালিকাটা **খালি হওয়ার কথা**।
     *
     * ⚠️ উপরেরটা থেকে এটা সম্পূর্ণ আলাদা জিনিস, আর দুইটা মেশানো চলবে না।
     * উপরের প্রতিটা সারি একটা **সিদ্ধান্ত** — ওখানে নাম থাকা মানে পর্দাটা
     * ঠিক আছে। এখানে নাম থাকা মানে পর্দাটা **এখনো ভাঙা**, আর সারিটা
     * কেবল একটা রসিদ: জানা আছে, ভোলা হয়নি।
     *
     * ⛔ **নিয়ম: এখানে কোনো নতুন নাম যোগ হবে না।** নতুন পর্দা লিখে এখানে
     * নাম বসানো মানে পাহারাটাকে ফাঁকি দেওয়া — তালিকাটা কেবল ছোট হয়,
     * কখনো বড় নয়। নিচের `test_nothing_is_still_waiting_to_be_done`
     * সেটাই দেখে, আর তালিকা খালি হলে ওই পরীক্ষা মনে করিয়ে দেবে ধ্রুবকটা
     * মুছে ফেলতে।
     */
    private const STILL_BEING_DONE = [
        /*
         * ⛔ হাতধারের তালিকা — ২২ সেপ্টেম্বর ২০২৬।
         *
         * ℹ আগে এটা NOT_REALLY_A_LIST-এ ছিল, কারণ হিসেবে লেখা ছিল
         * যে উপরের তিনটা যোগফল এই তালিকা থেকেই গোনা হয়। ⚠️ কিন্তু ওটা
         * **সমাধানযোগ্য**, গঠনগত সীমা নয় — যোগফলটা আলাদা একটা
         * কোয়েরিতে নেওয়া যায়, যেমন ReportEngine নেয়।
         *
         * ⛔ আর সারিগুলো **ব্যবসার সাথে বাড়ে**:
         * `HandLoanAccount::query()->open()->...->get()` — প্রতিটা
         * খোলা হাতধারের একটা করে সারি। ℹ কোডের মন্তব্য বলে
         * সংখ্যাটা দশে গোনা — আর সেটা একটা অনুমান, কোথাও বাঁধা নয়।
         *
         * ⚠️ তাই এটা তথ্য নয়, **ছাড়** — আর ছাড় গোনা হয়
         * ([[EveryExcuseWeGrantedIsCountedTest]])।
         */
        'finance.hand_loan.index' => 'যোগফলটা আলাদা কোয়েরিতে নিলে পাতা ভাগ করা যাবে; সারি বাড়ে খোলা হাতধারের সংখ্যায়',

        /*
         * ⭐ অনুমোদনের দুইটা পর্দা — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ দুইটা আলাদা কারণ, আর সেটা মেপে দেখা — একটাই কারণ
         * দুই জায়গায় লিখলে একটা মিথ্যা হত।
         */
        'approval.limit.index' => 'নীতির ছক — সারি বাড়ে প্রতিষ্ঠান কয়টা সীমা **সংজ্ঞায়িত** '
            .'করেছে তাতে (রোল × কাজ × শাখা), লেনদেনে নয় — `system_admin.role.index`-এর হুবহু একই আকার। '
            .'⛔ আর এটা একটা **অগ্রাধিকারের তালিকা**: সবচেয়ে নির্দিষ্ট সারিটা জেতে, '
            .'তাই পাতা ভাগ করলে দ্বিতীয় পাতার একটা সারি প্রথম পাতারটাকে ছাপিয়ে যেত — '
            .'আর পর্দাটা সত্যি বলেও ভুল বোঝাত',

        'approval.exception.index' => 'সীমা — পাতা ভাগ নয়, [[ApprovalExceptions::LOOK_AT]]। '
            .'সারিগুলো ধরন ধরে দলে বাঁধা আর প্রতিটা দলের মাথায় গোনা; পাতা ভাগ করলে '
            .'কাট পড়ত একটা ধরনের মাঝখানে আর মাথার গোনাটা মিথ্যা হয়ে যেত। '
            .'ⓘ সীমা + পর্দায় লেখা থাকে কতটা দেখা হয়েছে',

        // ⓘ কোম্পানি, নিজস্ব ঘর, রূপ আর রিপোর্টের সূচি এখন পাতা ভাগ করে (২৩-২৪ নভেম্বর ২০২৬); আমদানি তালিকা নয়, NOT_REALLY_A_LIST-এ
    ];

    /**
     * প্রতিটা তালিকার পর্দা হয় পাতা ভাগ করে, নয় কারণসহ ছাড় পেয়েছে।
     */
    public function test_every_list_screen_paginates(): void
    {
        $unbounded = [];

        foreach ($this->indexScreens() as $name => $route) {
            if (array_key_exists($name, self::NOT_REALLY_A_LIST)
                || array_key_exists($name, self::STILL_BEING_DONE)) {
                continue;
            }

            if ($this->paginates($route)) {
                continue;
            }

            $unbounded[] = $name.'  ['.$this->actionOf($route).']';
        }

        sort($unbounded);

        $this->assertSame([], $unbounded, implode("\n", [
            'এই পর্দাগুলো পুরো টেবিল একবারে আনে — ছয় মাস পরে পাতা খুলতে সময়',
            'লাগবে, আর মেমরি শেষ হলে ৫০০ আসবে।',
            '',
            'হয় ->get() কে ->paginate(50)->withQueryString() করুন আর ভিউতে',
            '<x-ui.pager :rows="$…" /> যোগ করুন, নয় NOT_REALLY_A_LIST-এ কারণসহ লিখুন।',
            '',
            '⚠️ paginate বসানোর পর ভিউটা আবার পড়ুন: count(), isEmpty(), sum(),',
            'reduce(), first() — paginator-এ ওগুলো কেবল এই পাতার কথা বলে।',
            '',
            ...$unbounded,
        ]));
    }

    /**
     * ছাড়ের তালিকায় মৃত নাম জমে থাকে না।
     *
     * ── কেন এটা আলাদা করে দেখা দরকার ────────────────────────────────
     * একটা পর্দা মুছে গেলে বা তার রুটের নাম বদলালে ছাড়ের সারিটা পড়ে
     * থাকত, আর পরের জন সেটা পড়ে ভাবতেন সিদ্ধান্তটা এখনো কারো কাজে
     * লাগছে। বাসি ছাড় কেবল আবর্জনা নয় — ওটা **ভুল ইতিহাস**।
     */
    public function test_the_exemption_list_names_only_screens_that_exist(): void
    {
        $known = array_keys($this->indexScreens());

        $stale = array_values(array_diff(
            [...array_keys(self::NOT_REALLY_A_LIST), ...array_keys(self::STILL_BEING_DONE)],
            $known,
        ));

        sort($stale);

        $this->assertSame([], $stale, implode("\n", [
            'ছাড়ের তালিকায় এমন পর্দার নাম আছে যা আর নেই — মুছে দিন:',
            ...$stale,
        ]));
    }

    /**
     * ছাড় পাওয়া পর্দা সত্যিই পাতা ভাগ করে না।
     *
     * ── কেন এই উল্টো দিকটাও দেখা হয় ─────────────────────────────────
     * কেউ একটা ছাড় পাওয়া পর্দায় পরে `paginate()` বসালে সারিটা এখানে
     * পড়ে থাকত, আর তাতে **কোনো পরীক্ষা ভাঙত না** — ছাড়ের তালিকা তো
     * কেবল বাদ দেয়। ফল: ফাইলটা বলত "এখানে ইচ্ছাকৃতভাবে পাতা ভাগ নেই",
     * অথচ কোডে আছে।
     *
     * একটা ছাড়ের তালিকা যদি নিজের দাবিটা যাচাই না করে, তবে সেটা
     * ডকুমেন্টেশন — আর ডকুমেন্টেশন পুরনো হয়, নিঃশব্দে।
     */
    public function test_no_exempt_screen_quietly_started_paginating(): void
    {
        $screens = $this->indexScreens();
        $contradicting = [];

        foreach (array_keys(self::NOT_REALLY_A_LIST) as $name) {
            if (isset($screens[$name]) && $this->paginates($screens[$name])) {
                $contradicting[] = $name;
            }
        }

        sort($contradicting);

        $this->assertSame([], $contradicting, implode("\n", [
            'এই পর্দাগুলো NOT_REALLY_A_LIST-এ আছে অথচ সত্যিই পাতা ভাগ করে।',
            'ছাড়টা আর সত্যি নয় — সারিটা মুছে দিন (আর কারণটা কোডের মন্তব্য',
            'থেকেও সরান, নাহলে মন্তব্যটা মিথ্যা বলবে):',
            ...$contradicting,
        ]));
    }

    /**
     * ⏳ তালিকাটা কেবল ছোট হয় — আর একদিন খালি।
     */
    public function test_nothing_is_still_waiting_to_be_done(): void
    {
        $screens = $this->indexScreens();
        $done = [];

        foreach (array_keys(self::STILL_BEING_DONE) as $name) {
            if (isset($screens[$name]) && $this->paginates($screens[$name])) {
                $done[] = $name;
            }
        }

        sort($done);

        $this->assertSame([], $done, implode("\n", [
            'এই পর্দাগুলোয় এখন পাতা ভাগ আছে — STILL_BEING_DONE থেকে নামগুলো',
            'মুছে দিন। তালিকাটা খালি হলে ধ্রুবকটাও মুছে ফেলুন, নাহলে পরের জন',
            'ভাববেন এখনো কাজ বাকি:',
            ...$done,
        ]));
    }

    /**
     * তালিকার পর্দাগুলো — রুট ধরে, ফাইল ধরে নয়।
     *
     * ── কেন রুট ────────────────────────────────────────────────────
     * যে `index()` কোনো রুটে বাঁধা নেই সেটা পর্দাই নয় — কেউ ওটা খুলতে
     * পারেন না। ফাইল ঘেঁটে ক্লাস খুঁজলে মৃত কোডও এই পাহারার আওতায় চলে
     * আসত, আর তখন ছাড়ের তালিকায় এমন নাম বসত যা কোনো ব্যবহারকারী
     * কোনোদিন দেখবেন না।
     *
     * @return array<string, Route>
     */
    private function indexScreens(): array
    {
        $screens = [];

        foreach (Router::getRoutes()->getRoutes() as $route) {
            $action = $route->getActionName();

            if (! str_ends_with($action, '@index')) {
                continue;
            }

            $name = $route->getName();

            if ($name === null) {
                continue;
            }

            $screens[$name] = $route;
        }

        /*
         * ⚠️ এই দাবিটা বাকি সব দাবির শর্ত।
         *
         * উপরের পরীক্ষাগুলো "খারাপ কিছু পাওয়া গেল না" দেখে পাশ করে।
         * রুট কোনো কারণে লোড না হলে তালিকাটা খালি আসত, আর **সবগুলোই
         * পাশ করত — অথচ একটা পর্দাও দেখা হয়নি**। যে পরীক্ষা জিনিসটা
         * অনুপস্থিত থাকলেও সবুজ, সেটা পরীক্ষা নয়।
         *
         * সংখ্যাটা আলগা (৫০), কারণ প্রশ্নটা "কয়টা পর্দা আছে" নয়,
         * "পর্দাগুলো আদৌ লোড হয়েছে কি না" — শক্ত সংখ্যা ধরলে প্রতিটা
         * নতুন পর্দায় এই টেস্ট ভাঙত, আর অগ্রগতিতে ভাঙা পাহারা কেউ রাখে না।
         */
        $this->assertGreaterThan(50, count($screens),
            'তালিকার পর্দাই খুঁজে পাওয়া যায়নি — এই ফাইলের পাহারাগুলো তখন কিছুই দেখছে না।');

        return $screens;
    }

    /**
     * এই পর্দাটা পাতা ভাগ করে কি না।
     *
     * ── তিন ধাপ, আর তিনটাই দরকার হয়েছে ─────────────────────────────
     * ১। `index()`-এর শরীরেই `paginate(` — সাধারণ ক্ষেত্র।
     * ২। একই ক্লাসের সহায়ক পদ্ধতিতে — যেমন খোলা মজুদের `entered()`,
     *    যেখানে কোয়েরিটা আলাদা করা হয়েছে যাতে যোগফলও একই ভিত্তি পায়।
     * ৩। ইনজেক্ট করা সেবার পদ্ধতিতে — যেমন ছাপার সারির
     *    `$this->queue->pending()`, যেখানে কোয়েরিটা সেবার নিজের।
     *
     * ⛔ আর এখানেই থামা, ইচ্ছাকৃতভাবে। চতুর্থ ধাপে গেলে টেস্টটা এমন
     * কিছু "প্রমাণ" করতে শুরু করত যা সে আসলে বোঝে না — একটা `paginate`
     * খুঁজে পাওয়া মানে **এই পর্দার তালিকাটা** পাতা ভাগ করছে, এমন নিশ্চয়তা
     * যত গভীরে যাওয়া যায় তত কমে।
     */
    private function paginates(Route $route): bool
    {
        $action = $route->getActionName();

        if (! str_contains($action, '@')) {
            return false;
        }

        [$class, $method] = explode('@', $action, 2);

        $body = $this->bodyOf($class, $method);

        if ($body === null) {
            return false;
        }

        if ($this->mentionsPaginate($body)) {
            return true;
        }

        // ২। একই ক্লাসের সহায়ক — `$this->entered()`
        preg_match_all('/\$this->(\w+)\s*\(/', $body, $ownCalls);

        foreach ($ownCalls[1] as $helper) {
            $inner = $this->bodyOf($class, $helper);

            if ($inner !== null && $this->mentionsPaginate($inner)) {
                return true;
            }
        }

        // ৩। ইনজেক্ট করা সেবা — `$this->queue->pending()`
        preg_match_all('/\$this->(\w+)->(\w+)\s*\(/', $body, $serviceCalls, PREG_SET_ORDER);

        foreach ($serviceCalls as [, $property, $called]) {
            $service = $this->typeOfProperty($class, $property);

            if ($service === null) {
                continue;
            }

            $inner = $this->bodyOf($service, $called);

            if ($inner !== null && $this->mentionsPaginate($inner)) {
                return true;
            }
        }

        return false;
    }

    /**
     * লেখাটায় সত্যিকারের `paginate(` আছে কি না — মন্তব্যের ভেতরেরটা নয়।
     *
     * ⚠️ এটা ছাড়া এই ফাইলের কাজটাই উল্টে যেত: ছাড় পাওয়া পর্দাগুলোর
     * মন্তব্যে **কেন পাতা ভাগ নেই** তা লেখা আছে, আর সেই ব্যাখ্যায়
     * `paginate` শব্দটা থাকে। তখন প্রতিটা ছাড় "পাতা ভাগ করে" বলে ধরা
     * পড়ত — অর্থাৎ ব্যাখ্যা লেখাটাই পাহারাটাকে অন্ধ করে দিত।
     */
    private function mentionsPaginate(string $body): bool
    {
        $code = preg_replace(
            ['#/\*.*?\*/#s', '#//[^\n]*#'],
            '',
            $body,
        );

        // a list paged by hand is paged too: `new LengthAwarePaginator(` over rows already read (Beauty's
        // ListsRows::rowsPage(), CRM's merged timelines) - a real page of 25-50 with its links, not a whole list
        return str_contains((string) $code, 'paginate(') || str_contains((string) $code, 'new LengthAwarePaginator(');
    }

    /**
     * ইনজেক্ট করা একটা ঘরের ধরন — না জানা গেলে null।
     */
    private function typeOfProperty(string $class, string $property): ?string
    {
        if (! class_exists($class) || ! property_exists($class, $property)) {
            return null;
        }

        $type = (new ReflectionProperty($class, $property))->getType();

        if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return null;
        }

        return $type->getName();
    }

    /**
     * একটা পদ্ধতির শরীর, সোর্স ফাইল থেকে — না পেলে null।
     */
    private function bodyOf(string $class, string $method): ?string
    {
        if (! class_exists($class) || ! method_exists($class, $method)) {
            return null;
        }

        $reflection = new ReflectionMethod($class, $method);
        $file = $reflection->getFileName();

        if ($file === false || ! is_readable($file)) {
            return null;
        }

        $lines = file($file);

        if ($lines === false) {
            return null;
        }

        return implode('', array_slice(
            $lines,
            $reflection->getStartLine() - 1,
            $reflection->getEndLine() - $reflection->getStartLine() + 1,
        ));
    }

    /** ভুলের বার্তায় পর্দাটা চেনানোর জন্য — `Controller@index`। */
    private function actionOf(Route $route): string
    {
        $action = $route->getActionName();
        $slash = strrpos($action, '\\');

        return $slash === false ? $action : substr($action, $slash + 1);
    }
}
