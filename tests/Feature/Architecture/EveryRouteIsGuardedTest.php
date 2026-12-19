<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use App\Core\Module\ModuleRegistry;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use ReflectionMethod;
use Tests\TestCase;

/**
 * প্রতিটা রুটে চাবি — প্ল্যান WP-0.2, §৯.৪-এর তিন নম্বর।
 *
 * ── কেন এই পাহারাটা লাগল ─────────────────────────────────────────────
 * অনুমতি দুই জায়গায় লেখা হয়: মেনুর সারিতে (কে সারিটা দেখবে) আর রুটে
 * (কে পর্দাটা খুলতে পারবে)। প্রথমটা ভুলে গেলে সারিটা সবার কাছে দেখা
 * যায় — চোখে পড়ে। **দ্বিতীয়টা ভুলে গেলে কিচ্ছু দেখা যায় না**, কারণ
 * মেনু ঠিকই লুকানো থাকে; শুধু ঠিকানাটা টাইপ করলেই পর্দা খুলে যায়।
 *
 * এটা কাল্পনিক নয়। এই টেস্ট লেখার সময়ই ধরা পড়ল মজুদ ইস্যুর পর্দা
 * (`inventory.stock.issue`) কোনো `only:` তালিকায় ছিল না — অর্থাৎ **যে
 * কেউ লগইন করলেই গুদাম থেকে মাল বের করে দিতে পারতেন**, আর সেটা সোজা
 * খতিয়ানে বসত উপহার বা মালিকের উত্তোলন হিসেবে।
 *
 * ── পাহারা দুই রকম, আর দুইটাই বৈধ ────────────────────────────────────
 * রুটে `can:` মিডলওয়্যার, অথবা পদ্ধতির ভেতরে `$this->authorize(...)`।
 * দ্বিতীয়টা লাগে যখন অনুমতিটা রেকর্ড দেখে ঠিক হয় — যেমন সংযুক্তি:
 * কোন ডকুমেন্টের কাগজ, সেটা না জেনে বলা যায় না কার অনুমতি লাগবে।
 * তাই টেস্টটা দুইটাই মানে, আর ভেতরের সহায়ক পদ্ধতিতে ডাকা হলেও ধরে।
 */
class EveryRouteIsGuardedTest extends TestCase
{
    /**
     * যেগুলোয় লগইনই লাগে না — আর কেন।
     *
     * তালিকাটা ছোট রাখা ইচ্ছাকৃত। প্রতিটা সারি একটা সিদ্ধান্ত, আর
     * সিদ্ধান্তের কারণ পাশেই লেখা থাকে।
     */
    private const OPEN_TO_THE_WORLD = [
        // ⭐ দোকানের কার্ড মেশিন (ECR) নিজে ডাকে — মানুষের লগইন নয় (মালিক, ১২ ডিসেম্বর ২০২৬: "সবভাবেই"; [[CardChargeService::asTerminal()]])
        'api.sales.api.card-terminals.next' => 'কার্ড মেশিন জিজ্ঞেস করে কোন অঙ্ক নেবে — ঠিকানার কোম্পানি আর চালু, সই-করা মেশিন মিললে, মেশিনের নিজের গোপন চাবিতে HMAC-SHA256 (X-ABOS-Signature, hash_equals) আর ৩০০ সেকেন্ডের সময়-সীমা, নইলে ৪০১/৪০৪; ফেরে কেবল সেই মেশিনের ১২০ সেকেন্ডের ভেতরের অঙ্ক আর বিল নম্বর, throttle:120,1',
        'api.sales.api.card-terminals.result' => 'কার্ড মেশিনের ফল (অনুমোদিত/বাতিল) — একই সই আর সময়-সীমা, বডি ৪ KB-র কম, অঙ্ক চার্জের সাথে ২ ঘরে মিলতে হবে, কেবল সেই মেশিনের নিজের অপেক্ষমাণ চার্জ বদলায়; টাকা খাতায় ওঠে না (তা ওঠে কাউন্টারের বিক্রিতে, can:sales.pos), throttle:120,1',
        // ⭐ অফিসের LiveKit নিজে জানায় কে এল-গেল (মিটিং, ২৪ নভেম্বর ২০২৬) — মানুষের লগইন নয়
        'api.messaging.livekit.webhook' => 'অফিসের কল-সার্ভারের খবর — আমাদের নিজের গোপন চাবির সই, ইস্যুকারী, সময় আর হুবহু বডির ছাপ মেলালে তবেই পড়া হয় '
            .'(LiveKitToken::webhookIsOurs); না মিললে 401, কিছু পড়া হয় না',
        // ⭐ অফিসের SMS ফোন (মালিকের "ঠিক আছে", নমুনা U1X687u5MkwVfEL7ci7MGv) — মানুষের লগইন নয়, ফোনের নিজের চাবি
        'api.sms-gateway.take' => 'অফিসের SMS ফোন বার্তা নেয় — মানুষের লগইন নয়, ফোনের নিজের চাবি (Bearer smsgw_…, ডাটাবেজে কেবল sha256); '
            .'চাবি না মিললে বা ফোন বন্ধ থাকলে 401, কেবল সেই ফোনের কোম্পানির সারি (AnSmsHadNoWayOutOfTheOfficeTest)',
        'api.sms-gateway.report' => 'একই ফোন জানায় পাঠানো হলো কি না — একই চাবি, কেবল নিজের নেওয়া সারির ফল বদলায় (AnSmsHadNoWayOutOfTheOfficeTest)',
        // ⭐ বিক্রয় বুদ্ধিমত্তার বাইরের দরজা (নমুনা v4 পর্দা ১৯–২১, মালিক ৫ ডিসেম্বর ২০২৬) — মানুষের লগইন নয়, ডিস্ট্রিবিউটরের সফটওয়্যার বা
        //   তাঁর ABOS-এর নিজের চাবি (Bearer abos_si_…, ডাটাবেজে কেবল sha256, [[AuthenticatesAnApiKey]]): চাবি না মিললে বা বাতিল হলে 401,
        //   চাবির কাজের তালিকার (scopes) বাইরে 403, কেবল চাবির কোম্পানি; প্রতিটা ডাক si_api_calls-এ লেখা, throttle 120/মিনিট
        // ⭐ ডিপোর মজুদ (পরিকল্পনার গ-৫; নমুনা v6 পর্দা ২৭ "POST মজুদ", মালিক ৭ ডিসেম্বর ২০২৬)
        // ⭐ ডিপোর সম্মতি (নমুনা v6-এর পর্দা ২৪, মালিক ৭ ডিসেম্বর ২০২৬) — খোলেন ডিপোর মালিক, এই কোম্পানিতে যাঁর লগইন নেই
        'sales_intel.consent.show' => 'ডিপোর মালিক দেখেন কোন কোম্পানি কী তথ্য চাইছে — চাবি ৪৮ অক্ষরের টোকেন (ডাটাবেজে কেবল sha256, রুটে আকার বাঁধা); '
            .'অজানা টোকেনে 404; খুললে কিছু বদলায় না; throttle 30/মিনিট (TheDepotSaysYesBeforeItsDataFlowsTest)',
        'sales_intel.consent.answer' => 'একই টোকেনে কেবল ঐ একটা চাবির সম্মতি বদলায় — "হ্যাঁ" (নাম, ফোন, টিক) বা বন্ধ; আর কিছু নয় (TheDepotSaysYesBeforeItsDataFlowsTest)',
        // ⭐ সার্ভিস S5 — গ্রাহকের মেরামতের অবস্থা পাতা (RepairDesk/RepairShopr-এর status portal); throttle:20,1; সার্ভিস বন্ধে ৪০৪
        // ⭐ সার্ভিসের ফাঁক ৯৩ — গ্রাহকের নিজের পাতা; সেটিং `service.portal.enabled` বন্ধে ৪০৪ (TheCustomerSeesAllTheirJobsTest)
        // ⭐ সার্ভিসের ফাঁক ১০৫ — অপেক্ষার ঘরের টিভি (TheReportShowsWhatWasQuotedButNotUsedTest)
        'service.track.form' => 'গ্রাহক জব নম্বর আর ফোন লিখে খোঁজেন — কেবল ফর্ম, কোনো ডেটা নয়',
        'service.track.find' => 'জব নম্বর আর জমার সময়ের ফোন দুইটাই মিললে তবেই সেই কার্ডের পাতায় পাঠায়; না মিললে কিছু বলে না',
        'service.track.show' => 'চাবি কার্ডের public_id (UUID, রুটে আকার মেলানো) — দেখায় কেবল ধাপ, তারিখ আর মোট; পাসকোড, টেকনিশিয়ান, টীকা নয়',
        'service.track.consent' => 'একই চাবিতে কেবল সেই কার্ডের প্রস্তাবে হ্যাঁ/না, আর কেবল সম্মতির অপেক্ষার ধাপে ([[JobWorkflow::consent()]])',
        'service.track.rate' => 'একই চাবিতে কাজ শেষে একবার ১–৫ মতামত; আর কিছু বদলায় না',
        'service.track.pickup' => 'একই চাবিতে কেবল সেই কার্ডের নিতে আসার সময় বাছা, প্রস্তুত ধাপে; ভিড়ের সীমা সার্ভারে, throttle-সহ ([[PickupSlots::book()]])',
        'service.track.photo' => 'একই চাবিতে কেবল সেই কার্ডের "গ্রাহককে দেখাও" অগ্রগতির ছবি; অন্য সংযুক্তি বা অন্য কাজের ছবি 404 (ফাঁক ১১৮)',
        // ⭐ CRM — লগইন নেই, লিংকের টোকেন বা কোম্পানির নিজের API চাবিই চাবি; CRM বন্ধে ৪০৪
        'api.crm.chat.send' => 'চ্যাটে দর্শকের বার্তা — উইজেটের টোকেন আর দর্শকের চাবি; কেবল ইনবক্সে বার্তা বসে, উইজেটের ঘণ্টার সীমা সারি তালা দিয়ে গোনা; throttle:20,1',
        'api.crm.track.beat' => 'ওয়েবসাইটের পাতা-দেখা — উইজেটের টোকেন, Origin উইজেটের সাইট, দর্শকের সম্মতি ছাড়া কিছু রাখে না; কেবল path; দর্শক আর উইজেটের ঘণ্টার সীমা উইজেটের সারি তালা দিয়ে গোনা; উত্তর সবসময় ২০৪; throttle:120,1',
        'api.crm.track.forget' => 'দর্শক "ভুলে যাও" — একই টোকেন, Origin আর নিজের চাবি; কেবল নিজের সারি মোছে; উত্তর সবসময় ২০৪; throttle:20,1',
        'api.crm.forms.submit' => 'ওয়েবসাইটের ফর্ম — চাবি ফর্মের ৪০ অক্ষরের টোকেন; সবাইকে একই ধন্যবাদ, কেবল লিড/অভিযোগ বসে, কিছু পড়া যায় না; throttle:20,1',
        // ⓘ 20 Dec 2026: the shop's own pages (20 rows) left this list for one door row - DOORS_THAT_CHECK_THEIR_OWN_KEY → OpensTheShopDoor
        // ⭐ ডিজিটাল কমার্স D2-২ (১৮ ডিসেম্বর ২০২৬) — খোলা দোকান (Shopify-র storefront/checkout); দরজা [[OpensTheShopDoor]]:
        //   দোকান খোলা না থাকলে, কোম্পানি বা কমার্স বন্ধ থাকলে ৪০৪; throttle:120,1 (ABuyerOrdersOnTheWebAndGetsALinkToPayTest)
        // ⭐ D3 (১৯ ডিসেম্বর ২০২৬) — গেটওয়ে; প্রমাণ গেটওয়ের সার্ভার আর সই/হ্যাশে, একবারই বসে (AnOnlinePaymentIsTrustedOnlyWhenTheGatewaySaysSoTest)
        'api.commerce.pay.return' => 'গেটওয়ে থেকে ক্রেতার ফেরা — চাবি আমাদের tran_id (আকার মেলানো); ব্রাউজারের কথা বিশ্বাস নয়: SSLCommerz-এ verify_sign হ্যাশ + validator API, bKash-এ আমাদের চাবিতে execute/query; একবারই বসে; throttle:60,1',
        'api.commerce.pay.ipn' => 'গেটওয়ের সার্ভারের খবর (IPN) — একই যাচাই আর একবারই-বসা; অচেনা tran_id-এ ৪০৪; throttle:600,1',
        'api.commerce.marketplace.hook' => 'D6ঘ — Shopify/WooCommerce-এর নতুন অর্ডার; চাবি ঠিকানার ৪০ অক্ষর আর দেহের HMAC-SHA256 সই, না মিললে 404/401; বসে কেবল জোড়ার দোকানের প্রকাশিত পণ্যে, জোড়ার গ্রাহকে, একই নম্বর একবারই; throttle:600,1',
        'api.commerce.courier.hook' => 'কুরিয়ারের খবর (D4) — চাবি ঠিকানার ৪০ অক্ষরের গোপন hook_token (অচেনায় ৪০৪) + চালকের সই/Bearer; খবরের ধাপ বিশ্বাস নয়, কুরিয়ারের সার্ভারে আবার জিজ্ঞেস; throttle:600,1',
        'commerce.storefront.robots' => 'গ্যাপ ২৫ — দোকানের robots.txt: খোলা নয় হলে কেবল Disallow: /, নইলে দোকানের চেনা নির্দেশ বা নিরাপদ ডিফল্ট; কোনো ক্রেতার তথ্য নয়; পড়া কেবল; throttle:60,1',
        // ⭐ সার্ভিস — অনলাইনে মেরামতের অনুরোধ (লগইন ছাড়া); কোম্পানি ঠিকানা থেকে, সুইচ বন্ধে ৪০৪; দেখা ৩০/মিনিট, জমা ৫/মিনিট আর ফোনে দিনে ৩টা খোলা ([[BookingDesk]])
        'up' => 'স্বাস্থ্য পরীক্ষা — লগইন থাকার আগেই উত্তর দিতে হয়, আর ডেটার কিছুই বলে না',
        'health' => 'গভীর স্বাস্থ্য পরীক্ষা — ডিপ্লয় আর নজরদারি লগইন ছাড়া ডাকে; উত্তরে কেবল ok/fail, চাবির বদলে throttle',
        'live.pulse' => 'রিয়েল-টাইম সিঙ্ক (মালিক, ১০ অক্টোবর ২০২৬) — খোলা পাতার "নতুন কিছু?"; সেশন ছুঁলে নিষ্ক্রিয় মানুষ চিরকাল লগইন থাকত, তাই লগইন নয়, পাতায় বসানো সই করা চাবি; উত্তরে কেবল সময়-চিহ্ন, throttle সহ ([[LiveStamp]])',
        'platform.signup' => 'Managio-র নিজে নিবন্ধনের পাতা (মালিক, ১৩ ডিসেম্বর ২০২৬) — লগইনের আগেই দেখতে হয়; কেবল ফর্ম, কোনো ডেটা নয়; ABOS_PLATFORM বন্ধে ৪০৪',
        'platform.signup.store' => 'নিজে নিবন্ধন — নতুন কোম্পানি ট্রায়ালে খোলে; throttle ৫/ঘণ্টা, ফাঁদ-ঘর, ইমেইল/মোবাইল অনন্য; কেবল নিজের নতুন কোম্পানি, অন্য কারো কিছু ছোঁয় না; ABOS_PLATFORM বন্ধে ৪০৪',
        'platform.request.store' => 'গ্রাহকের অনুরোধ — কেবল অপেক্ষার একটা সারি বসে, কিছু খোলে না (প্ল্যাটফর্মের অনুমোদন লাগে); throttle ৫/ঘণ্টা, ফাঁদ-ঘর; ABOS_PLATFORM বন্ধে ৪০৪',
        'login' => 'দরজাটাই',
        'login.store' => 'দরজাটাই; এখানে চাবির বদলে throttle',

        /*
         * দ্বিতীয় দরজা — একই ফর্ম, শান্ত নকশা (২ সেপ্টেম্বর ২০২৬)।
         *
         * `login`-এর মতোই খোলা, আর একই কারণে: এটাই ঢোকার পথ। জমা
         * নেওয়ার ঠিকানাও একই (`login.store`), তাই throttle-ও একই।
         *
         * দুইটা দরজার পার্থক্য কেবল নকশার — যিনি ABOS প্রথমবার দেখছেন
         * তিনি `login`, যিনি রোজ ঢোকেন তিনি এটা।
         */
        'login.calm' => 'পুরনো `/signin` ঠিকানা — `/login`-এর সেই একই লগইন পাতা (ওয়েলকাম পাতা মোছা, ৭ ডিসেম্বর ২০২৬)',

        /*
         * ⭐ ইমেইল বদলের নিশ্চিতকরণ — ২০ সেপ্টেম্বর ২০২৬।
         *
         * ── ⓘ কেন এটা খোলা থাকতেই হবে ───────────────────────────────
         * লিংকটা যায় **নতুন ঠিকানায়**, আর মানুষ সেটা খোলেন যেখানে তাঁর
         * ইমেইল আছে — অন্য ব্রাউজারে, ফোনে, বা অফিসের বাইরে। ⚠️ সেখানে
         * তিনি ABOS-এ লগইন করা নেই, আর `auth` বসালে দরজাটা ঠিক তাঁর
         * মুখেই বন্ধ হত যাঁর জন্য লিংকটা পাঠানো।
         *
         * ── ⓘ তাহলে চাবিটা কী ───────────────────────────────────────
         * টোকেনটাই চাবি: ঠিকানায় ৬৪ অক্ষরের এলোমেলো টোকেন, ডেটাবেসে
         * রাখা তার sha256, আর ৬০ মিনিট পরে সেটা মরে যায়
         * ([[ProfileController::confirmEmailChange()]])। ⚠️ পাতাটা কোনো
         * ব্যবসার ডেটা দেখায় না — কেবল "হলো" বা "লিংকটা পুরনো" বলে।
         */
        'profile.email.confirm' => 'ইমেইল বদলের নিশ্চিতকরণ — লিংকটা নতুন ঠিকানায় যায়, আর যিনি খোলেন '
            .'তিনি সংজ্ঞামতোই তখনো লগইন করা নন; চাবি হলো ৬০ মিনিটের টোকেন, আর পাতাটা কোনো ডেটা দেখায় না',

        /*
         * ⭐ গ্রাহকের হাতে যাওয়া কাগজটা — ২০ সেপ্টেম্বর ২০২৬।
         *
         * ── ⓘ কেন এই **একটাই** খোলা ─────────────────────────────────
         * মালিকের সিদ্ধান্ত: বিল বা রসিদ গ্রাহককে হোয়াটসঅ্যাপে পাঠানো
         * যাবে। ⚠️ গ্রাহকের ABOS-এ কোনো হিসাব নেই আর কোনোদিন হবেও না,
         * তাই `auth` বসালে দরজাটা ঠিক তাঁর মুখেই বন্ধ হত যাঁর জন্য
         * লিংকটা পাঠানো — ঠিক [[profile.email.confirm]]-এর মতোই।
         *
         * ── ⓘ তাহলে চাবিটা কী ───────────────────────────────────────
         * টোকেনটাই চাবি: ৬৪ অক্ষর (`random_bytes(32)`), রুটেই আকার বাঁধা,
         * আর ৩০ দিন পরে লিংকটা নিজে থেকে মরে যায়। নথির নম্বর বা ক্রমিক
         * কিছুই ওতে নেই, তাই পরেরটা আন্দাজ করার পথ নেই।
         *
         * ⛔ আর যা **খোলে না**: লিংকটা একটা মাত্র কাগজ আঁকে, কোনো সেশন
         * বানায় না, কোনো মেনু বা তালিকায় নিয়ে যায় না, আর মরা টোকেনে
         * ৪০৪ — "মেয়াদ শেষ" নয়, কারণ ওটাও একটা খবর।
         *
         * ⚠️ `paper.history` আর `paper.share` এই ছাড়ে **নেই**, আর থাকার
         * কথাও নয়: কে কখন কী ছেপেছে আর গ্রাহক খুলেছেন কি না — ওটা
         * আমাদের ভিতরের কথা। দুইটাই `auth`-এর ভিতরে
         * ([[routes/web.php]])।
         */
        /*
         * ⭐ অফারের মেইল বন্ধ (NEXUS-এর পর্যালোচনা R2, ২৭ নভেম্বর ২০২৬; Gmail/Yahoo-র ২০২৪-এর নিয়ম, RFC 8058) —
         * খোলেন গ্রাহক, যাঁর লগইন নেই; মেইল প্রোগ্রামের "Unsubscribe" বোতাম কুকি ছাড়াই POST করে।
         */
        'mail.unsubscribe' => 'অফারের মেইল বন্ধ — চাবি সই করা লিংক (signed); GET খুললে কিছু বদলায় না (কেবল বোতাম), POST কেবল ঐ একটা ঠিকানা ঐ কোম্পানির অফারের তালিকা থেকে বাদ দেয়, আর কিছু নয়',
        'paper.shared' => 'গ্রাহকের কাগজের গোপন লিংক — গ্রাহকের লগইন নেই আর হবেও না; চাবি হলো '
            .'৬৪ অক্ষরের টোকেন যা ৩০ দিনে মরে, আর পাতাটা ঐ একটা কাগজ ছাড়া কিছুতেই পৌঁছায় না',

        /*
         * ⛔ পাসওয়ার্ড ভুলে গেলে ফেরার পথ — ১৩ সেপ্টেম্বর ২০২৬।
         *
         * ── কেন চারটাই খোলা থাকতেই হবে ──────────────────────────────
         * ⓘ এই পথটার **পুরো কারণই** হলো মানুষটা ঢুকতে পারছেন না। একটা
         * অনুমতির চাবি চাইলে সেটা চাওয়া হত ঠিক তাঁর কাছে যাঁর কোনো
         * চাবি নেই — অর্থাৎ দরজাটা কোনোদিন খুলত না।
         *
         * ⚠️ চাবির বদলে এখানেও throttle, আর লগইনের চেয়ে **ঢিলা নয়**:
         * তিনটায় `throttle:10,1` (লগইনের সমান), আর চিঠি পাঠানোরটায়
         * আরও কড়া — `throttle:5,1`, কারণ ওটার প্রতিটা সফল ডাক একটা
         * ইমেইল বাইরে পাঠায় (mail bombing)। পুরো হিসাবটা
         * `routes/auth.php`-এ লেখা।
         *
         * ⭐ আর তালিকা-ফাঁস দুই ধাপেই বন্ধ: ঠিকানা থাকুক বা না থাকুক
         * একই বার্তা, আর টোকেন অচল হোক বা ব্যবহারকারী অচেনা — সেখানেও
         * একই বার্তা ([[PasswordResetController]])।
         */
        'password.request' => 'ফেরার পথের দরজা — যাঁর চাবি নেই তাঁর জন্যই',
        'password.email' => 'ফেরার পথ; চাবির বদলে throttle, আর লগইনের চেয়ে কড়া (৫/মিনিট)',
        'password.reset' => 'ফেরার পথ — চাবিটা ঠিকানার টোকেনেই; চাবির বদলে throttle',
        'password.store' => 'ফেরার পথ; টোকেনই প্রমাণ, আর চাবির বদলে throttle',

        /*
         * ⭐ নাম → কোড → নতুন পাসওয়ার্ড, লগইনের একই কার্ডে — মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬ (পর্দা ৬–৮)।
         * ⓘ খোলা থাকার কারণ লিংকের পথের সমান: মানুষটা ঢুকতে পারছেন না। চাবির বদলে throttle (পাঠানো লিংকের পথের একই থলে,
         * মিনিটে ৫), কোড ৫ মিনিটের, একবারের, পাঁচ ভুলে মরে, ক্যাশে কেবল bcrypt ছাপ ([[PasswordResetCodes]])।
         */
        'password.code.send' => 'ফেরার পথ — কোড পাঠানো; নাম থাকুক বা না থাকুক একই উত্তর, throttle:5,1 (লিংকের পথের একই থলে)',
        'password.code' => 'ফেরার পথ — কোডের পর্দা; কেবল সেশনের যাত্রা দেখায়, কিছু বদলায় না; throttle:30,1',
        'password.code.again' => 'ফেরার পথ — আবার পাঠানো; এক মিনিটের ফাঁক সার্ভারেও, throttle:5,1 (একই থলে)',
        'password.code.check' => 'ফেরার পথ — কোড মেলানো; কোড ৫ মিনিটের, একবারের, পাঁচ ভুলে মরে; throttle:10,1',
        'password.code.new' => 'ফেরার পথ — নতুন পাসওয়ার্ডের পর্দা; কেবল কোড মেলার ১০ মিনিটের মধ্যে, নইলে গোড়ায়; throttle:30,1',
        'password.code.store' => 'ফেরার পথ — নতুন পাসওয়ার্ড বসানো; কোড মেলার সেশন-প্রমাণ লাগে, কর্মীর দরজার সমান নিয়ম, ঢোকায় না; throttle:10,1',

        // ⭐ পাসওয়ার্ডের পরে কেবল ছয় অঙ্ক, একই কার্ডে (নমুনা, পর্দা ১২)
        'login.code' => 'দরজার দ্বিতীয় ধাপ — পাসওয়ার্ড মেলার পরে সেশনে অপেক্ষার মানুষ (৫ মিনিট); লগইনের একই throttle থলে আর একই তালা',
        'login.restart' => '"বদলান" — কেবল সেশনের অপেক্ষা আর তালার পর্দা মোছে, তালা নয়; throttle:30,1',
        // ⭐ আঙুল বা মুখ দিয়ে ঢোকা (নমুনা, পর্দা ৩, ১৭–২০; [[PasskeyService]])
        'login.passkey.options' => 'আঙুল/মুখের প্রশ্ন — ৩২ বাইট এলোমেলো, সেশনে দুই মিনিটের; নাম চায় না, কিছু বলে না; throttle:20,1',
        // ⭐ ফোনে QR দিয়ে ঢোকা — কম্পিউটারের দিক (নমুনা, পর্দা ২১–২২; [[QrSignIn]])
        'login.qr' => 'নতুন QR — ৩২ বাইট এলোমেলো চাবি, ক্যাশে কেবল sha256, ৬০ সেকেন্ড; চাবির হ্যাশ এই সেশনে বাঁধা; throttle:10,1',
        'login.qr.status' => 'QR-এর অবস্থা — কেবল এই সেশনের চাবি দেখে, সংখ্যা কেবল স্ক্যানের পরে; কিছু বদলায় না; throttle:90,1',
        'login.qr.finish' => 'QR-এর শেষ ধাপ — ফোনে সংখ্যা মিলিয়ে অনুমোদিত হলে একবারই (Cache::add); এই সেশনের চাবি ছাড়া কিছু নয়; লগইনের একই throttle থলে',
        'login.qr.cancel' => 'QR বন্ধ — কেবল এই সেশনের অপেক্ষা মোছে; throttle:30,1',
        'login.passkey' => 'আঙুল/মুখের উত্তর — W3C-র পুরো যাচাই web-auth/webauthn-lib-এ, প্রশ্ন একবারের (pull); লগইনের একই throttle থলে',
        // ⭐ Google · Microsoft · অফিসের SSO (নমুনা, পর্দা ১, ২৪, ২৫; [[SingleSignOn]]; সমন্বয়কের OK ৮ ডিসেম্বর ২০২৬, ছাদ ৬২৯→৬৩৬)
        'login.sso' => 'SSO-র বোতাম — নিজে কাউকে ঢোকায় না; state (৪৮ hex), PKCE S256 আর nonce বানিয়ে provider-এর পাতায় পাঠায়, state এই সেশনে বাঁধা; throttle:10,1',
        'login.sso.back' => 'provider-এর ফেরা — state সেশন আর টেবিল দুই জায়গায় মিলে একবারই (মিলেই মোছা, ১০ মিনিট), id_token-এর iss/aud/exp/nonce/tid যাচাই; মানুষ খোঁজা কেবল (কোম্পানি, provider, issuer, subject) জোড়ায়; দুই ধাপ আর তালা আগের মতো; লগইনের একই throttle থলে',
        // ⭐ অফিসের SSO, SAML 2.0 (সমন্বয়কের আদেশ, ৯ ডিসেম্বর ২০২৬; [[SamlController]], AnOfficeSignsInWithSamlTest)
        'login.saml.metadata' => 'SAML-এর SP মেটাডেটা — IdP-তে বসানোর প্রকাশ্য কাগজ (entity ID, ACS); কিছু বদলায় না, গোপন কিছু নেই; '
            .'কেবল চালু আর পূর্ণ SAML-এর কোম্পানিতে, নইলে ৪০৪; throttle:30,1',
        'login.saml.acs' => 'IdP-র উত্তর — IdP POST করে, মানুষের চাবি থাকা অসম্ভব; প্রমাণ কোম্পানির সনদে IdP-র সই (assertion-এ বাধ্যতামূলক), '
            .'audience/recipient, সময়, InResponseTo আমাদের খোলা অনুরোধ, assertion একবারই; কাউকে ঢোকায় না — ঢোকা ফেরার পাতায় সেশন মিলিয়ে; লগইনের throttle',
        // ⭐ লগইনের আমন্ত্রণ (নমুনা, ৯ ডিসেম্বর ২০২৬; [[InviteController]], AnInvitationLinkLetsANewPersonInTest)
        'invite.show' => 'আমন্ত্রণের লিংক খোলা — ৪৩ অক্ষরের (২৫৬-বিট) চাবি, টেবিলে কেবল sha256; খোলা না থাকলে (মেয়াদ/ব্যবহার/বাতিল/বন্ধ) একটাই কথা; কিছু বদলায় না, কাউকে ঢোকায় না; throttle:30,1',
        'invite.password' => 'আমন্ত্রণ থেকে নিজের পাসওয়ার্ড — খোলা লিংক লাগে, কর্মীর দরজার সমান নিয়ম, লিংক খরচ আর পাসওয়ার্ড একসাথে (একবারই), ঢোকায় না; ফেরার পথের একই throttle থলে (password-reset, 10,1)',
        'invite.sso' => 'আমন্ত্রণ থেকে Google/Microsoft/SSO জোড়া শুরু — খোলা লিংক লাগে; state/PKCE/nonce, ফেরার সময় লিংক তখনো খোলা, একই কোম্পানি আর মানুষ, জোড়া আর খরচ একসাথে; ঢোকায় না; throttle:10,1 (login-sso)',
        'sales.portal.login' => 'গ্রাহকের দরজা — গ্রাহক পোর্টালের লগইন পর্দা',
        'sales.portal.login.attempt' => 'গ্রাহকের দরজা; এখানেও চাবির বদলে throttle',
        'sales.scan' => 'কাগজের QR-এর দরজা (মালিক, ৩০ সেপ্টেম্বর ২০২৬) — নিজে কিছু দেখায় না, বদলায় না; কর্মী হলে ডেলিভারির পাতায়, গ্রাহক হলে পোর্টালে, কেউ না হলে দুই লগইনের বোতাম ([[DeliveryScanController::open()]])',
        'sales.qr' => 'সই-করা কাগজের QR (মালিক, ১ অক্টোবর ২০২৬) — নিজে কিছু দেখায় না, সই মিললে কেবল sales.scan-এ পাঠায়; ভুল বা বাতিল কাগজের টোকেনে ৪০৪ ([[QrScanController::open()]])',

        /*
         * Sanctum-এর নিজের রুট, আমাদের `routes/` ফাইলের কোনোটাতে নেই —
         * প্যাকেজটা নিজে নিবন্ধন করে (২ সেপ্টেম্বর ২০২৬, মোবাইল অ্যাপের
         * টোকেনের জন্য বসানো)।
         *
         * ইচ্ছাকৃতভাবেই খোলা, আর `login`-এর মতোই কারণে: এটার **কাজই**
         * লগইনের আগে একটা CSRF কুকি হাতে দেওয়া। লগইন লাগলে সেটা আর
         * কাউকে দেওয়া যেত না, আর ব্রাউজার-ভিত্তিক ক্লায়েন্ট কখনো
         * লগইনই করতে পারত না।
         *
         * ফোন এটা ব্যবহার করে না (সে Bearer টোকেনে চলে), কিন্তু রুটটা
         * প্যাকেজের সাথে আসে — সরাতে হলে Sanctum-এর নিজের কনফিগ বদলাতে
         * হয়, আর সেটা এই পরীক্ষার তালিকায় একটা সারির চেয়ে বেশি খরচ।
         */
        'sanctum.csrf-cookie' => 'Sanctum-এর নিজের রুট — লগইনের আগেই CSRF কুকি দেয়, তাই খোলা থাকতেই হয়',

        /*
         * ফোনের দরজা — `login`-এর মতোই খোলা, আর একই কারণে: এটাই ঢোকার
         * পথ, আর টোকেন পাওয়ার আগে কোনো টোকেন থাকে না।
         *
         * ⚠️ চাবির বদলে এখানেও throttle, আর সেটা ওয়েবের দরজার সমান
         * (`throttle:10,1`)। ঢিলা হলে আক্রমণকারী কেবল এই দরজাটাই
         * ব্যবহার করতেন — দুইটার একটাতে তালা মানে তালা নেই।
         *
         * যাচাইয়ের বাকি সবকিছু ওয়েবের সাথে ভাগ করা ([[CredentialCheck]]),
         * তাই নামের উপর তালা আর `login_history` দুই দরজাতেই সমান।
         */
        'api.auth.login' => 'ফোনের দরজাটাই; এখানেও চাবির বদলে throttle, ওয়েবের সমান',

        /*
         * ⚠️ টোকেন নবায়ন — দরজায় auth:sanctum নেই, কারণ ০.৪.৯ পর্যন্ত অ্যাপ refresh টোকেন body-তে পাঠায়, হেডারে
         * নয়; তাই প্রতিটা নবায়ন ৪০১ আর ৩০ মিনিট পরে প্রতিটা ফোন চুপ (মালিক, ৪ অক্টোবর ২০২৬)। পাহারা নিয়ামকে
         * ([[AuthController::refreshTokenFrom()]]): হেডার বা body-র টোকেন, `refresh` ক্ষমতা, মেয়াদ — access টোকেনে খোলে
         * না, ব্যবহার করা টোকেন দ্বিতীয়বার চলে না ([[ThePhoneFellSilentAfterHalfAnHourTest]])।
         */
        'api.auth.refresh' => 'নিজের টোকেন নবায়ন — নিয়ামক নিজে refresh টোকেন যাচাই করে (হেডার বা body), access টোকেনে খোলে না',
        // ⭐ ফোনের অ্যাপে Google/Microsoft/SSO (RFC 8252; সমন্বয়কের আদেশ ৯ ডিসেম্বর ২০২৬; ThePhoneSignsInWithGoogleOrMicrosoftTest)
        'api.auth.sso' => 'ফোনের SSO-র শেষ ধাপ — টিকিট ৫ মিনিটের, একবারের, অ্যাপের S256 challenge আর ফোনে বাঁধা (verifier ছাড়া খোলে না); জোড়া কেবল (কোম্পানি, provider, issuer, subject); বন্ধ/তালা/দুই ধাপ পাসওয়ার্ডের দরজার সমান, টিকিট খরচ কোড মেলার পরে; লগইনের একই throttle থলে',
        'api.auth.passkey.options' => 'ফোনের আঙুলের ছাপের প্রশ্ন (Android passkey) — লগইনের আগে, তাই টোকেন ছাড়া; নাম চায় না, কিছু ফেরায় না কেবল এলোমেলো প্রশ্ন আর এককালীন প্রশ্ন-আইডি (১২০ সেকেন্ড, একবার); ওয়েবের passkey-প্রশ্নের একই throttle (মিনিটে ২০)',
        'api.auth.passkey' => 'ফোনের আঙুলের ছাপের উত্তর → টোকেন — W3C-র পুরো যাচাই (চ্যালেঞ্জ, origin কেবল অ্যাপের সইয়ের ছাপ, RP-হ্যাশ, UV, সই, গণনা); বন্ধ অ্যাকাউন্ট আর কোম্পানির বন্ধ নীতি খোলে না; লগইনের একই throttle থলে',
        'login.app_sso' => 'ফোনের SSO-র শুরু, ফোনের browser-এ — নিজে কাউকে ঢোকায় না; state/PKCE/nonce বানিয়ে provider-এ পাঠায়, অ্যাপের challenge আর ফোন এই সেশনে বাঁধা; throttle:10,1 (login-sso)',

        /*
         * ⚠️ সংস্করণের প্রশ্ন টোকেন ছাড়া — চুক্তি §৬। যে বিল্ড লগইনই করতে
         * পারে না, তাকেই বলা দরকার সে পুরনো। কেবল .env-এর মান, ব্যবসার ডেটা নয়।
         */
        'api.app.version' => 'লগইনের আগের সংস্করণ-প্রশ্ন; কেবল .env-এর মান, throttle সহ',

        // ⓘ ফোনের ক্র্যাশের খবর — লগইনের আগেও ভাঙে; কেবল ভুলের খাতায় লেখে, কিছু ফেরায় না; throttle আর আকারের সীমা সহ
        'api.app.crash' => 'ফোনের ক্র্যাশের খবর; কেবল লেখে, কিছু ফেরায় না; throttle:10,1 আর ঘরের আকারের সীমা',
        'api.notification-callbacks' => 'প্রোভাইডারের ফেরত-খবর (রসিদ, bounce) — প্রোভাইডার লগইন ছাড়া ডাকে; পাহারা HMAC স্বাক্ষর আর ৫ মিনিটের সময়-সীমা, throttle:60,1, কিছু ফেরায় না',
        // ⭐ Meta-র WhatsApp webhook (বার্তার পথ, নমুনা HUXqpfhxng8823eEFrvH54 ট্যাব ঘ) — Meta লগইন ছাড়া ডাকে
        'api.notification.whatsapp_webhook.verify' => 'Meta-র webhook যাচাই (GET) — কেবল ঠিকানার কোম্পানির নিজের verify token মিললে challenge ফেরে, নইলে ৪০৩; কোনো ডেটা নয়, throttle:30,1',
        'api.notification.whatsapp_webhook' => 'Meta-র ফেরত-খবর (পাঠানো/পৌঁছেছে/পড়েছে/ব্যর্থ, লেখার অনুমোদন) — পাহারা X-Hub-Signature-256 (ঠিকানার কোম্পানির app secret-এ HMAC-SHA256, hash_equals), নইলে ৪০৩; কেবল সেই কোম্পানির নিজের নম্বর/অ্যাকাউন্টের ঘটনা, throttle:300,1, কিছু ফেরায় না ([[WhatsAppWebhookController]])',

        /*
         * প্রথম দরজা — একদম নতুন ইনস্টলের একমাত্র প্রবেশপথ
         * (৩ সেপ্টেম্বর ২০২৬)।
         *
         * ⚠️ **এই দুইটা সারি "পাহারা তুলে নেওয়া" নয়, ঘোষণা** — "এটা
         * ইচ্ছাকৃত, দুর্ঘটনা নয়"। আসল পাহারাটা কোডে, আর সেটা চাবির নয়,
         * **সময়ের**: `users` টেবিলে একটাও সারি বসে গেলে দুইটা রুটই
         * চিরতরে ৪০৪ ([[SetupController]])।
         *
         * অর্থাৎ দরজাটা চিরকাল খোলা নয় — খোলা থাকে কেবল সেই ফাঁকটুকু
         * সময়, যখন `migrate` হয়ে গেছে কিন্তু একজনও ব্যবহারকারী নেই।
         * ওই অবস্থায় লুকানোর মতো কিছুই থাকে না, কারণ ডাটাবেসে কিছুই
         * নেই।
         *
         * ⓘ দুইটা অনুরোধ একই মুহূর্তে এলে সেটা থামায় ডাটাবেস, throttle
         * নয় ([[FirstRun::open]]) — throttle হারের সীমা, পারমাণবিকতা নয়।
         */
        /*
         * ⭐ অ্যাপের ভিতরের ওয়েব-জানালার দরজা — ১৩ অক্টোবর ২০২৬ (মালিক: "web e na dhuke jar jar kaj 100% app ei korte pare")।
         * ⓘ `profile.email.confirm`-এর মতোই: জানালাটা সংজ্ঞামতোই তখনো লগইন করা নয়, আর চাবিটাই চাবি — ২৫৬-বিটের, সার্ভারে কেবল
         * sha256, ৬০ সেকেন্ড, একবার, হ্যান্ডসেটের হেডারে বাঁধা; খরচের আগে কোনো ডেটা নয় ([[WebHandoffController]])।
         */
        'web_handoff' => 'অ্যাপের ভিতরের ওয়েবের একবারের চাবি — ৬০ সেকেন্ড, একবার, মানুষ+হ্যান্ডসেট+কোম্পানি+শাখায় বাঁধা; চাবির বদলে throttle:20,1',

        'system_admin.setup.show' => 'প্রথম দরজা — `users` খালি থাকলেই খোলে, একটাও বসলে ৪০৪',
        'system_admin.setup.store' => 'প্রথম দরজাটাই; এখানেও চাবির বদলে throttle, লগইনের সমান',
    ];

    /**
     * মোবাইল অ্যাপের সিঙ্ক দরজা — লগইন লাগে, কিন্তু দরজায় চাবি নয়।
     *
     * ── কেন এগুলো আলাদা, আর কেন এটা ছাড় নয় ────────────────────────
     * মালিকের সিদ্ধান্ত (২ সেপ্টেম্বর ২০২৬): **এক অ্যাপ সবার জন্য** —
     * মালিক, কর্মী, গ্রাহক, সরবরাহকারী; যে যার রোল অনুযায়ী।
     *
     * তাই "এই দরজাটা কে খুলতে পারবে" প্রশ্নটাই এখানে ভুল প্রশ্ন। সবাই
     * একই দরজা দিয়ে ঢোকেন; **পার্থক্যটা ভেতরে, কে কী পান তাতে**।
     *
     * ছাঁকনিটা এক ধাপ গভীরে, প্রতিটা [[SyncsToDevices]] হ্যান্ডলারে:
     * সে `$user` পায় আর নিজের রেকর্ডগুলো তাঁর অনুমতি ধরে ছাঁকে —
     * `CustomerSync::pull()` যেমন `customer.view` না থাকলে খালি তালিকা
     * ফেরত দেয়, ওয়েবের পর্দাটা যে চাবি চায় ঠিক সেটাই।
     *
     * ── দরজায় একটা চাবি বসালে কী ভাঙত ──────────────────────────────
     * তিনটা জিনিস। এক, `{module}` চলকটা রুটে বসে — একটা স্থির `can:`
     * চাবি সব মডিউলের জন্য এক হত, অর্থাৎ যিনি বিক্রয় দেখতে পান তিনি
     * মজুদের সিঙ্কও পেতেন। দুই, গ্রাহকের কোনো কর্মী-অনুমতি নেই এবং
     * থাকার কথাও নয়, তাই তিনি নিজের বকেয়াও সিঙ্ক করতে পারতেন না।
     * তিন, ছাঁকনিটা তখন **দুই জায়গায়** থাকত — দরজায় আর হ্যান্ডলারে —
     * আর একদিন দুইটা অমিল হত।
     *
     * ⚠️ `sync.conflicts` এই তালিকায় **নেই**, ইচ্ছে করে: ওই সারিতে
     * ফোনের ও সার্ভারের দুইটা রূপই থাকে, তাই ওটার দরজায় সত্যিই একটা
     * চাবি আছে (`governance.audit.view`)।
     */
    /**
     * ⭐ নিজের চাবি নিজে মেলায় এমন দরজা — রুটপ্রতি নয়, দরজাপ্রতি একটা সারি (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "ক-১")।
     *
     * ⓘ আগে প্রতিটা রুট OPEN_TO_THE_WORLD-এ আলাদা সারি হত, একই কারণ এগারোবার (`api.open.*` ৪, `api.scim.*` ৭), আর CRM-এর
     *   খোলা API এলে আরও পাঁচ। অথচ পাহারা একটাই: middleware চাবি না মিললে ৪০১, ক্ষমতা না থাকলে ৪০৩, কোম্পানি বন্ধে ৪০৩,
     *   তারপর প্রসঙ্গ চাবি থেকে। সারি গুনলে দরজার সংখ্যা নয়, রুটের সংখ্যা বাড়ত।
     *
     * ⛔ নিয়ম ঢিলা নয়, জায়গা বদল: দরজাটা এখানে থাকলে তবেই রুটটা ছাড় পায়, আর পাশের টেস্টটা (দ্বিতীয় ঘর) দরজা খুলে
     *   প্রমাণ করে যে চাবি ছাড়া, অচেনা চাবি, বাতিল চাবি, ভুল ক্ষমতা আর বন্ধ কোম্পানিতে পরের ধাপে যাওয়া হয় না — আর
     *   দরজার পেছনের **প্রতিটা** রুট চাবি ছাড়া সত্যিই ৪০১ দেয়। সেই টেস্ট না থাকলে বা দরজার নাম না ধরলে এখানেই লাল
     *   ([[test_every_key_door_is_proved_by_its_own_test()]])। দরজার রুট অন্য কোনো ছাড়ের তালিকায় থাকলেও লাল।
     *
     * ⓘ চতুর্থ ঘর `true` = সাধারণ দরজা: রুট আসে মডিউল থেকে, প্রতিটার নিজের ধরন (`TokenDoor:<ধরন>`); তখন দরজার নিজের রুট না
     *   থাকলেও চলে, কিন্তু রুটে বসা **প্রতিটা ধরন** দরজার চুক্তি মানবে, কারণ লিখবে, আর কোনো টেস্ট ধরনটার নাম ধরে ৪০৪ দেখবে
     *   (মেয়াদ-পেরোনো/বাতিল টোকেন) — [[test_every_token_door_kind_is_proved()]]।
     *
     * @var array<class-string, array{0: string, 1: class-string, 2: int, 3?: bool}> দরজা => [কারণ, প্রমাণের টেস্ট, না-উত্তর, সাধারণ?]
     */
    private const DOORS_THAT_CHECK_THEIR_OWN_KEY = [
        \App\Http\Middleware\AuthenticatesCompanyKey::class => [
            'বাইরের সফটওয়্যার কোম্পানির নিজের API চাবি দিয়ে ডাকে (Bearer mgo_…, ডাটাবেজে কেবল sha256) — মানুষের লগইন নয়; '
            .'চাবি না মিললে বা বাতিল হলে ৪০১, ক্ষমতা (read/scim) না থাকলে বা কোম্পানি বন্ধে ৪০৩, প্ল্যাটফর্ম বন্ধে ৪০৪; '
            .'প্রসঙ্গ চাবি থেকেই, চাবিপ্রতি মিনিটের সীমা',
            \Tests\Feature\Core\ACompanyKeyDoorRefusesWithoutItsKeyTest::class,
            401,
        ],
        // ⭐ 20 Dec 2026: Sales Intel's outside software - its key door instead of one excuse row per address (−6)
        \App\Modules\SalesIntel\Http\Middleware\AuthenticatesAnApiKey::class => [
            'Outside software (a distributor\'s or the company\'s own) reads codes and sends day entries and depot stock - its own API key '
            .'(Bearer abos_si_…, kept only as sha256, revoked = gone); no or unknown key 401, a depot that has not said yes 403, a daily '
            .'send limit 429; the company comes from the key, the group picks its company (closed company or module off = refused); '
            .'scopes per address, a distributor\'s key sees only its own, sends need an Idempotency-Key and wait for approval; every call logged',
            \Tests\Feature\Modules\SalesIntel\Connect\AnApiKeyDoorShutsEveryExtAddressWithoutItsKeyTest::class,
            401,
        ],
        // ⭐ 20 Dec 2026: the repair shop's open pages with a company code in the address - one door instead of 13 rows (−12)
        \App\Modules\Service\Http\Middleware\OpensTheRepairDoor::class => [
            'The repair shop\'s open pages: online booking (form, from the shop\'s QR, the customer\'s own booking by its random key - change, '
            .'cancel), the customer\'s own page (a one-time code to the phone, then only that phone\'s jobs), the public price list and the '
            .'waiting-room screen (its own kiosk key) - the key is the company code (pattern checked); unknown code, a suspended or closed '
            .'company or Service off = 404, the same answer for all; then each page asks its own switch (booking, portal, public prices); '
            .'named throttles, sends at most 5 a minute',
            \Tests\Feature\Modules\Service\ARepairDoorShutsEveryOpenPageWithoutAnOpenCompanyTest::class,
            404,
        ],
        // ⭐ কমার্স (ক-২, ক-৩) — দোকান আগে চেনে [[OpensTheShopDoor]], তারপর এই দরজা
        \App\Modules\Commerce\Http\Middleware\ChecksTheShopsOwnKey::class => [
            'হেডলেস দোকান, শুধু পড়া (দোকানের নাম, তাক, পণ্য, পাতা) — দোকানের নিজের চাবি (X-Storefront-Key বা Bearer, খাতায় কেবল '
            .'sha256, hash_equals); দোকানে চাবি না থাকলে API-ই নেই (৪০৪), না মিললে ৪০১; দেখায় কেবল অতিথি যা দেখেন; throttle:60,1',
            \Tests\Feature\Modules\Commerce\AShopKeyDoorShutsTheHeadlessShopWithoutItsKeyTest::class,
            401,
        ],
        // ⭐ 20 Dec 2026 (CO, shop PWA): the open shop's pages - the shop door instead of one excuse row per page (−19 excuses)
        \App\Modules\Commerce\Http\Middleware\OpensTheShopDoor::class => [
            'The open shop (Shopify storefront): front page, browse, product, reviews, own pages, pickup points, compare, sitemap, feed '
            .'(XML/CSV, its own 40-character secret), pictures (only this shop\'s published goods, its logo/banner), the buyer\'s sign-in '
            .'(the code goes only to a known phone, the same answer either way), checkout (honeypot, prices and stock checked again on the '
            .'server, throttle commerce-checkout), the trade quote, the ads consent, and the shop app (manifest, icon, worker, offline page: '
            .'the shop name and colour only) - the key is the shop public_id (UUID, pattern checked); a shop not live, a closed or '
            .'suspended company, Commerce off or not licensed = 404; the company and branch come from the shop; every page has its own '
            .'named throttle under the group\'s 120 a minute',
            \Tests\Feature\Modules\Commerce\AShopDoorShutsEveryShopPageUnlessTheShopIsLiveTest::class,
            404,
        ],
        \App\Modules\Commerce\Http\Middleware\RequiresTheShopsBuyer::class => [
            'দোকানের লগইন করা ক্রেতার নিজের পাতা — অর্ডার, ঠিকানা, বিল, কার্ট, পছন্দ, রিভিউ, প্রশ্ন, দর, সাবস্ক্রিপশন, অফারের হ্যাঁ/না; '
            .'সেশনের ক্রেতা না থাকলে (বা গ্রাহক বন্ধ, অন্য শাখায় সরা, প্রতিষ্ঠানের বন্ধ লোক) ৪০৩, নিজের পাতা আর লগআউটে লগইনের পাতায়; '
            .'প্রতিটা সারি নিজের গ্রাহক-id ধরে ছাঁকা, অন্যেরটায় ৪০৪',
            \Tests\Feature\Modules\Commerce\ABuyerDoorShutsEveryAccountPageWithoutTheBuyerTest::class,
            403,
        ],
        // ⭐ টোকেন-লিংকের দরজা (CO-র "খ") — কোটেশন, জরিপ, বুকিং, ইভেন্ট, ভাগ করা কাগজ, পেমেন্ট লিংক, মেরামতের খোঁজ…
        // ⭐ CRM খ-৩ — গ্রাহক-পোর্টালের অভিযোগ-ডেস্ক: CUSTOMER_PORTAL-এর ৮ সারি থেকে এই ১টা দরজা
        \App\Modules\Crm\Http\Middleware\OpensTheSupportDeskForItsCustomer::class => [
            'গ্রাহক-পোর্টালের নিজের অভিযোগ আর জ্ঞানভান্ডার — `auth:portal` আর পোর্টাল খোলা থাকার পরে; প্রসঙ্গ গ্রাহকের কোম্পানি/শাখা, '
            .'CRM-এর অতিথির দরজা বন্ধে ৪০৪; প্রতিটা সারি নিজের গ্রাহক-id ধরে ছাঁকা, অন্যেরটায় ৪০৪; কেবল প্রকাশিত, গ্রাহকের লেখা',
            \Tests\Feature\Crm\ASupportDeskDoorShutsThePortalWhenCrmIsClosedTest::class,
            404,
        ],
        // Beauty digital (19 Dec 2026): a brand's public booking pages - the brand door instead of one excuse row per page
        \App\Modules\Beauty\Http\Middleware\OpensTheBrandDoor::class => [
            'Beauty brand booking pages (brand, branch, free times, hold, the booking in this browser, the phone code) - the key is the '
            .'brand slug (pattern checked); an unknown or inactive brand, a closed or suspended company, Beauty off or not licensed = 404; '
            .'the company comes from the brand; shows only what the brand sells online; holds need the phone code; named throttles; '
            .'the customer\'s own page (/me) also needs a phone-code session of this company (RequiresTheProvedPhone) and finds every row by '
            .'that customer\'s id (another\'s booking = 404); the sign-in code goes only to a known phone, with the same answer either way; '
            .'the shop (/me/shop) only places an order for that customer, priced by us, paid at the company gateway through a pay link; '
            .'the brand app (manifest, icon, worker, offline page) shows only the brand name and colour',
            \Tests\Feature\Modules\Beauty\ABeautyDoorShutsItsPublicPagesWithoutALiveKeyTest::class,
            404,
        ],
        \App\Http\Middleware\TokenDoor::class => [
            'লগইন ছাড়া লিংকের পাতা — চাবি লিংকের এলোমেলো টোকেন (আকার মেলানো), ধরন নিজে খোঁজে আর মেয়াদ-বাতিল-বন্ধ দেখে; '
            .'কোম্পানি বন্ধ/স্থগিত, শাখা বন্ধ, মডিউল বন্ধ বা লাইসেন্সে নেই হলে ৪০৪; সব না-উত্তর ৪০৪, কোন টোকেন আছে তা জানা যায় না',
            \Tests\Feature\Core\ATokenDoorOpensOnlyForALiveTokenTest::class,
            404,
            true,
        ],
    ];

    private const TOKEN_SYNC = [
        'api.sync.capabilities' => 'এই সার্ভার কী সিঙ্ক করে — তালিকাটাই, কোনো ব্যবসার ডেটা নয়',
        'api.sync.push' => 'ছাঁকনি হ্যান্ডলারে: acceptsPush() আর মডিউলের নিজের নিয়ম',
        'api.sync.pull' => 'ছাঁকনি হ্যান্ডলারে: প্রতিটা pull() ব্যবহারকারীর অনুমতি ধরে ছাঁকে',
        'api.sync.pull-complete' => 'কেবল এই ডিভাইসের নিজের ওয়াটারমার্ক এগোয়, কোনো ডেটা যায় না',
        'api.sync.last-sync' => 'কেবল এই ডিভাইসের নিজের সময়, কোনো ডেটা নয়',

        /*
         * নবায়ন ও বেরোনো — ব্যবহারকারীর **নিজের সেশন** নিয়ে, কোম্পানির
         * ডেটা নিয়ে নয়। ঠিক যে কারণে `logout` আর `profile`
         * ANY_SIGNED_IN_USER-এ আছে।
         *
         * ⚠️ তবু এদের নিজস্ব পাহারা আছে, আর সেটা এই তালিকার বাকিদের
         * চেয়ে কড়া: নবায়ন `refresh` ক্ষমতা চায়, অর্থাৎ একটা access
         * টোকেন দিয়ে নিজেকে চিরকাল নবায়ন করা যায় না। (নবায়ন এখন OPEN_TO_THE_WORLD-এ — কারণ সেখানে।)
         */
        'api.devices.push_token' => 'নিজের ফোনে নিজের FCM টোকেন — সারিটা এই ব্যবহারকারীর এই deviceId-র, অন্যেরটায় ৪০৪',
        'api.auth.logout' => 'নিজের টোকেন বাতিল — ঢুকতে পারলে বেরোতেও পারতে হবে',
        // ⭐ ফোনের অ্যাপ PIN (নমুনা, পর্দা ২৩; [[AppPin]]; সমন্বয়কের OK ৮ ডিসেম্বর ২০২৬, ছাদ ৬২৯→৬৩৬)
        'api.auth.pin.store' => 'নিজের ফোনের PIN বসানো — ফোন টোকেনের নিজের নাম থেকে, আবার পাসওয়ার্ড, কেবল দুই ধাপ পেরোনো ফোনে, কেবল bcrypt ছাপ; abilities:app; throttle:10,1',
        'api.auth.pin.check' => 'নিজের ফোনের PIN মেলানো — ফোন টোকেনের নাম থেকে, সারি তালা দিয়ে গোনা, ৫ ভুলে এই ফোনের দুই টোকেন বাতিল; abilities:app; throttle:10,1',
        'api.auth.pin.destroy' => 'নিজের ফোনের PIN সরানো — ফোন টোকেনের নিজের নাম থেকে, কেবল নিজের সারি; abilities:app; throttle:10,1',
        // ⭐ ফোনের "আমি" পাতায় আঙুলের ছাপ চালু করা ([[PhonePasskeyController]]; মালিকের ok ১০ ডিসেম্বর ২০২৬, ছাদ ৬৪৫→৬৪৭)
        'api.auth.passkey.add.options' => 'নিজের ফোনে নতুন আঙুলের চাবির প্রশ্ন — কোম্পানির নীতি বন্ধ হলে ৪০৩, আবার পাসওয়ার্ড (ভুলে ৪২২), কেবল কর্মীর টোকেন (নইলে ৪০৩), প্রশ্ন এককালীন; abilities:app; throttle:10,1',
        'api.auth.passkey.add' => 'নিজের ফোনের নতুন আঙুলের চাবি জমা — W3C-র পুরো যাচাই (চ্যালেঞ্জ একবারের, origin কেবল অ্যাপের সইয়ের ছাপ), কেবল নিজের নামে, এককালীন প্রশ্ন-আইডি না মিললে ৪২২; abilities:app; throttle:10,1',

        /*
         * নোটিশ — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ ছয়টা দরজাই ব্যবসার ডেটা দেয় না — দেয় **তাঁর নিজের
         * নোটিশ**, আর নেয় তাঁর নিজের পড়া ও সই।
         *
         * ⛔ কর্মীর চাবি চাইলে গ্রাহক আর সরবরাহকারী — যাঁদের সে চাবি
         * নেই — নিজেদের নোটিশও পড়তে পারতেন না। ⚠️ এক অ্যাপ সবার
         * জন্য, আর কে কী দেখবেন তা রেকর্ড ধরে ঠিক হয়, দরজা ধরে নয়।
         *
         * ⓘ ছাঁকনিটা এক ধাপ ভেতরে: [[NoticeAudience]] প্রতিটা অনুরোধে
         * মিলিয়ে দেখে নোটিশটা এই মানুষটার কি না — না হলে ৪০৪।
         */
        'api.notices.index' => 'নিজের নোটিশ — ছাঁকনি NoticeAudience-এ',
        'api.notices.bar' => 'নিজের বারের নোটিশ — একই ছাঁকনি',
        'api.notices.read' => 'নিজের পড়ার দাগ — অন্যের নোটিশে ৪০৪',
        'api.notices.acknowledge' => 'নিজের সই — লক্ষ্যের বাইরে হলে ৪০৪',

        /*
         * ⭐ ফোনের ঘণ্টা — ৬ অক্টোবর ২০২৬ (মালিক: "Notification icon dibe ekta")। ⓘ ওয়েবের `notifications.open` আর
         * `read-all`-এর একই নিয়ম: নিজের খবর, মালিকানা [[NotificationService::markRead()]]-এ যাচাই, অন্যেরটায় ৪০৪;
         * চাবি চাইলে গ্রাহক আর সরবরাহকারী নিজেদের খবরও দেখতে পেতেন না।
         */
        'api.notifications.index' => 'নিজের ঘণ্টার খবর — কেবল এই মানুষটার, এই কোম্পানির',
        'api.notifications.read-all' => 'নিজের ঘণ্টা খালি করা',
        'api.notifications.read' => 'নিজের খবরে পড়ার দাগ — অন্যেরটায় ৪০৪',
        'api.notifications.unread-count' => 'নিজের না-পড়া গোনা — ফোনের ব্যাজ (বিজ্ঞপ্তি ব্যবস্থাপনা, ধাপ ১)',
        'api.notifications.archive' => 'নিজের খবর আর্কাইভে — অন্যেরটায় ৪০৪',
        'api.notifications.show' => 'নিজের খবরের বিস্তারিত — অন্যেরটায় ৪০৪; কাগজ নাগালে না থাকলে ঠিকানা নয়',
        'api.notification-preferences.show' => 'নিজের বিজ্ঞপ্তির পছন্দ পড়া',
        'api.notification-preferences.update' => 'নিজের বিজ্ঞপ্তির পছন্দ বদল — দায়িত্বপ্রাপ্ত কেবল এই কোম্পানির সহকর্মী',

        /*
         * পর্দার দুইটা — পাঠকের কাজ, লেখকের নয়।
         *
         * ⓘ সরালে কেবল **নিজের** পর্দা থেকে সরে, আর সই দেন যাঁর
         * উপর নিয়মটা খাটে। ⛔ লেখার চাবি চাইলে গুদামের কেউ নিজের
         * সইটাই দিতে পারতেন না, আর সংখ্যাটা চিরকাল শূন্য থাকত।
         */
        'system_admin.notice.dismiss' => 'নিজের বার থেকে সরানো — NoticeAudience মিলিয়ে দেখে',
        'system_admin.notice.sign' => 'নিজের সই — লক্ষ্যের বাইরের কেউ দিতে পারেন না',

        /*
         * "আমি কে, আর আমি কী দেখব" — অ্যাপের প্রথম প্রশ্ন
         * (৪ সেপ্টেম্বর ২০২৬)।
         *
         * ⓘ `logout` আর `profile`-এর মতোই: **কোনো ব্যবসার ডেটা দেয় না**,
         * কেবল নিজের পরিচয় আর কোন সারিগুলো দেখানো যাবে। আলাদা অনুমতি
         * চাওয়া মানে ঢুকতে পারা মানুষকে নিজের নাম জানতে বাধা দেওয়া।
         *
         * ⚠️ আর যা যায় তা **"কী দেখানো যাবে", "কী করা যাবে" নয়** —
         * উত্তরটা ফোনের ভিতরে বসে, আর ফোনটা ব্যবহারকারীর হাতে। কোনো
         * দরজার পাহারা এর উপর দাঁড়ায় না; প্রতিটা দরজা নিজে নিজের
         * অনুমতি দেখে, ওয়েবে আজ যেমন দেখে।
         *
         * ⓘ পাহারা তবু দুইটা: `auth:sanctum`, আর `abilities:app` —
         * তাই চুরি যাওয়া refresh টোকেনে এটা খোলে না।
         */
        'api.me' => 'নিজের পরিচয় ও মেনু — ব্যবসার ডেটা নয়, আর abilities:app চায়',
        // ⭐ প্রোফাইল মেনু — নিজের ছবি আর নিজের ফোন (অ্যাপ ০.৪.৪১; a6, ২০ অক্টোবর ২০২৬)
        'api.me.locale' => 'নিজের ভাষা — কেবল নিজের সারিতে, bn বা en ([[UserLocale]]); abilities:app চায়',
        'api.me.photo.store' => 'নিজের ছবি — কেবল নিজের সারিতে, JPG/PNG বাইট দেখে; abilities:app চায় ([[MePhotoController]])',
        'api.me.photo.destroy' => 'নিজের ছবি সরানো — কেবল নিজের সারিতে; abilities:app চায়',
        'api.me.devices.index' => 'নিজের ফোনের তালিকা — কেবল নিজের টোকেন; abilities:app চায় ([[MeDevicesController]])',
        'api.me.devices.destroy' => 'নিজের একটা ফোন বের করা — কেবল নিজের টোকেনে খোঁজা, অন্যের id ৪০৪; abilities:app চায়',
        // ⭐ প্রোফাইল পাতা, মলাট আর আজকের তিন সংখ্যা (২০ নভেম্বর ২০২৬) — নিজের জিনিস; অন্যের পাতা `api.users.profile` authorize('seeProfile')-এ, ৪০৪
        'api.me.profile' => 'নিজের প্রোফাইল — কেবল নিজের তথ্য, কাজের তালিকা নাগাল আর অনুমতি ধরে ছাঁকা ([[ProfileFacts]]); abilities:app চায়',
        'api.me.today' => 'নিজের তিন সংখ্যা — নিজের অপেক্ষার অনুমোদন, নিজের না-পড়া খবর, আর দিন বন্ধের ঘর কেবল accounts.day_close.close-এ; abilities:app চায় ([[MeTodayController]])',
        'api.me.cover.store' => 'নিজের মলাট ছবি — কেবল নিজের সারিতে, ছবির বাইট দেখে; abilities:app চায় ([[MeCoverController]])',
        'api.me.cover.destroy' => 'নিজের মলাট ছবি সরানো — কেবল নিজের সারিতে; abilities:app চায়',
        'api.web-handoff' => 'নিজের জন্য অ্যাপের ভিতরে ওয়েব খোলার চাবি — ওয়েবে নিজের চেয়ে বেশি কিছু দেয় না (প্রতিটা পর্দা নিজের চাবি দেখে); কোম্পানির সুইচ, হ্যান্ডসেট, গন্তব্য আর দুই ধাপ নিয়ামকে; abilities:app চায় ([[WebHandoffApiController]])',
        'api.workspace' => 'নিজের কোম্পানি/শাখা বদল — ওয়েবের company.switch-এর মতো; সদস্যপদ ও শাখার নাগাল User::switchCompany() দেখে; abilities:app চায়',
        'api.dashboard.today' => 'প্রতিটা ঘর নিজের চাবি দেখে; চাবি না থাকলে ঘরটাই নেই; রুটে can: নেই',
        'api.widgets.summary' => 'ফোনের হোম-স্ক্রিন উইজেট — প্রতিটা উইজেট নিজের চাবি আর ফোনের মডিউল-সুইচ দেখে ([[WidgetSummaries::visibleTo()]]); চাবি না থাকলে উইজেটটাই উত্তরে নেই; কেবল পড়া; abilities:app চায় ([[WidgetSummaryController]])',
        'api.dashboard.index' => 'কেবল যে মডিউলের ড্যাশবোর্ড খোলার চাবি আছে আর ফোনে চালু ([[DashboardEngine::overall()]]); রুটে can: নেই',
        'api.dashboard.module' => 'চাবি মডিউলের নিজের মেনু-সারি থেকে, পদ্ধতিতে $this->authorize() — ওয়েবের ModuleDashboardController-এর হুবহু',
        'api.reports.index' => 'তালিকা প্রতিটা রিপোর্টের নিজের চাবি (ReportDefinition::permission) ধরে ছাঁকা; চাবিহীন রিপোর্ট আসেই না',
        'api.reports.show' => 'প্রতিটা রিপোর্টের নিজের চাবি কন্ট্রোলারে দেখা হয় — চাবি নেই তো ৪০৩; ঢাকা কলাম উত্তরেই নেই',
        // ⭐ ছাঁকনির বাছাই আর খোঁজা — show-এর একই দরজা (ReportApiController::opened): অচেনা ৪০৪, চাবি নেই তো ৪০৩ (১৭ অক্টোবর ২০২৬)
        'api.reports.choices' => 'show-এর একই দরজা (ReportApiController::opened, ReportDefinition::allows) — চাবি নেই তো ৪০৩; তালিকা দেয়ালের ভিতরের',
        'api.reports.choices.search' => 'show-এর একই দরজা (ReportApiController::opened) — চাবি নেই তো ৪০৩; খোঁজা দেয়ালের ভিতরে',
        'api.documents.pdf' => 'কাগজের চাবি ওয়েবের ছাপার রুটের নিজের can: (PaperTrail::abilitiesFor) — কন্ট্রোলারে; চাবি নেই তো ৪০৩, খালি তালিকাতেও ৪০৩',
        'api.documents.papers' => 'pdf-এর একই পাহারা, একই পথে (DocumentApiController::through) — যে কাগজ ছাপা যায় না তার মাপও নয়',
        'api.reports.export' => '§৯-এর দরজাই (ReportApiController::show, ReportDefinition::allows) — চাবি নেই তো ৪০৩; ঢাকা কলাম ফাইলেও নেই',
        'api.papers.index' => 'ধরন সতেরো রকম, প্রতিটার চাবি ওয়েবের তালিকার নিজের (PhonePaper::permission) — কন্ট্রোলারে; চাবি নেই তো ৪০৩ (ThePhoneShowsEveryPaperOnItsOwnScreenTest)',
        'api.papers.show' => 'তালিকার একই পাহারা, একই পথে (PhonePaperApiController::open); কাগজ মডেলের নিজের দেয়ালে, বাইরের হলে ৪০৪',
        // ⓘ api.party_messages.* (compose/index/whatsapp/sms/resend) এখানে আর নেই — প্রতিটা পদ্ধতি নিজেই authorize করে
        //   (PartyMessageApiController::paper() আর resend()-এ ছাপার চাবি ধরে $this->authorize; মেরামত ২৪ নভেম্বর ২০২৬),
        //   ১.৩.১০-এর লাল সারাই, ২৩ নভেম্বর ২০২৬ — ছাড় ৫টা কম
    ];

    /**
     * গ্রাহকের পোর্টাল — লগইন লাগে, কিন্তু কোনো অনুমতি নয়।
     *
     * ── কেন এগুলো আলাদা তালিকায় ─────────────────────────────────────
     * গ্রাহক কর্মী নন; তাঁর কোনো রোল বা অনুমতি নেই, আর থাকার কথাও নয়।
     * পোর্টালের দেয়ালটা অনুমতির নয়, **মালিকানার**: প্রতিটা পদ্ধতি
     * `Auth::guard('portal')->user()` থেকে গ্রাহককে বের করে, আর কোনো
     * আইডি URL থেকে নেয় না। যেটা নেয় (দাবির পাতা), সেখানে
     * `$claim->customer_id !== $customer->id` হাতে যাচাই হয়।
     *
     * ANY_SIGNED_IN_USER-এ না রাখার কারণ: ওই তালিকাটা **কর্মীর নিজের
     * জিনিস** নিয়ে, আর ওখানে গ্রাহক ঢোকালে দুইটা আলাদা ধারণা এক নামে
     * মিশে যেত।
     */
    private const CUSTOMER_PORTAL = [
        'sales.portal.home' => 'নিজের বকেয়া ও বিল',
        'sales.portal.logout' => 'বেরোনোর দরজা',
        'sales.portal.claim.create' => 'নিজের জমার দাবি তোলার ফর্ম',
        'sales.portal.claim.store' => 'নিজের জমার দাবি',
        'sales.portal.claim.show' => 'নিজের দাবি — মালিকানা কন্ট্রোলারে যাচাই হয়',
        'sales.portal.do.index' => 'নিজের DO — তালিকা নিজের গ্রাহক-id ধরে ছাঁকা ([[PortalDeliveryOrderController]])',
        'sales.portal.do.create' => 'নিজের নতুন DO-র ফর্ম',
        'sales.portal.do.store' => 'নিজের নামেই DO — গ্রাহক পোর্টালের নিজের পরিচয় থেকে, ফর্ম থেকে নয়',
        'sales.portal.do.show' => 'নিজের একটা DO — অন্যেরটায় ৪০৩',
        'sales.portal.do.submit' => 'নিজের খসড়া জমা — অন্যেরটায় ৪০৩, জমার পরে আর নয়',
        // ⭐ নিজের বিক্রয় আদেশ — DO-র যমজ, গ্রাহকের চাবি থাকে না ([[PortalOrderController]]; DO+SO মেশানো, ধাপ ৯)
        'sales.portal.order.index' => 'নিজের বিক্রয় আদেশ — তালিকা নিজের গ্রাহক-id ধরে ছাঁকা ([[CustomerPapers::salesOrders()]])',
        'sales.portal.order.create' => 'নিজের নতুন আদেশের ফর্ম — কোম্পানির সুইচ বন্ধে খোলে না',
        'sales.portal.order.store' => 'নিজের নামেই আদেশ — গ্রাহক পোর্টালের নিজের পরিচয় থেকে, ফর্ম থেকে নয়; সুইচ বন্ধে ফেরে',
        'sales.portal.order.show' => 'নিজের একটা আদেশ — অন্যেরটায় ৪০৪ ([[CustomerPapers::salesOrder()]])',
        'sales.portal.order.submit' => 'নিজের লেখা খসড়া জমা — অন্যেরটায় ৪০৪, অফিসের লেখায় ৪০৩',
        'sales.portal.tracking' => 'নিজের বিক্রি কোথায় — তালিকা নিজের গ্রাহক-id ধরে ছাঁকা ([[PortalController::tracking()]])',
        'sales.portal.tracking.show' => 'নিজের একটা বিক্রির দাগ — অন্যের বিক্রিতে ৪০৩',
        'sales.portal.claim.slip' => 'নিজের দাবির ব্যাংক স্লিপ — অন্যের দাবিতে ৪০৩ ([[PortalController::ownClaimSlip()]])',
        'sales.portal.scan' => 'QR থেকে নিজের চালান — অন্যের চালান ৪০৪ ([[ScannedPaper::dealer()]])',
        'sales.portal.scan.received' => 'নিজের চালানের মাল পাওয়া নিশ্চিত — কেবল রওনার পরে, অন্যেরটা ৪০৪',
        /*
         * ⚠️ খতিয়ানের পাতাটাও এই তালিকায়, আর কারণটা বাকিগুলোর মতোই:
         * পোর্টালে লগইন করেন একজন **গ্রাহক**, আর গ্রাহকের কোনো অনুমতি
         * নেই — অনুমতি কর্মীর জিনিস। ⓘ সীমানাটা এখানে **পরিচয়**:
         * `auth:portal` ধরে যিনি এসেছেন, তিনি কেবল **নিজের** সারিগুলো
         * দেখেন, আর সেটা কোয়েরিতেই বাঁধা।
         */
        'sales.portal.ledger' => 'নিজের খতিয়ান — সারিগুলো তাঁর নিজের আইডিতে বাঁধা',
    ];

    /**
     * পাহারা আছে, কিন্তু পদ্ধতির ভেতরে — আর কেন সেটা এখানে লিখতে হলো।
     *
     * ── এই গার্ড দুইটা আকার চেনে ────────────────────────────────────
     * রুটে `can:`, অথবা পদ্ধতিতে `$this->authorize(...)`। নিচের দুইটা
     * রুটের পাহারা **আসল**, কিন্তু তৃতীয় একটা আকারে: কন্ট্রোলারের
     * ভেতরে `abort_unless(...)`, কারণ শর্তটা একটামাত্র অনুমতি নয়।
     *
     * ⚠️ ── কেন `authorize()`-এ বদলানো হয়নি ──────────────────────────
     * শুধু গার্ডকে খুশি করতে বদলালে তিনটা আলাদা প্রশ্নকে একটা Gate-এ
     * চাপাতে হত, আর কোডটা ঘোলা হত। **গার্ড বাস্তবতার সেবক, উল্টোটা নয়** —
     * তাই কোড যেমন আছে তেমনই, আর ব্যতিক্রমটা কারণসহ ঘোষিত।
     *
     * ⓘ এটা `ANY_SIGNED_IN_USER` নয়: ওই তালিকার রুটগুলো লগইন করা
     * **যে কারো** জন্য খোলে। এগুলো নয় — এগুলোয় চাবি লাগে, কেবল চাবিটা
     * একটার বেশি হতে পারে।
     */
    private const GUARDED_INSIDE_THE_METHOD = [
        // ⭐ লেজার (হিসাব বিবরণী) — হিসাবের রিপোর্টের চাবি, অথবা সেই পক্ষকে দেখার অনুমতি (দলের পাতার ছাপা); খাতের লেজারে কেবল রিপোর্টের চাবি
        'accounts.statement' => 'accounts.report অথবা পক্ষের নিজের view-নীতি — abort_unless() পদ্ধতির ভেতরে (PartyStatementController)',
        /*
         * ইনবক্স খোলেন দুই ধরনের মানুষ: যিনি সই দেন (`approval.decide`),
         * আর যিনি দেখেন কার সইয়ে কী আটকে আছে (`approval.report` —
         * ম্যানেজার, নিরীক্ষক, মালিক)। দ্বিতীয় দলের নিজের ইনবক্স খালি,
         * তবু ব্যক্তি-ছাঁকনিটা তাঁদেরই দরকার।
         */
        'approval.inbox.index' => 'approval.decide অথবা approval.report — abort_unless() পদ্ধতির শুরুতে',

        /*
         * পাতাটায় তিনটা আলাদা প্রশ্ন, আর ওদের এক করা যায় না:
         * পাতা খোলা (নিজের · সিদ্ধান্তদাতা · নিরীক্ষক) · কাগজ দেখা
         * (নিরীক্ষক নয়) · বোতাম (কেবল সিদ্ধান্তদাতা)।
         */
        'approval.inbox.signed_unposted' => 'সই দেন বা রিপোর্ট দেখেন যিনি — গোটা কোম্পানির; বাকিরা নিজের পাঠানো কাগজ — SignedButNotPosted::query()-এর ভেতরে',
        'approval.inbox.show' => 'নিজের অনুরোধ · সিদ্ধান্তদাতা · approval.report — তিনটা প্রশ্ন show()-এর ভেতরে',

        /*
         * ভাউচারের ফর্মে "এখন কত পাওনা" ঘরটা — চাবি দুইটার যেকোনো একটা।
         *
         * ⛔ `accounts.report` দিয়ে আটকানো যায় না: ক্যাশিয়ারের
         * `accounts.voucher.create` আছে, `accounts.report` নেই — ঘরটা
         * তিনিই রোজ দেখেন, আর আটকালে তিনি কেবল "—" পেতেন।
         *
         * ⓘ আর `middleware()`-এ দুইটা `only:` মানে দুইটাই লাগবে (AND);
         * এখানে দরকার OR, তাই শর্তটা পদ্ধতির ভেতরে।
         */
        'accounts.voucher.due' => 'accounts.voucher.create অথবা accounts.voucher.update — abort_unless() due()-এর শুরুতে',

        // ⭐ ফার্মেসির ডাক্তার, কাউন্টার থেকে এক ধাপে (মালিক, ১৮ ডিসেম্বর ২০২৬) — কাউন্টারের মানুষ (pos.view বা sales.pos) অথবা তালিকার মালিক
        'sales.doctor.quick' => 'pos.view অথবা sales.pos অথবা sales.doctor.manage — abort_unless() DoctorController::quick()-এর শুরুতে',

        /*
         * ⭐ ডেলিভারি ট্র্যাকিং (মালিক, ২ অক্টোবর ২০২৬) — গুদাম/ডেলিভারির মানুষের চাবি
         * `sales.delivery.view`, SR-এর `sales.order.view`; দুই দলই নিজের বিক্রি কোথায় তা দেখেন।
         */
        'sales.tracking.index' => 'sales.delivery.view অথবা sales.order.view — mayTrack() পদ্ধতির শুরুতে',
        'sales.tracking.show' => 'sales.delivery.view অথবা sales.order.view — mayTrack() পদ্ধতির শুরুতে',
        'api.sales.delivery_order.approved_quantities' => 'এখনকার স্তরের অনুমোদনকারী — ApprovalEngine::canDecide() setApprovedQuantities()-এর শুরুতে, নাহলে ৪০৩',
        'sales.delivery_order.quantities' => 'অফিসের DO ডেস্কের একই দরজা — ApprovalEngine::canDecide() setApprovedQuantities()-এর শুরুতে, নাহলে ৪০৩ ([[TheOfficeWritesAndSignsTheDeliveryOrderOnItsDeskTest]])',
        'api.sales.tracking.index' => 'sales.delivery.view অথবা sales.order.view — mayTrack() পদ্ধতির শুরুতে',
        'api.sales.tracking.show' => 'sales.delivery.view অথবা sales.order.view — mayTrack() পদ্ধতির শুরুতে',
    ];

    /**
     * লগইন লাগে, কিন্তু আলাদা অনুমতি নয় — আর কেন।
     *
     * সবগুলোরই একটা সাধারণ বৈশিষ্ট্য: এগুলো **ব্যবহারকারীর নিজের**
     * জিনিস নিয়ে কাজ করে, কোম্পানির ডেটা নিয়ে নয়। নিজের ছবি, নিজের
     * ভাষা, নিজের থিম। এগুলোয় অনুমতি বসালে প্রতিটা নতুন কর্মীকে
     * "নিজের প্রোফাইল দেখার" চাবি আলাদা করে দিতে হত।
     */
    private const ANY_SIGNED_IN_USER = [
        'platform.cbk.download' => 'কেবল এই কোম্পানির সুপার অ্যাডমিন — CompanyBackupController::guard() Ownership::isOwnerIn দেখে, নাহলে ৪০৩ (মালিক, ১৬ ডিসেম্বর ২০২৬)',
        'platform.cbk.index' => 'কেবল এই কোম্পানির সুপার অ্যাডমিন — CompanyBackupController::guard() Ownership::isOwnerIn দেখে, নাহলে ৪০৩ (মালিক, ১৬ ডিসেম্বর ২০২৬)',
        'platform.cbk.latest' => 'কেবল এই কোম্পানির সুপার অ্যাডমিন — CompanyBackupController::guard() Ownership::isOwnerIn দেখে, নাহলে ৪০৩ (মালিক, ১৬ ডিসেম্বর ২০২৬)',
        'platform.cbk.plan' => 'কেবল এই কোম্পানির সুপার অ্যাডমিন — CompanyBackupController::guard() Ownership::isOwnerIn দেখে, নাহলে ৪০৩ (মালিক, ১৬ ডিসেম্বর ২০২৬)',
        'platform.cbk.run' => 'কেবল এই কোম্পানির সুপার অ্যাডমিন — CompanyBackupController::guard() Ownership::isOwnerIn দেখে, নাহলে ৪০৩ (মালিক, ১৬ ডিসেম্বর ২০২৬)',
        'platform.int.grants.decide' => 'কেবল এই কোম্পানির সুপার অ্যাডমিন — CompanyIntegrationsController::guard() Ownership::isOwnerIn দেখে, নাহলে ৪০৩; চাবি/হুক নিজের কোম্পানির না হলে ৪০৪',
        'platform.int.hooks.remove' => 'কেবল এই কোম্পানির সুপার অ্যাডমিন — CompanyIntegrationsController::guard() Ownership::isOwnerIn দেখে, নাহলে ৪০৩; চাবি/হুক নিজের কোম্পানির না হলে ৪০৪',
        'platform.int.hooks.store' => 'কেবল এই কোম্পানির সুপার অ্যাডমিন — CompanyIntegrationsController::guard() Ownership::isOwnerIn দেখে, নাহলে ৪০৩; চাবি/হুক নিজের কোম্পানির না হলে ৪০৪',
        'platform.int.hooks.test' => 'কেবল এই কোম্পানির সুপার অ্যাডমিন — CompanyIntegrationsController::guard() Ownership::isOwnerIn দেখে, নাহলে ৪০৩; চাবি/হুক নিজের কোম্পানির না হলে ৪০৪',
        'platform.int.hooks.toggle' => 'কেবল এই কোম্পানির সুপার অ্যাডমিন — CompanyIntegrationsController::guard() Ownership::isOwnerIn দেখে, নাহলে ৪০৩; চাবি/হুক নিজের কোম্পানির না হলে ৪০৪',
        'platform.int.index' => 'কেবল এই কোম্পানির সুপার অ্যাডমিন — CompanyIntegrationsController::guard() Ownership::isOwnerIn দেখে, নাহলে ৪০৩; চাবি/হুক নিজের কোম্পানির না হলে ৪০৪',
        'platform.int.keys.revoke' => 'কেবল এই কোম্পানির সুপার অ্যাডমিন — CompanyIntegrationsController::guard() Ownership::isOwnerIn দেখে, নাহলে ৪০৩; চাবি/হুক নিজের কোম্পানির না হলে ৪০৪',
        'platform.int.keys.store' => 'কেবল এই কোম্পানির সুপার অ্যাডমিন — CompanyIntegrationsController::guard() Ownership::isOwnerIn দেখে, নাহলে ৪০৩; চাবি/হুক নিজের কোম্পানির না হলে ৪০৪',
        'platform.view_as.stop' => 'প্ল্যাটফর্ম কর্মী কোম্পানিকে দেখা থামান — কেবল নিজের সেশন মোছে, কোনো তথ্য দেখায়/বদলায় না',
        /*
         * নিজের ঘণ্টার সুইচ — ২০ সেপ্টেম্বর ২০২৬। কোম্পানির কোনো তথ্য
         * নেই, আর নিজের খবর বন্ধ করতে অনুমতি লাগলে প্রতিটা নতুন কর্মীকে
         * একটা করে চাবি দিতে হত।
         */
        'notifications.settings' => 'নিজের পছন্দ — কোন খবর পাবেন',
        // ⓘ রেপোর নোট ছাড়া কিছু নেই — কোনো কোম্পানির তথ্য নয় (মালিক, ২৪ অক্টোবর ২০২৬: "এখন থেকেই v. দেওয়া হোক")
        'release.notes' => 'নতুন কী এল — সংস্করণের নোট, সবার জন্য',
        'notifications.settings.update' => 'নিজের পছন্দ সংরক্ষণ',

        'dashboard' => 'হোম পর্দা — সংখ্যাগুলো নিজেরাই অনুমতি দেখে ছাঁকা হয় (DashboardRegistry)',
        'home.layout' => 'নিজের হোমের সাজ — কেবল নিজের users.home_layout ঘর বদলায় (request->user()), অন্য কারও নয়; ব্যবসার কোনো ডেটা নয় ([[HomeLayout]])',
        'rail.layout' => 'নিজের বাঁ রেলের সাজ — কেবল নিজের users.nav_layout (request->user()); অন্যের মডিউল কোড ফেলা হয় (EveryModuleIsOnTheRailOrBehindMoreTest); ব্যবসার তথ্য নয়',

        /*
         * ⭐ নোটিশ — ২২ সেপ্টেম্বর ২০২৬, মালিকের কাজ।
         *
         * ⛔ পড়ার দরজায় চাবি বসানো যায় না, আর সেটাই পুরো কথা:
         * নোটিশ **সবার জন্য**। ⚠️ চাবি চাইলে ঠিক তাঁরাই বাদ পড়তেন
         * যাঁদের জন্য নোটিশটা লেখা — আর একটা নোটিশ যা প্রাপক পড়তে
         * পারেন না, সেটা নোটিশই নয়।
         *
         * ── ⓘ তাহলে পাহারা কোথায় ───────────────────────────────
         * চাবিতে নয়, **শ্রোতায়**। ⓘ কে কোন নোটিশ দেখবেন সেটা ঠিক
         * করে ভূমিকা ([[NoticeBoard::forUser()]]), আর `show()` নিজে
         * সেটা মেলায় — যেটা আপনার জন্য নয়, তার ঠিকানা জানলেও ৪০৪।
         * ⚠️ পরীক্ষাও করা: `test_a_notice_that_is_not_yours_does_not
         * _open_by_its_address()`।
         *
         * ⛔ লেখা-বদলানোর দরজাগুলো এই তালিকায় নেই — ওগুলো
         * `system_admin.notice.manage` চাবির পিছনে।
         */
        'system_admin.notice.index' => 'নিজের নোটিশগুলো — কোনটা দেখবেন তা ভূমিকা ঠিক করে, চাবি নয়',
        'system_admin.notice.show' => 'একটা নোটিশ — আপনার জন্য না হলে ৪০৪, চাবি দিয়ে নয়',

        /*
         * ⭐ লাইসেন্সের পর্দা — ২২ সেপ্টেম্বর ২০২৬।
         *
         * ── ⛔ অনুমতি বসানো যায় না, আর কারণটা গঠনগত ────────────────
         * [[RefuseWorkWithoutALicence]] কাগজ না থাকলে **সব পথ বন্ধ করে
         * এই পর্দায় পাঠায়**। ⚠️ এখানে `can:` বসালে একটা দুষ্টচক্র হত:
         * অনুমতি পড়তে ডাটাবেজে যেতে হয়, আর ঐ পথটাই তখন তালাবদ্ধ।
         *
         * ⛔ ফল হত অন্তহীন চক্র — তালাবদ্ধ পর্দা থেকে তালাবদ্ধ পর্দায়,
         * আর কোথাও লেখা থাকত না **কেন**। ⓘ যে ব্যবস্থা নিজের বন্ধ
         * থাকার কারণটাই দেখাতে পারে না, সেটা মেরামত করাও যায় না।
         *
         * ── ⓘ আর পর্দাটা কী দেখায় ─────────────────────────────────
         * কেবল কাগজের নিজের কথা: কার নামে, কত দিন, কয়টা কোম্পানি।
         * ⚠️ **একটাও ব্যবসায়িক সংখ্যা নয়** — কোনো বিল, কোনো জের,
         * কোনো নাম। ⓘ তাই `dashboard`-এর চেয়েও কম দেখায়।
         */
        'licence.show' => 'কাগজের অবস্থা — তালার বাইরে থাকতেই হয়, নাহলে বন্ধ হওয়ার কারণটাই দেখা যেত না',

        /*
         * ⭐ সর্বজনীন খোঁজা — ড্যাশবোর্ডের মতোই, আর একই কারণে।
         *
         * ── ⛔ কেন এখানে একটা `can:` বসানো যায় না ────────────────────
         * এই রুটটা **সব মডিউলের উপর দিয়ে যায়** — গ্রাহক, পণ্য, বিল,
         * হিসাব খাত। ⓘ কোনো একটা অনুমতি বেছে নিলে সেটা হয় খুব কড়া
         * (যাঁর ঐ একটা নেই তিনি কিছুই খুঁজতে পারতেন না), নয় খুব ঢিলা
         * (একটা অনুমতি থাকলেই সবার ভেতরে উঁকি)।
         *
         * ── ⭐ ছাঁকনিটা তাই ফলাফলে, দরজায় নয় ────────────────────────
         * [[App\Core\Engines\Search\SearchEngine]] প্রতিটা উৎসকে **তার
         * নিজের রুটের `can:` ধরে** ছাঁকে — সাধারণ অনুমতি হলে কোয়েরির
         * আগেই, পলিসি হলে সারি ধরে। ⚠️ অর্থাৎ যিনি বেতনের পর্দা খুলতে
         * পারেন না, তিনি খোঁজাতেও বেতনের কাগজ পান না।
         *
         * ⓘ `EveryStaffDoorIsShutInSearchTest` ঐ দাবিটা দুই দিক থেকে
         * প্রমাণ করে — মালিক পান, বিক্রয়কর্মী পান না — আর কয়টা উৎস
         * সত্যিই খোঁজা হলো সেটাও গোনে।
         */
        'search' => 'সর্বজনীন খোঁজা — ছাঁকনিটা দরজায় নয়, প্রতিটা ফলাফলে (SearchEngine)',
        'logout' => 'বেরোনোর দরজা — ঢুকতে পারলে বেরোতেও পারতে হবে',
        'profile' => 'নিজের প্রোফাইল',

        /*
         * নিজের প্রোফাইলের দুইটা কাজ — ২০ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ `profile`-এর মতোই: **নিজের** পাসওয়ার্ড, **নিজের** ইমেইল।
         * আলাদা অনুমতি চাওয়া মানে ঢুকতে পারা মানুষকে নিজের পাসওয়ার্ড
         * বদলাতে বাধা দেওয়া। ⚠️ আর দুইটারই নিজের পাহারা আছে, আর সেটা
         * অনুমতির চেয়ে কড়া: পাসওয়ার্ড বদলাতে **চলতি পাসওয়ার্ড** লাগে,
         * আর ইমেইল বদলালে নতুন ঠিকানায় টোকেন গিয়ে নিশ্চিত করতে হয়
         * (পুরনো ঠিকানাও সতর্কবার্তা পায়)।
         *
         * ⓘ দুইটাই কেবল `auth()->user()` ধরে কাজ করে — ঠিকানায় অন্য কারও
         * id পাঠিয়ে অন্যের প্রোফাইল ছোঁয়ার পথ নেই।
         */
        'profile.password' => 'নিজের পাসওয়ার্ড — চলতি পাসওয়ার্ড লাগে, আর কাজটা কেবল নিজের সারিতে',
        'profile.email.request' => 'নিজের ইমেইল বদলের অনুরোধ — নতুন ঠিকানায় টোকেন গিয়ে নিশ্চিত হয়, '
            .'আর কাজটা কেবল নিজের সারিতে',
        'profile.update' => 'নিজের প্রোফাইল',
        'profile.avatar' => 'নিজের ছবি',
        'profile.avatar.remove' => 'নিজের ছবি',

        /*
         * ⭐ নতুন প্রোফাইল পাতা (মালিক, ২০ নভেম্বর ২০২৬; নমুনা গ "ok") — `profile`-এর মতোই নিজের জিনিস।
         *
         * ⓘ চারটাই কেবল `$request->user()` ধরে কাজ করে — ঠিকানায় অন্য কারও id নেই। ⛔ অন্যের পাতা
         * (`people.profile`) এখানে নয়: সেটা `$this->authorize('seeProfile')`-এ, সহকর্মী না হলে ৪০৪।
         */
        'me.profile' => 'নিজের প্রোফাইল পাতা — কেবল নিজের তথ্য; কাজের তালিকা দেখার নাগাল আর অনুমতি ধরে ছাঁকা ([[ProfileFacts]])',
        'me.devices.forget' => 'নিজের একটা ফোন বের করা — কেবল নিজের টোকেনে খোঁজা, অন্যের id ৪০৪ (api.me.devices.destroy-র একই পথ)',

        /*
         * ⭐ নতুন লগইন — নিজের ঢোকার উপায় (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬; ধাপ গ–চ)।
         * ⓘ প্রতিটা কেবল `$request->user()`-এর নিজের চাবি, নিজের কম্পিউটার, নিজের ফোন, নিজের ব্যাকআপ কোড; ঠিকানায় অন্য কারও id
         * নেই (public_id/চাবি কেবল নিজের সারিতে খোঁজা, অন্যের হলে ৪০৪)। অনুমতির চাবি চাইলে প্রতিটা নতুন কর্মীর নিজের আঙুল
         * বসানোর জন্যও প্রশাসকের কাছে যেতে হত — `profile`, `mfa.begin`-এর একই জাত।
         */
        'mfa.codes' => 'নিজের নতুন ব্যাকআপ কোড — পাসওয়ার্ড আবার চায়, কেবল নিজের সারি ([[MfaController]])',
        'passkey.offer' => 'পাসওয়ার্ডের পরে "আঙুল দিয়ে ঢুকবেন?" — কেবল নিজের, কোম্পানির নীতি বন্ধ হলে সরাসরি পাতায়',
        'passkey.later' => 'প্রস্তাবে "এখন না" — কেবল সেশনের যাত্রা',
        'passkey.never' => 'প্রস্তাবে "আর জিজ্ঞেস করবেন না" — নিজের সারির একটা তারিখ',
        'passkey.options' => 'নিজের নতুন আঙুল/মুখের চাবির প্রশ্ন — নিজের নাম আর নিজের পুরনো চাবি বাদ; নীতি বন্ধ হলে ৪০৩; throttle:10,1',
        'passkey.store' => 'নিজের নতুন আঙুল/মুখের চাবি — W3C-র পুরো যাচাই web-auth/webauthn-lib-এ; নীতি বন্ধ হলে ৪০৩; throttle:10,1',
        'passkey.done' => '"চালু হয়েছে" — কেবল নিজের চাবির public_id, অন্যের হলে আমার ডিভাইসে ফেরত',
        'me.devices' => 'আমার ডিভাইস ও লগইন — নিজের চাবি, নিজের ফোন, নিজের বিশ্বস্ত কম্পিউটার',
        'me.passkeys.forget' => 'নিজের একটা আঙুল/মুখের চাবি বাতিল — কেবল নিজের সারিতে খোঁজা, অন্যের public_id ৪০৪',
        'me.devices.sign_out' => 'নিজের একটা ফোন বের করা — me.devices.forget-এর একই পথ, আমার ডিভাইস পাতা থেকে',
        'me.computers.forget' => 'নিজের একটা বিশ্বস্ত কম্পিউটার বাতিল — কেবল নিজের সারিতে খোঁজা, অন্যের public_id ৪০৪',
        'idle.alive' => '"আছি" — নিজের সেশনের ঘড়ি ([[IdleClock]]); কিছু দেখায় না, বদলায় কেবল নিজের সেশন; throttle:6,1',
        'me.idle' => 'নিজের নিষ্ক্রিয়তার মিনিট — কেবল নিজের সারির একটা ঘর, কোম্পানির সর্বোচ্চের মধ্যে ([[IdleChoiceController]]); throttle:20,1',
        // ⭐ নিজের Google / Microsoft / SSO জোড়া (নমুনা, পর্দা ২৭; [[SingleSignOnController]]; সমন্বয়কের OK ৮ ডিসেম্বর ২০২৬, ছাদ ৬২৯→৬৩৬)
        'me.sso.link' => 'নিজের অ্যাকাউন্ট জোড়া শুরু — আবার পাসওয়ার্ড, কেবল নিজের নামে আর এই কোম্পানিতে; ফেরার সময় একই মানুষ ভিতরে থাকতে হয়; throttle:10,1',
        'me.sso.unlink' => 'নিজের জোড়া খোলা — আবার পাসওয়ার্ড, কেবল নিজের সারি এই কোম্পানির (company_id + user_id + public_id), অন্যেরটায় ৪০৪; throttle:10,1',
        'qr.open' => 'ফোনে QR — নিজের ঢোকার অনুমোদনের পাতা; চাবি ছাড়া কিছু নেই, অন্য কেউ স্ক্যান করা চাবি নিতে পারেন না ([[QrSignIn]]); throttle:20,1',
        'qr.approve' => 'ফোনে QR — নিজের অনুমোদন; সংখ্যা না মিললে বাতিল, একবারের; কোম্পানির নীতি বন্ধ হলে না; throttle:10,1',
        'qr.deny' => 'ফোনে QR — "না, আমি নই"; কেবল নিজের স্ক্যান করা চাবি; throttle:10,1',
        'profile.cover' => 'নিজের মলাট ছবি — কেবল নিজের সারিতে, ছবির বাইট দেখে ([[ProfileCoverController]])',
        'profile.cover.remove' => 'নিজের মলাট ছবি সরানো — কেবল নিজের সারিতে',
        'appearance' => 'নিজের চেহারা-পছন্দ',
        'appearance.save' => 'নিজের চেহারা-পছন্দ',
        'theme.switch' => 'নিজের থিম',
        'look.glass' => 'নিজের কাচের বাছাই (ছবি, স্বচ্ছতা) — কেবল নিজের ঘর',
        'look.material' => 'নিজের Material রঙের ধাঁচ — কেবল নিজের ঘর',
        'locale.switch' => 'নিজের ভাষা',

        /*
         * সংরক্ষিত দৃশ্য — নিজের ছাঁকনি, নাম দিয়ে রাখা।
         *
         * চেহারা বা ভাষার মতোই ব্যক্তিগত পছন্দ, আর একটা দৃশ্য নিজে
         * কোনো তথ্য দেখায় না — সে কেবল একটা ঠিকানা মনে রাখে। ওই
         * ঠিকানায় গেলে পর্দাটার **নিজের** অনুমতিই কাজ করে, তাই এখানে
         * আলাদা অনুমতি বসালে সেটা একই পাহারা দুইবার হত।
         *
         * অন্যের দৃশ্যে হাত দেওয়া আলাদা প্রশ্ন, আর সেটা কন্ট্রোলারেই
         * বাঁধা (`mustBeMine()` — ৪০৩); যাচাই করে
         * [[ASavedViewBringsTheFiltersBackTest]]।
         */
        /*
         * সরে যাওয়া ঠিকানা — একটা পুনর্নির্দেশ, আর কিছু নয়।
         *
         * এটা কোনো তথ্য দেখায় না; কেবল নতুন ঠিকানায় পাঠায়, আর ওখানে
         * `finance.capital.view` চাবিটা চাওয়া হয়। এখানে আবার চাবি
         * বসালে একই পাহারা দুইবার হত — আর যাঁর চাবি নেই তিনি ৪০৩
         * পেতেন এমন একটা পাতায় যেটার নিজের কোনো বিষয়বস্তুই নেই।
         */
        'finance.capital.moved' => 'সরে যাওয়া ঠিকানা — গন্তব্যেই চাবি চাওয়া হয়',

        'views.store' => 'নিজের সংরক্ষিত দৃশ্য',
        'views.default' => 'নিজের সংরক্ষিত দৃশ্য — মালিকানা কন্ট্রোলারে দেখা হয়',
        'views.destroy' => 'নিজের সংরক্ষিত দৃশ্য — মালিকানা কন্ট্রোলারে দেখা হয়',
        'reports.center' => 'রিপোর্ট সেন্টার — প্রতিটা সারি নিজের মেনু-চাবিতে ছাঁকা (MenuBuilder), "বাকি" কেবল সুপার অ্যাডমিন; চাবিহীন মানুষ খালি পাতা পান',

        'company.switch' => 'কোন কোম্পানিতে ঢুকবেন — তালিকাটা নিজেই তাঁর নিজের কোম্পানিগুলোয় সীমিত',
        'branch.switch' => 'কোন শাখা — একই কারণ',

        /*
         * নিজের খবর। মালিকানা কন্ট্রোলারে যাচাই হয়
         * (`markRead()` অন্যের সারিতে false ফেরায়), তাই আলাদা চাবির
         * দরকার নেই — আর চাবি বসালে প্রতিটা নতুন কর্মীকে "নিজের ঘণ্টা
         * দেখার" অনুমতি আলাদা করে দিতে হত।
         */
        'notifications.open' => 'নিজের খবর — মালিকানা কন্ট্রোলারে যাচাই হয়',
        'notifications.read-all' => 'নিজের ঘণ্টা খালি করা',
        'notifications.banner.close' => 'নিজের পপআপ/ফিতা "পরে মনে করাবেন" — কেবল এই লগইনের সেশনে লেখে; পপআপ যায় দিন ও মাস বন্ধের চাবিওয়ালার কাছেও, চাবি লাগালে তিনি পপআপ সরাতে পারতেন না',
        // ⭐ বিজ্ঞপ্তি ব্যবস্থাপনা, ধাপ ১ — নিজের খবরের পাতা ও কাজ; সব নিজের সারিতে, অন্যেরটায় ৪০৩ (NotificationService::mine())
        'notifications.index' => 'আমার বিজ্ঞপ্তি — কেবল নিজের খবর, নাগালের শাখার',
        'notifications.unread-count' => 'নিজের না-পড়া গোনা — ঘণ্টার polling, সুইচে বাঁধা',
        'notifications.bulk' => 'নিজের বাছা খবরে পড়া/আর্কাইভ — অন্যের সারি ছোঁয় না',
        'notifications.read' => 'নিজের খবরে পড়ার দাগ — অন্যেরটায় ৪০৩',
        'notifications.archive' => 'নিজের খবর আর্কাইভে — অন্যেরটায় ৪০৩',
        // ⭐ ধাপ ২ — নিজের ব্রাউজারের Web Push; অনুমতি ব্রাউজার নিজে চায়, সারি কেবল নিজের নামে
        'notifications.push.subscribe' => 'এই ব্রাউজারে নিজের Web Push চালু — নিজের নামে, মাধ্যম সংযুক্ত হলে তবেই',
        'notifications.push.unsubscribe' => 'নিজের ব্রাউজারের Web Push বন্ধ — কেবল নিজের সারি',
        'components' => 'নকশার নমুনা পাতা, কোনো ডেটা নেই',

        /*
         * নিজের খোলা লগইনগুলো — প্রোফাইল বা চেহারার মতোই নিজের জিনিস।
         *
         * ── কেন চাবির পেছনে নয় ──────────────────────────────────────
         * "আমি কোথায় কোথায় লগইন আছি" প্রশাসনিক প্রশ্ন নয়। চাবি লাগালে
         * যাঁর সবচেয়ে বেশি দরকার — যে কর্মী কাউন্টারে লগইন রেখে চলে
         * এসেছেন — তিনিই পৌঁছাতে পারতেন না, আর ওই খোলা ব্রাউজারটা
         * সারারাত খোলাই থাকত।
         *
         * নিরাপত্তাটা অনুমতিতে নয়, কোয়েরিতে: তিনটা রুটই কেবল
         * `user_id = নিজে` সারিগুলো ছোঁয়। অন্য কারও সেশনের id বসিয়ে
         * দিলেও কিছু হয় না, আর সেটার নিজের পরীক্ষা আছে
         * (`test_you_cannot_end_somebody_elses_session`)।
         */
        /*
         * দুই ধাপের লগইন — নিজের অ্যাকাউন্টের তালা।
         *
         * প্রশাসকের চাবির পেছনে রাখলে সেটা "চালু করে দেওয়া" হত, আর
         * যাঁর ফোনে অ্যাপ নেই তিনি নিজের ব্যবস্থা থেকে বাইরে থাকতেন।
         * চারটা রুটই কেবল `$request->user()`-কে ছোঁয়, অন্য কাউকে নয়।
         */
        'mfa' => 'নিজের অ্যাকাউন্টের দুই ধাপের তালা',
        'mfa.begin' => 'নিজের অ্যাকাউন্ট',
        'mfa.confirm' => 'নিজের অ্যাকাউন্ট',
        'mfa.destroy' => 'নিজের অ্যাকাউন্ট — বন্ধ করতে পাসওয়ার্ড লাগে',

        'governance.session.index' => 'নিজের খোলা লগইনগুলো — কোয়েরিই নিজের সারিতে সীমিত',
        'governance.session.destroy' => 'নিজের একটা লগইন বন্ধ — user_id ধরে বাঁধা',
        'governance.session.others' => 'নিজের বাকি লগইনগুলো বন্ধ — user_id ধরে বাঁধা',
    ];

    /**
     * লগইন ছাড়া কোনো পর্দা খোলে না।
     *
     * ছাড় পাওয়া তিনটা ছাড়া প্রতিটা রুটে `auth` থাকতেই হবে। নতুন রুট
     * লেখার সময় ভুলে গেলে এখানেই ধরা পড়বে — প্রথম ব্যবহারকারীর হাতে নয়।
     */
    public function test_no_screen_opens_without_signing_in(): void
    {
        $open = [];

        foreach ($this->ourRoutes() as $route) {
            $name = $route->getName() ?? $route->uri();

            if (array_key_exists($name, self::OPEN_TO_THE_WORLD) || $this->doorOf($route) !== null) {
                continue;
            }

            /*
             * `auth` অথবা `auth:<গার্ড>` — দুইটাই পাহারা।
             *
             * আগে কেবল হুবহু 'auth' খোঁজা হত। গ্রাহক পোর্টাল আসার পর
             * ওর রুটগুলো `auth:portal` ব্যবহার করে, আর সেগুলো ঠিকই
             * পাহারায় — অথচ পরীক্ষা ওদের "খোলা" বলত।
             *
             * ওই সাতটাকে OPEN_TO_THE_WORLD-এ ফেলে দেওয়া সহজ ছিল, কিন্তু
             * সেটা **মিথ্যা** হত: পাঁচটায় সত্যিই লগইন লাগে। ছাড়ের
             * তালিকায় মিথ্যা কারণ বসানোর চেয়ে পাহারাটা ঠিক করাই সৎ।
             */
            $guarded = array_filter(
                $route->gatherMiddleware(),
                fn ($m) => is_string($m) && ($m === 'auth' || str_starts_with($m, 'auth:')),
            );

            if ($guarded === []) {
                $open[] = $name.'  ['.$route->methods()[0].' '.$route->uri().']';
            }
        }

        sort($open);

        $this->assertSame([], $open, implode("\n", [
            'এই রুটগুলো লগইন ছাড়াই খোলে। ইচ্ছাকৃত হলে OPEN_TO_THE_WORLD-এ',
            'কারণসহ লিখুন — নাহলে auth মিডলওয়্যার যোগ করুন।',
            ...$open,
        ]));
    }

    /**
     * লগইন করলেই সব খুলে যায় না — প্রতিটা পর্দার নিজের চাবি আছে।
     */
    public function test_every_screen_asks_for_a_permission(): void
    {
        $unguarded = [];

        foreach ($this->ourRoutes() as $route) {
            $name = $route->getName() ?? $route->uri();

            if (array_key_exists($name, self::OPEN_TO_THE_WORLD)
                || array_key_exists($name, self::ANY_SIGNED_IN_USER)
                || array_key_exists($name, self::CUSTOMER_PORTAL)
                || array_key_exists($name, self::TOKEN_SYNC)
                || array_key_exists($name, self::GUARDED_INSIDE_THE_METHOD)
                || $this->doorOf($route) !== null) {
                continue;
            }

            if ($this->hasCanMiddleware($route) || $this->authorizesItself($route)) {
                continue;
            }

            $unguarded[] = $name.'  ['.$route->methods()[0].' '.$route->uri().']';
        }

        sort($unguarded);

        $this->assertSame([], $unguarded, implode("\n", [
            'এই রুটগুলোয় কোনো অনুমতি লাগে না — লগইন করা যে কেউ খুলতে পারবেন।',
            'মেনুতে সারিটা লুকানো থাকলেও ঠিকানা টাইপ করলেই পর্দা খোলে।',
            'হয় কন্ট্রোলারের middleware()-এ can: বসান, নয় পদ্ধতিতে $this->authorize(),',
            'নয় ANY_SIGNED_IN_USER-এ কারণসহ লিখুন।',
            ...$unguarded,
        ]));
    }

    /**
     * রুট যে চাবি চায়, কোনো মডিউল সেটা ঘোষণা করেছে।
     *
     * ── কেন এটা আলাদা করে দেখা দরকার ────────────────────────────────
     * অঘোষিত চাবি কাউকে কোনোদিন দেওয়া হয় না — `PermissionSyncer`
     * মডিউলের ঘোষণা থেকেই রোল ভরে। তাই একটা টাইপো (`purchase.bil.view`)
     * মানে পর্দাটা **সবার জন্য চিরকাল বন্ধ, মালিকসহ**, আর কোথাও কোনো
     * ভুলের বার্তা নেই — শুধু ৪০৩।
     *
     * WP-0.6 ঠিক এই কারণেই লাগত: নতুন মডিউলের অনুমতি তৈরি হয়েও কোনো
     * রোলে যেত না, আর মালিক প্রতিটা পর্দায় ৪০৩ পাচ্ছিলেন।
     *
     * আজ একটাও নেই। পাহারাটা বসানো যাতে কালও না থাকে।
     */
    public function test_every_permission_a_route_demands_is_declared_by_a_module(): void
    {
        $declared = [];

        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->permissions as $permission) {
                $declared[$permission] = true;
            }
        }

        $unknown = [];

        foreach ($this->ourRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (! is_string($middleware) || ! str_starts_with($middleware, 'can:')) {
                    continue;
                }

                $ability = substr($middleware, 4);

                /*
                 * `can:viewAny,App\...\Customer` — পলিসি, অনুমতির নাম নয়।
                 * পলিসির ভেতরের চাবিটা এখান থেকে দেখা যায় না, আর
                 * প্রতিটা মডিউলের নিজের অনুমতি-পরীক্ষা ওটা ধরে।
                 */
                if (str_contains($ability, ',') || isset($declared[$ability])) {
                    continue;
                }

                $unknown[] = ($route->getName() ?? $route->uri()).' → '.$ability;
            }
        }

        $unknown = array_values(array_unique($unknown));
        sort($unknown);

        $this->assertNotEmpty($declared, 'একটাও ঘোষিত অনুমতি পাওয়া যায়নি।');

        $this->assertSame([], $unknown, implode("\n", [
            'এই রুটগুলো এমন চাবি চায় যা কোনো মডিউল ঘোষণা করেনি।',
            'অঘোষিত চাবি কোনো রোলে বসে না, তাই পর্দাটা সবার জন্য বন্ধ —',
            'মালিকসহ — আর কোথাও কিছু বলা হয় না, শুধু ৪০৩।',
            ...$unknown,
        ]));
    }

    /**
     * ছাড়ের তালিকা দুইটা যেন মরা নাম বয়ে না বেড়ায়।
     *
     * রুটটা মুছে ফেলার পর নামটা তালিকায় থেকে গেলে সেটা নীরবে একটা
     * ভবিষ্যতের ছাড় হয়ে বসে থাকত — কেউ ওই নামে নতুন রুট লিখলে সেটা
     * বিনা পাহারায় পাশ করে যেত।
     */
    public function test_the_exemption_lists_name_only_routes_that_exist(): void
    {
        $known = [];

        foreach ($this->ourRoutes() as $route) {
            $known[$route->getName() ?? $route->uri()] = true;
        }

        $stale = array_values(array_diff(
            [
                ...array_keys(self::OPEN_TO_THE_WORLD),
                ...array_keys(self::ANY_SIGNED_IN_USER),
                // ঘোষিত ব্যতিক্রমও বাসি হতে পারে — রুটটা মুছে গেলে
                // নামটা এখানে পড়ে থাকত, আর পরের জন ভাবতেন পাহারা আছে
                ...array_keys(self::GUARDED_INSIDE_THE_METHOD),
            ],
            array_keys($known),
        ));

        $this->assertSame([], $stale,
            'ছাড়ের তালিকায় এমন রুটের নাম আছে যা আর নেই — মুছে দিন: '
            .implode(', ', $stale));
    }

    /**
     * আমাদের নিজের রুটগুলো — অর্থাৎ এখন সবগুলো।
     *
     * ── এখানে একটা ছাড় ছিল, আর সেটাই এই পরীক্ষার সবচেয়ে বড় শিক্ষা ──
     * আগে এই জায়গায় লেখা ছিল:
     *
     *     if (str_starts_with($route->uri(), 'livewire')) continue;
     *
     * কারণ হিসেবে লেখা ছিল *"ওগুলোর পাহারা তার নিজের দায়, আর ওগুলোয়
     * আমাদের কোনো কোড চলে না"* — কথাটা যুক্তিসঙ্গত শোনায়, আর ঠিক
     * সেজন্যই কেউ আর ওদিকে ফিরে তাকায়নি।
     *
     * ⚠️ ছাড়টা যা ঢেকে রেখেছিল: Livewire নয়টা রুট বসাত, যার **দুইটা
     * লগইন ছাড়াই খোলা POST** — `livewire-…/update` আর
     * `livewire-…/upload-file`। অর্থাৎ এই পরীক্ষাটা ওই দুইটা অরক্ষিত
     * আপলোড-দরজা **দেখেছিল, আর ছেড়ে দিয়েছিল**। ৬৮৮টা রুটের পাহারা
     * প্রমাণিত, নয়টা পাহারার বাইরে, আর পরীক্ষাটা সবুজ।
     *
     * ধরা পড়েছে ১২ সেপ্টেম্বর ২০২৬-এর হাতে-করা নিরীক্ষায়, এই পরীক্ষায়
     * নয় — আর তখন দেখা গেল Livewire রিপোতে **এক জায়গাতেও ব্যবহৃত
     * হচ্ছে না**: শূন্য কম্পোনেন্ট, শূন্য `wire:`, শূন্য `@livewire`।
     * একটা অব্যবহৃত নির্ভরতা দুইটা অননুমোদিত দরজা খুলে রেখেছিল।
     *
     * নির্ভরতাটা সরানো হয়েছে (৬৯০ → ৬৮১ রুট), তাই শাখাটা আর কিছু
     * বাদ দিত না। তবু ওটা **রেখে দেওয়া বিপজ্জনক**: `livewire` দিয়ে
     * শুরু যেকোনো ভবিষ্যৎ রুট নিঃশব্দে পাহারার বাইরে চলে যেত।
     *
     * ── নিয়মটা এখন সহজ ──────────────────────────────────────────────
     * এই পরীক্ষায় কোনো রুট **উপসর্গ দেখে** বাদ পড়ে না। বাদ পড়ার
     * একমাত্র পথ উপরের ছাড়ের তালিকা, যেখানে প্রতিটা নামের পাশে কেন
     * সে খোলা তার কারণ লিখতে হয় — আর `$stale` পরীক্ষাটা নিশ্চিত করে
     * তালিকায় মৃত নাম জমে থাকে না।
     *
     * @return list<Route>
     */
    private function ourRoutes(): array
    {
        $ours = [];

        foreach (Router::getRoutes()->getRoutes() as $route) {
            $ours[] = $route;
        }

        /*
         * রুট সত্যিই লোড হয়েছে কি না — নাহলে পুরো পাহারাটাই মিথ্যা।
         *
         * উপরের দুইটা পরীক্ষাই "খারাপ কিছু পাওয়া গেল না" দেখে পাশ করে।
         * মডিউলের রুট ফাইলগুলো কোনো কারণে লোড না হলে তালিকাটা খালি
         * আসত, আর তখন **দুইটাই পাশ করত — অথচ কিছুই দেখা হয়নি**। একটা
         * পরীক্ষা যেটা জিনিসটা অনুপস্থিত থাকলেও পাশ করে, সেটা পরীক্ষা নয়।
         *
         * সংখ্যাটা আলগা করে ধরা (১০০), কারণ প্রশ্নটা "কয়টা রুট আছে" নয়,
         * "রুটগুলো আদৌ লোড হয়েছে কি না"। শক্ত সংখ্যা ধরলে প্রতিটা নতুন
         * পর্দায় এই টেস্টটা ভাঙত — অগ্রগতিতে ভাঙা টেস্ট কেউ রাখে না,
         * আর তখন পাহারাটাই মুছে ফেলা হত।
         */
        $this->assertGreaterThan(100, count($ours),
            'রুট লোডই হয়নি — এই ফাইলের পাহারাগুলো তখন কিছুই দেখছে না।');

        return $ours;
    }

    /**
     * ⭐ দরজার পেছনের রুট আর কোনো ছাড়ের তালিকায় নয় — নইলে একই রুট দুবার গোনা হত, আর দরজা সরালেও পুরনো সারিটা
     *   রুটটাকে নিঃশব্দে খোলা রাখত।
     */
    public function test_a_route_behind_a_key_door_is_on_no_other_list(): void
    {
        $twice = [];

        foreach ($this->ourRoutes() as $route) {
            $name = $route->getName() ?? $route->uri();

            if ($this->doorOf($route) === null) {
                continue;
            }

            foreach (['OPEN_TO_THE_WORLD' => self::OPEN_TO_THE_WORLD, 'ANY_SIGNED_IN_USER' => self::ANY_SIGNED_IN_USER,
                'CUSTOMER_PORTAL' => self::CUSTOMER_PORTAL, 'TOKEN_SYNC' => self::TOKEN_SYNC,
                'GUARDED_INSIDE_THE_METHOD' => self::GUARDED_INSIDE_THE_METHOD] as $list => $rows) {
                if (array_key_exists($name, $rows)) {
                    $twice[] = $list.' → '.$name;
                }
            }
        }

        $this->assertSame([], $twice, implode("\n", [
            'এই রুটগুলো নিজের চাবির দরজার পেছনে (DOORS_THAT_CHECK_THEIR_OWN_KEY), তবু ছাড়ের তালিকাতেও আছে — সারিটা মুছুন:',
            ...$twice,
        ]));
    }

    /**
     * ⭐ দরজাপ্রতি একটা প্রমাণের টেস্ট — ছাড়টা দরজার ওপর ভরসা, তাই দরজা কাজ করে কি না সেটা টেস্টেই দেখা চাই।
     *   টেস্টটা থাকতে হবে, দরজার নাম ধরতে হবে, আর দরজার নিজের না-উত্তর (৪০১ বা ৪০৩) দেখতে হবে; দরজার পেছনে অন্তত একটা রুট
     *   থাকতে হবে (মরা সারি নয়)।
     */
    public function test_every_key_door_is_proved_by_its_own_test(): void
    {
        $used = [];

        foreach ($this->ourRoutes() as $route) {
            // ⓘ every door on the route, not only the first: a buyer's page is behind the shop door AND the buyer door (20 Dec 2026)
            foreach ($this->doorsOf($route) as $door) {
                $used[$door] = true;
            }
        }

        foreach (self::DOORS_THAT_CHECK_THEIR_OWN_KEY as $door => $row) {
            [$why, $proof, $refusal] = $row;
            $generic = (bool) ($row[3] ?? false);
            $this->assertTrue(class_exists($door), "{$door} — দরজার ক্লাসটাই নেই");
            $this->assertNotSame('', trim($why), "{$door} — কারণ লেখা নেই");
            if (! $generic) {
                $this->assertArrayHasKey($door, $used, "{$door} — কোনো রুট এই দরজার পেছনে নেই; সারিটা মুছুন");
            }

            $file = base_path('tests/'.str_replace('\\', '/', substr($proof, strlen('Tests\\'))).'.php');
            $this->assertFileExists($file, "{$door} — প্রমাণের টেস্ট {$proof} নেই");
            $source = (string) file_get_contents($file);
            $this->assertStringContainsString(class_basename($door), $source, "{$proof} দরজাটার নামই ধরে না");
            $this->assertContains($refusal, [401, 403, 404], "{$door} — না-উত্তর ৪০১, ৪০৩ বা ৪০৪ হতে হবে");
            $this->assertStringContainsString('assertStatus('.$refusal.')', $source, "{$proof} চাবি ছাড়া {$refusal} দেখে না");
        }
    }

    /**
     * ⭐ সাধারণ দরজার প্রতিটা ধরন — রুটে বসা প্রতিটা `TokenDoor:<ধরন>`: ধরনটা চুক্তি মানে, কারণ লেখে, আর tests/-এর কোনো
     *   টেস্ট ধরনটার নাম ধরে ৪০৪ দেখে (সেখানে মেয়াদ-পেরোনো বা বাতিল টোকেন)। নইলে দরজা থাকলেও ধরনের নিজের খোঁজ অপ্রমাণিত।
     */
    public function test_every_token_door_kind_is_proved(): void
    {
        $kinds = [];

        foreach ($this->ourRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, \App\Http\Middleware\TokenDoor::class.':')) {
                    $kinds[substr($middleware, strlen(\App\Http\Middleware\TokenDoor::class) + 1)][] = $route->getName() ?? $route->uri();
                }
            }
        }

        $tests = '';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('tests'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with((string) $file, 'Test.php')) {
                $tests .= "\n".file_get_contents((string) $file);
            }
        }

        $unproved = [];
        foreach ($kinds as $kind => $routes) {
            if (! class_exists($kind) || ! is_subclass_of($kind, \App\Core\Contracts\OpensByToken::class)) {
                $unproved[] = "{$kind} — OpensByToken নয় (".implode(', ', $routes).')';

                continue;
            }
            if (trim(app($kind)->reason()) === '') {
                $unproved[] = "{$kind} — reason() খালি";
            }
            if (! preg_match('/'.preg_quote(class_basename($kind), '/').'.{0,4000}?(assertNotFound\(\)|assertStatus\(404\))/s', $tests)) {
                $unproved[] = "{$kind} — কোনো টেস্ট ধরনটার নাম ধরে ৪০৪ দেখে না";
            }
        }

        $this->assertSame([], $unproved, implode("\n", ['টোকেন-দরজার এই ধরনগুলো অপ্রমাণিত:', ...$unproved]));
    }

    /** রুটটা কোন নিজের-চাবির দরজার পেছনে — `Class` বা `Class:scope` */
    /** @return list<string> every key door on the route, outermost first */
    private function doorsOf(Route $route): array
    {
        $doors = [];
        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }
            foreach (array_keys(self::DOORS_THAT_CHECK_THEIR_OWN_KEY) as $door) {
                if ($middleware === $door || str_starts_with($middleware, $door.':')) {
                    $doors[] = $door;
                }
            }
        }

        return array_values(array_unique($doors));
    }

    private function doorOf(Route $route): ?string
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }
            foreach (array_keys(self::DOORS_THAT_CHECK_THEIR_OWN_KEY) as $door) {
                if ($middleware === $door || str_starts_with($middleware, $door.':')) {
                    return $door;
                }
            }
        }

        return null;
    }

    private function hasCanMiddleware(Route $route): bool
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:')) {
                return true;
            }
        }

        return false;
    }

    /**
     * পদ্ধতিটা নিজেই অনুমতি দেখে কি না।
     *
     * ── কেন এক ধাপ ভেতরেও দেখা হয় ───────────────────────────────────
     * সংযুক্তির তিনটা পদ্ধতিই `authorizeAttaching()` নামের একটা নিজস্ব
     * সহায়ক ডাকে, আর `authorize()` ডাকা হয় সেটার ভেতরে। শুধু পদ্ধতির
     * শরীর দেখলে তিনটাই "বিনা পাহারায়" বলে ধরা পড়ত — অথচ পাহারা
     * আছে, আর এক জায়গায় থাকাটাই ঠিক।
     *
     * এক ধাপেই থামা: দুই ধাপ খুঁজলে টেস্টটা এমন কিছু "প্রমাণ" করতে
     * শুরু করত যা সে আসলে বোঝে না।
     */
    private function authorizesItself(Route $route): bool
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

        if (preg_match('/\bauthorize\w*\s*\(/', $body) === 1) {
            return true;
        }

        preg_match_all('/\$this->(\w+)\s*\(/', $body, $calls);

        foreach ($calls[1] as $helper) {
            $inner = $this->bodyOf($class, $helper);

            if ($inner !== null && preg_match('/\bauthorize\w*\s*\(/', $inner) === 1) {
                return true;
            }
        }

        return false;
    }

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
}
