<?php

use App\Core\Services\FormIsNotSubmittedTwice;
use Illuminate\Support\Facades\Schedule;

/*
 * নির্ধারিত কাজ।
 *
 * সার্ভার অফিসের একটা মেশিন, তাই এখানে যা লেখা আছে তা সত্যিই চলতে হলে
 * উইন্ডোজে একটা Task Scheduler এন্ট্রি লাগে:
 *
 *     php artisan schedule:run   — প্রতি মিনিটে
 *
 * ওই এন্ট্রিটা না থাকলে নিচের কিছুই চলবে না, আর কেউ টের পাবে না —
 * বিশেষ করে ব্যাকআপ, যেটার অনুপস্থিতি জানা যায় ঠিক সেই দিন যেদিন
 * সেটা দরকার পড়ে।
 */

/*
 * রোজ একটা ব্যাকআপ — ঘড়ি ধরে নয়, অবস্থা ধরে।
 *
 * ── আগে যা ছিল, আর কেন ভাঙত ─────────────────────────────────────────
 * লেখা ছিল `->dailyAt('01:30')`। শিডিউলার প্রতি মিনিটে জেগে দেখে "এখন
 * কি ০১:৩০?" — আর কেবল ওই **এক মিনিটেই** হ্যাঁ বলে। মিনিটটা ফসকে গেলে
 * ওই দিন আর কোনো ব্যাকআপ হয় না, আর পরদিন পর্যন্ত কেউ জানেও না।
 *
 * ফসকানোর কারণ সাধারণ: শিডিউলার ঠিক ৬০.০ সেকেন্ড পরে চলে না (ড্রিফট
 * জমে একদিন পুরো মিনিট লাফায়), মেশিন ঘুমিয়ে থাকলে জেগে ওঠার পর সময়
 * পেরিয়ে গেছে, কিংবা ওই মিনিটে রিবুট।
 *
 * Mac mini-তে ধরা পড়েছে: ১৫, ১৭, ১৮, ১৯ আগস্ট চলেছে — ১৬ আর ২০ চলেনি।
 * লগে কোনো ভুল নেই, কারণ ভুল কিছু হয়নি; প্রশ্নটাই করা হয়নি।
 *
 * ── এখন কীভাবে ──────────────────────────────────────────────────────
 * `abos:backup-due` ঘড়ি দেখে না, **ফোল্ডার দেখে**: আজকের তারিখের ডাম্প
 * আছে কি? না থাকলে নেয়। ঘণ্টায় ঘণ্টায় প্রশ্নটা ওঠে, তাই ফসকানো মিনিট,
 * ঘুমন্ত মেশিন বা রিবুট — কোনোটাই আর ব্যাকআপ কাড়তে পারে না।
 *
 * নির্ধারিত সময়টা (`backup.daily_at`) অক্ষত: চেষ্টাটা হয় ওই মিনিটেই,
 * আর ফসকালে পরের ঘণ্টায় একই মিনিটে আবার। `hourly()` লিখলে প্রথম চেষ্টাটা
 * ০২:০০-এ পড়ত — অর্থাৎ রোজ আধা ঘণ্টা দেরিতে, বিনা কারণে।
 *
 * ── একটা সীমা, লিখে রাখা ────────────────────────────────────────────
 * সময়টা যদি রাত ২৩:৩০ হয়, তবে ওই দিনে চেষ্টা একটাই — পরের ঘণ্টায়
 * তারিখ বদলে যায়, আর তখন প্রশ্নটা নতুন দিনের। ডিপোর সময় ০১:৩০, তাই
 * এখানে দিনে বাইশটা সুযোগ থাকে; সমস্যা নেই। খুব দেরির সময় বসালে এই
 * কথাটা মনে রাখতে হবে।
 */
/*
 * খাতা মেলে কি না — রোজ, ব্যাকআপের পরে।
 *
 * ── কেন এটা এখানে বসল, ৩১ আগস্ট ২০২৬ ────────────────────────────────
 * যাচাইগুলো তৈরিই ছিল, কিন্তু পথ ছিল একটাই: কেউ পর্দাটা খুললে। অর্থাৎ
 * "খাতা মিলছে তো?" প্রশ্নটা মানুষের মনে রাখার উপর দাঁড়িয়ে ছিল, আর
 * ব্যাকআপের বেলায় ঠিক এই ভরসাটাই একবার ভেঙেছে (১৬ ও ২০ আগস্ট)।
 *
 * ── কেন ব্যাকআপের পরে ───────────────────────────────────────────────
 * ব্যাকআপ আগে নেওয়া হোক। খাতা ভাঙা থাকলেও ওই দিনের একটা কপি অন্তত
 * থাকবে — আর ভাঙা খাতার ব্যাকআপও ব্যাকআপ, ওটা থেকেই কারণ খোঁজা হয়।
 *
 * সময়টা ব্যাকআপের এক ঘণ্টা পরে, যাতে দুইটা একসাথে ডিস্ক না টানে।
 */
Schedule::command('abos:books-check')
    ->dailyAt(sprintf('%02d:%s',
        ((int) explode(':', (string) config('abos.backup.daily_at'))[0] + 1) % 24,
        explode(':', (string) config('abos.backup.daily_at'))[1],
    ))
    ->withoutOverlapping()
    ->onFailure(function () {
        logger()->critical('বইয়ের যাচাই ভেঙেছে — হাতে দেখতে হবে।');
    });

/*
 * ⭐ দেরি হওয়া অনুমোদন — প্রতি ঘণ্টায়, ২৪ সেপ্টেম্বর ২০২৬।
 *
 * ⛔ এর আগে একটা অনুরোধ **চিরকাল** পড়ে থাকতে পারত — কেউ
 * মনে করাত না, কারও কাছে যেত না।
 *
 * ⓘ ঘণ্টায়, মিনিটে নয়: সময়গুলো ঘণ্টায় মাপা (`sla_hours`),
 * তাই মিনিটে চালানো মানে ষাটবার একই প্রশ্ন করে উনষাটবার "না" শোনা।
 */
Schedule::command('abos:approvals-due')
    ->hourly()
    ->withoutOverlapping();

/*
 * নোটিশের সময়ের কাজ — প্রকাশ, মেয়াদ, তাগাদা।
 *
 * ── ⚠️ কেন ঘণ্টায়, দিনে একবার নয় ────────────────────────
 * ⓘ কেউ সকাল ১০টায় প্রকাশের সময় বসালে দিনে একবারের কাজ
 * নোটিশটা পরদিন প্রকাশ করত। ⛔ ছুটির খবর ছুটির পরদিন এলে
 * সেটা কোনো খবরই নয়।
 *
 * ⓘ একাধিকবার চলা নিরাপদ: তিনটা কাজের প্রতিটাই যা হয়ে গেছে
 * তা আবার করে না ([[NoticeScheduler]])।
 */
Schedule::command('abos:notices-due')
    ->hourly()
    ->withoutOverlapping();

/*
 * ⭐ সার্ভিস S5 — প্রস্তুত যন্ত্র নিতে না এলে ৩০/৬০/৯০ দিনে মনে করানো ([[ServiceUncollected]]); প্রতিটা ধাপে একবারই, তাই ঘণ্টায় চালানো নিরাপদ
 *   (একটা মিনিট ফসকালে দিনটা হারায় না — উপরের ব্যাকআপের শিক্ষা); ⛔ রাতে গ্রাহকের ফোনে SMS নয়, কেবল ০৯:০০–২০:০০।
 */
// ⭐ সার্ভিসের ফাঁক ১৬ — মেরামতের ওয়ারেন্টি শেষের আগে একবার মনে করানো (সেটিং ০ = বন্ধ)
// ⭐ সার্ভিসের ফাঁক ১৭ — কোটেশনে চুপ থাকা গ্রাহককে একবার মনে করানো (দিনের বেলায়)
Schedule::command('service:quote-waiting')
    ->hourly()
    ->between('09:00', '20:00')
    ->withoutOverlapping();

Schedule::command('service:warranty-ending')
    ->dailyAt('10:00')
    ->withoutOverlapping();

// ⭐ রিওয়ার্ড পয়েন্ট — মেয়াদ ফুরানো পয়েন্ট বন্ধ, জন্মদিনের বোনাস, মেয়াদের আগাম SMS; সকালে, যাতে SMS রাতে না যায় ([[PointsProgram]])
Schedule::command('promotion:points-nightly')
    ->dailyAt('09:05')
    ->withoutOverlapping();

// ⭐ সার্ভিসের ফাঁক ১০৯ — মেয়াদ পেরোনো প্যাকেজের বাকি দায় আয়ে
Schedule::command('service:packages-expire')
    ->dailyAt('00:20')
    ->withoutOverlapping();

// ⭐ পরের অর্থবছর শুরুর ক'দিন আগে খোলা, আর আজকের বছরকে চলতি করা — সব রাতের কাজের আগে ([[YearRoll]])
Schedule::command('accounts:year-roll')
    ->dailyAt('00:02')
    ->withoutOverlapping();

// ⭐ মেয়াদ পেরোনো গিফট কার্ডের বাকি আয়ে — প্রতি রাতে, হাতে বোতাম চাপার অপেক্ষা নয় (IFRS 15; [[PosGiftBreakage]])
Schedule::command('pos:gift-breakage')
    ->dailyAt('00:22')
    ->withoutOverlapping();

// ⭐ আগাম-ইঞ্জিন — সদস্যপদের দিনের আয়, তারপর মেয়াদের breakage ([[PrepaidNightly]])
Schedule::command('prepaid:nightly')
    ->dailyAt('00:25')
    ->withoutOverlapping();

// ⭐ গ্রাহক ধরে রাখা (বিউটি B4) — প্রতি ঘণ্টায়; মতামত বিলের X ঘণ্টা পরে, আবার বুকিং আর শুভেচ্ছা দিনের ১০–২০টায়; সব ধরন কোম্পানি চালু না করলে বন্ধ
Schedule::command('retention:run')
    ->hourlyAt(10)
    ->withoutOverlapping();

// ⭐ সদস্যপদের নবায়ন (বিউটি) — সকাল ১০:৩৫-এ: grace পেরোনো বন্ধ, তারপর মেয়াদ সামনে এমনদের পে-লিংক (কোম্পানি চালু না করলে কেবল বন্ধ করার কাজ)
Schedule::command('beauty:renewals')
    ->dailyAt('10:35')
    ->withoutOverlapping();

// ⭐ সার্ভিসের ফাঁক ১২১ — "না" বলা কাজের মনে করানো
Schedule::command('service:declined-work')
    ->dailyAt('10:30')
    ->withoutOverlapping();

// ⭐ সার্ভিসের ফাঁক ১১৯ — চুক্তি ছাড়া রক্ষণাবেক্ষণের মনে করানো
Schedule::command('service:maintenance-due')
    ->dailyAt('10:20')
    ->withoutOverlapping();

// ⭐ সার্ভিসের ফাঁক ১০৩ — চুক্তি শেষের আগে নবায়নের SMS
Schedule::command('service:contracts-ending')
    ->dailyAt('10:10')
    ->withoutOverlapping();

// ⭐ সার্ভিসের ফাঁক ৭০ — মেরামতের পরে একবার "দেখিয়ে নিন"
Schedule::command('service:follow-up')
    ->dailyAt('10:30')
    ->withoutOverlapping();

Schedule::command('service:uncollected')
    ->hourly()
    ->between('09:00', '20:00')
    ->withoutOverlapping();

/*
 * ⭐ সার্ভিসের ফাঁক ৪১ — অনলাইন অনুরোধের আগের দিন মনে করানো ([[ServiceBookingRemind]]); প্রতিটায় একবারই, বিকেলে।
 */
Schedule::command('service:booking-remind')
    ->hourly()
    ->between('16:00', '20:00')
    ->withoutOverlapping();

/*
 * ⭐ সার্ভিস S6 — চুক্তির রক্ষণাবেক্ষণের ৩ দিন আগে মনে করানো ([[ServiceVisitsDue]]); প্রতিটায় একবারই, দিনের বেলায়।
 */
Schedule::command('service:visits-due')
    ->hourly()
    ->between('09:00', '20:00')
    ->withoutOverlapping();

/*
 * ⭐ সার্ভিসের ফাঁক ৫ — SLA-র আগাম সতর্ক, দেরির খবর আর ম্যানেজারকে জানানো ([[ServiceSlaDue]]); প্রতি ধাপে প্রতিটা একবারই।
 */
Schedule::command('service:sla-due')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

/*
 * ⭐ সার্ভিসের ফাঁক ৮৩ — বিশেষ অর্ডারের মাল মজুদে এলে কাজ নিজে মেরামতে আর গ্রাহককে SMS ([[ServicePartsArrived]])।
 */
Schedule::command('service:parts-arrived')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

/*
 * ⭐ সার্ভিসের ফাঁক ১৯৩ — কথার দিন পেরোনো কাজের গ্রাহককে দেরির SMS, একবার ([[ServiceLateNotice]])।
 */
Schedule::command('service:kpi-weekly')
    ->weeklyOn(1, '08:00')
    ->onOneServer()
    ->withoutOverlapping(60); // ⭐ সার্ভিসের ফাঁক ২২৮ — সোমবার সকালে আগের সপ্তাহের KPI ([[ServiceKpiWeekly]]); কোম্পানির সুইচে, ডিফল্ট বন্ধ

Schedule::command('service:equipment-due')
    ->dailyAt('08:30')
    ->onOneServer()
    ->withoutOverlapping(60); // ⭐ সার্ভিসের ফাঁক ২৩৭ — গ্রাহকের যন্ত্রের সার্ভিস বাকি ([[ServiceEquipmentDue]]); কোম্পানির সুইচে, ডিফল্ট বন্ধ

Schedule::command('service:aging-notice')
    ->dailyAt('08:40')
    ->onOneServer()
    ->withoutOverlapping(60); // ⭐ সার্ভিসের ফাঁক ২৫৭ — পুরনো খোলা কাজের খবর ([[ServiceAgingNotice]]); কোম্পানির সুইচে, ডিফল্ট বন্ধ

Schedule::command('service:hold-resume')
    ->dailyAt('06:10')
    ->onOneServer()
    ->withoutOverlapping(60); // ⭐ সার্ভিসের ফাঁক ১৯৫ — আটকের শেষ দিনে কাজ নিজে ছাড়া পায় ([[ServiceHoldResume]])

Schedule::command('service:clock-stop')
    ->everyFifteenMinutes()
    ->onOneServer()
    ->withoutOverlapping(10); // ⭐ সার্ভিসের ফাঁক ২০০ — দিনের শেষের সময় পেরোলে ভুলে চলা কাজের ঘড়ি থামে ([[ServiceClockStop]])

Schedule::command('service:late-notice')
    ->dailyAt('10:15')
    ->onOneServer()
    ->withoutOverlapping(60);

/*
 * ⭐ সার্ভিসের ফাঁক ১২৮ — অলস কাজের ধরা যন্ত্রাংশ তাকে ফেরে ([[ServicePartsIdle]])।
 */
Schedule::command('service:parts-idle')
    ->dailyAt('05:40')
    ->withoutOverlapping();

/*
 * ⭐ দিন পেরোনো "মজুদ ধরে রাখা" মুক্ত — কোম্পানি ধরে ধরে ([[CustomerHoldsExpire]]; মালিক, MRG, ২০ ডিসেম্বর ২০২৬)।
 */
Schedule::command('sales:customer-holds-expire')
    ->dailyAt('00:20')
    ->withoutOverlapping();

/*
 * ⭐ সার্ভিসের ফাঁক ১৩০ — মালিকের দৈনিক সার্ভিস সারাংশ SMS-এ ([[ServiceDigestCommand]])।
 */
Schedule::command('service:digest')
    ->dailyAt('21:30')
    ->withoutOverlapping();

/*
 * ⭐ সার্ভিসের ফাঁক ৮৫ — চুক্তির নিয়মিত রক্ষণাবেক্ষণ: সময় হলে কাজ খোলা, মেয়াদ শেষে বাদ, দেওয়া হলে "হলো" ([[ServiceContractVisits]])।
 */
Schedule::command('service:contract-visits')
    ->dailyAt('06:10')
    ->withoutOverlapping();

/*
 * ⭐ কমার্স গ্যাপ ৩০ — টাকা না আসা আগাম-টাকার অর্ডার দোকানের ঠিক করা ঘণ্টা পরে নিজে বাতিল ([[UnpaidOrderCancels]])।
 * ⓘ দোকানে সুইচ না দিলে কিছুই করে না; ⛔ রাতে ক্রেতার ফোনে SMS নয় — কেবল ০৮:০০–২১:০০ (রাতের অর্ডার সকালে বাতিল হয়)।
 */
Schedule::command('commerce:unpaid-cancels')
    ->everyFifteenMinutes()
    ->between('08:00', '21:00')
    // ⓘ রিভিউ — মাঝপথে মরলে তালা ৩০ মিনিটে ছাড়ে (ডিফল্ট ২৪ ঘণ্টা কাজ বন্ধ রাখত)
    ->withoutOverlapping(30);

/*
 * ⭐ অনলাইনের টাকা: ক্রেতা টাকা দিয়ে ব্রাউজার বন্ধ করলে বা গেটওয়ের উত্তর হারালে — গেটওয়ের সার্ভারকে আবার জিজ্ঞেস
 *    (দোকান আর বিউটির পে-লিংক; ১০ মিনিট থেকে ২ দিনে পাঁচবার)। গেটওয়ে না বসালে কিছুই করে না।
 */
Schedule::command('payments:recheck')
    ->everyFiveMinutes()
    ->withoutOverlapping(30);

/*
 * ⭐ চলতি পার্সেল কোথায় — কুরিয়ারের সার্ভারে নিজে থেকে জিজ্ঞেস, প্রতিটা ৩ ঘণ্টায় একবার; পার্সেল না থাকলে কিছুই করে না।
 */
Schedule::command('commerce:parcels-refresh')
    ->everyThirtyMinutes()
    ->withoutOverlapping(60);

/*
 * ⭐ দিনশেষে কোম্পানিতে — ডিস্ট্রিবিউটরের ABOS থেকে কোম্পানির সেলস ইন্টেলিজেন্সে (নমুনা v5; ৫ ডিসেম্বর ২০২৬)।
 * ⓘ ১৫ মিনিটে একবার: প্রতিটা সংযোগের নিজের সময় (ডিফল্ট ২২:০০) পেরোলে সেদিনেরটা যায়; আগে গেলে কিছুই করে না।
 */
Schedule::command('abos:send-to-company')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

/*
 * ⭐ Google Sheet থেকে বিক্রয় (মালিক, ৭ ডিসেম্বর ২০২৬: "গুগল শিট থেকে … ডাটা কানেক্ট করে নিতে পারে যাতে")।
 * ⓘ ১৫ মিনিটে একবার — শিটের লিংকওয়ালা প্রতিটা চালু সংযোগ ([[SyncSalesSheets]])।
 */
Schedule::command('abos:sales-sheets')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

/*
 * ⭐ ইমেইলে বিক্রয়ের ফাইল (পরিকল্পনার গ-৭; নমুনা v6: "ইমেইল আসার 2 মিনিটে")।
 * ⓘ দুই মিনিটে একবার — সার্ভারে ইনবক্স না থাকলে কিছুই করে না ([[PullMailedSales]])।
 */
Schedule::command('abos:sales-mail')
    ->everyTwoMinutes()
    ->withoutOverlapping();

/*
 * ⭐ সেলস ইন্টেলিজেন্সের রোজ সকালের সারাংশ (পরিকল্পনার গ-১০) — ১৫ মিনিটে একবার দেখে কার সময় হয়েছে; দিন + মানুষ একবারই
 *   ([[SendMorningSummaries]])।
 */
Schedule::command('abos:si-morning-mail')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

Schedule::command('abos:backup-due')
    ->hourlyAt((int) explode(':', (string) config('abos.backup.daily_at'))[1])
    ->when(fn () => now()->format('H:i') >= (string) config('abos.backup.daily_at'))
    ->withoutOverlapping()

    /*
     * ⚠️ আউটপুটটা ফাইলে রাখা — ১৫ সেপ্টেম্বর ২০২৬-এ যোগ।
     *
     * ⛔ এটা না থাকায় ছয় দিনের ব্যর্থতার **কারণটা কোথাও লেখা ছিল না**।
     * `proc_open`-এর ভুলটা কমান্ডের আউটপুটে থেকে যেত — যেখানে কেউ
     * তাকায় না, কারণ সেটা কোথাও যেত না।
     *
     * ── ⭐ আমি এখানে একটা ভুল লিখেছিলাম, আর সেটা সংশোধন করছি ─────────
     * আগে এখানে লেখা ছিল "শিডিউলার exit code দেখে ঐ লাইনটা লেখে না"।
     * ⛔ **কথাটা মিথ্যা।** [[ScheduleRunCommand::runEvent()]] শেষ করে
     * `return $event->exitCode == 0;` দিয়ে, আর ঐ উত্তরটাই `DONE` না
     * `FAIL` ঠিক করে। ⓘ অর্থাৎ শিডিউলার সৎ — সে `FAIL`-ই লিখত।
     *
     * ⚠️ তাহলে ছয় দিন কেউ জানল না কেন? কারণ `FAIL` লেখা হচ্ছিল এমন
     * এক ফাইলে **যা কেউ খোলে না**। ⭐ রোগটা শিডিউলারের সততায় ছিল না,
     * ছিল আমাদের তাকানোয় — আর ঠিক সেজন্যই নিচের পাহারাটা লগে ফিসফিস
     * করে না, `logger()->critical()` আর non-zero exit দিয়ে চিৎকার করে।
     *
     * ⓘ দাবিটা এখন মাপা হয়:
     * [[TheBackupSaidDoneForSixDaysTest::test_the_scheduler_is_told_the_truth_about_a_failed_backup]]
     *
     * ⓘ এখন কারণটা `storage/logs/backup.log`-এ, আর সেই ফাইলটাই খোঁজার
     * প্রথম জায়গা।
     */
    ->appendOutputTo(storage_path('logs/backup.log'))

    ->onFailure(function () {
        // ব্যর্থ ব্যাকআপ নীরবে যেতে দেওয়া যায় না — সবাই ভাববে ব্যাকআপ
        // আছে, অথচ নেই
        logger()->critical('রাতের ব্যাকআপ ব্যর্থ হয়েছে — হাতে দেখতে হবে।');
    });

/*
 * ⭐ পাহারা: শেষ সফল ব্যাকআপ কত পুরনো — আর সেটাই আজকের আসল শিক্ষা।
 *
 * ── কেন এটা উপরের `onFailure`-এর পরেও লাগে ──────────────────────────
 * `onFailure` ধরে **যখন কমান্ড চলে আর ব্যর্থ হয়**। ⛔ কিন্তু ছয় দিন ধরে
 * যা ঘটেছে তার কিছুই ওটা ধরত না: কমান্ডটা চলত, ব্যর্থ হত, আর কেউ জানত
 * না — কারণ সতর্কবার্তাটা যেত এমন এক লগে যা কেউ খোলে না।
 *
 * ⚠️ আর যদি cron নিজেই বন্ধ হয়ে যায়, বা `->when()` কোনোদিন সত্যি না হয়,
 * তখন `onFailure` **কোনোদিন ডাকাই হয় না** — নীরবতা তখন সাফল্যের মতোই
 * দেখায়।
 *
 * ⭐ তাই এই পাহারাটা কমান্ডের দাবি দেখে না, **ফাইলটা দেখে**: শেষ কাজের
 * ডাম্প ৪৮ ঘণ্টার বেশি পুরনো হলে চিৎকার করে।
 *
 * ⓘ দিনে দুইবার, কারণ একবার হলে ঐ একটা ডাকই মিস হলে আরেক দিন যেত।
 */
Schedule::command('abos:backup-fresh')
    ->twiceDaily(9, 21)
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/backup.log'));

/*
 * নির্ধারিত রিপোর্ট — প্রতি পনেরো মিনিটে "কার সময় হয়েছে" দেখে।
 *
 * এত ঘন ঘন, কারণ সূচির সময় যেকোনো মিনিট হতে পারে (সকাল ৮:০৭); ঘণ্টায়
 * একবার দেখলে ওই সূচিটা ৫৩ মিনিট দেরিতে চলত। withoutOverlapping — একটা
 * বড় রিপোর্ট চললে পরের রানটা তার ঘাড়ে চড়ে বসে না।
 */
/*
 * ⭐ বাকি নিয়ন্ত্রণের রোজকার কাজ — সকালে একবার: ঝুঁকির দিনের ছবি আর শেষ হয়ে আসা অস্থায়ী সীমার খবর (বাকি নিয়ন্ত্রণ ধাপ ৩)।
 * ⓘ বারবার চললেও একই দিনের একটাই ছবি, একই খবর একবারই ([[CreditDaily]])।
 */
Schedule::command('abos:credit-due')
    ->dailyAt('06:40')
    ->withoutOverlapping();

/*
 * ⭐ সময়-বাঁধা রোল — রাত বারোটার পরপরই: শেষ দিন পেরোনো রোল ওঠে, শুরুর দিন আসা রোল বসে, শেষের আগের দিন খবর
 * ([[RoleTermsDue]]; রোলের পাতার নমুনা, মালিক "ok", ২০ নভেম্বর ২০২৬)। ⓘ লগইনের মুহূর্তেও দেখা হয় ([[RoleTerms::expireFor()]])।
 */
Schedule::command('abos:role-terms')
    ->dailyAt('00:05')
    ->withoutOverlapping();

// ⭐ অচল লগইন — আগে খবর, তারপর বন্ধ; কেবল যে কোম্পানিতে নিয়মটা চালু ([[IdleLogins]]; মালিক, ২ জানুয়ারি ২০২৭)
Schedule::command('abos:idle-logins')
    ->dailyAt('00:25')
    ->withoutOverlapping();

Schedule::command('abos:reports-due')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onFailure(function () {
        logger()->critical('নির্ধারিত রিপোর্ট চালানো ব্যর্থ হয়েছে — হাতে দেখতে হবে।');
    });

/*
 * ⛔ দ্বৈত-জমার টোকেনগুলো ছাঁটাই — রোজ একবার।
 *
 * ── কেন সারিগুলো জমে ─────────────────────────────────────────────────
 * প্রতিটা জমায় `submitted_forms`-এ একটা সারি বসে (রেন্ডারে নয় — সেটা
 * ইচ্ছাকৃত, নাহলে প্রতিটা পাতা দেখাও একটা সারি লিখত)। ⓘ দিনে কয়েকশো
 * জমা মানে বছরে লাখখানেক সারি — ছোট, কিন্তু অসীম নয় এমন কিছু রাখাই
 * ভালো।
 *
 * ── ⚠️ কেন খুব তাড়াতাড়ি মোছা যায় না ─────────────────────────────────
 * সারিটা কেবল দ্বৈত-জমা ঠেকায় না, **প্রথম জমার ফলটাও ধরে রাখে**
 * (`result_url`)। ⛔ তাড়াতাড়ি মুছলে কেউ পুরনো ট্যাব থেকে জমা দিলে
 * টোকেনটা আর চেনা যেত না, আর **নতুন একটা সারি তৈরি হত** — অর্থাৎ রোগটা
 * ফিরে আসত, শুধু দেরিতে আর আরও দুর্বোধ্যভাবে।
 *
 * ⭐ মেয়াদটা [[FormIsNotSubmittedTwice::KEEP_DAYS]]-এ, হাতে লেখা সংখ্যা
 * নয় — সেবাটাই জানে কতদিন তার নিজের সারি দরকার।
 */
/*
 * ⭐ চাকরি ছাড়ার দিন পেরোলে লগইন বন্ধ — আগে থেকে নোটিশ দেওয়া কর্মী (ISO A.5.18; [[LeaversLoseTheirLogin]], a6, ২০ অক্টোবর ২০২৬)
 */
Schedule::command('abos:hr-leavers')
    ->dailyAt('00:20')
    ->withoutOverlapping();

/*
 * ⭐ অর্জিত ছুটির জের — আগের বছরের সমাপনী এই বছরে (শ্রম আইন ধারা ১১৭; [[CarryEarnedLeave]], a6, ২১ অক্টোবর ২০২৬)।
 * ⓘ রোজ, বছরে একবার নয়: কাজটা বারবার চালানো যায় (একই সারি নতুন করে), তাই ১ জানুয়ারি ফসকালেও পরের ভোরে বসে, আর আগের
 * বছরের দেরিতে লেখা হাজিরা বা প্রত্যাহার করা ছুটিও জেরে ধরা পড়ে।
 */
Schedule::command('abos:hr-carry-earned-leave')
    ->dailyAt('00:40')
    ->withoutOverlapping();

Schedule::call(fn () => app(FormIsNotSubmittedTwice::class)->prune())
    ->dailyAt('02:10')
    ->name('submitted-forms-prune')
    ->withoutOverlapping();

/*
 * ⭐ কিউ সত্যিই চালানো — ১৭ সেপ্টেম্বর ২০২৬, নিরীক্ষার ধাপ ২।
 *
 * ── ⛔ কী ভাঙা ছিল ───────────────────────────────────────────────────
 * `QUEUE_CONNECTION=database`, `jobs` টেবিল আছে, কনফিগ নিখুঁত — আর
 * **কোনো ওয়ার্কার কোনোদিন চলেনি**। ⓘ তাই কেউ কিউ ব্যবহারও করেননি:
 * [[PasswordResetController]]-এ লেখা আছে চিঠিটা কিউতে দেওয়া যেত, কিন্তু
 * দিলে ওটা *"টেবিলে বসে থাকত আর কোনোদিন যেত না"*।
 *
 * ⚠️ এটা আজকের ব্যাকআপের রোগটারই যমজ: **ব্যবস্থাটা আছে বলে মনে হয়,
 * কিন্তু কিছুই করে না।** পরের কেউ `ShouldQueue` বসিয়ে দিলে কাজটা নীরবে
 * হারাত — কোনো ভুলবার্তা ছাড়াই, কারণ কিউতে ঢোকা মানেই সফল বলে ধরা হয়।
 *
 * ── ⓘ কেন `queue:work`, `--daemon` নয় ────────────────────────────────
 * শেয়ার্ড হোস্টিংয়ে (cPanel) কোনো supervisor নেই, আর দীর্ঘ প্রক্রিয়া
 * রাখা যায় না — হোস্ট ওটা মেরে ফেলে। ⭐ তাই প্রতি মিনিটে একবার এসে
 * **যা জমেছে তা শেষ করে চলে যাওয়া**, আর সেটাই cron-এর স্বভাবের সাথে মেলে।
 *
 *   --stop-when-empty   কাজ ফুরালেই বেরিয়ে যায়, বসে থাকে না
 *   --max-time=50       ৫০ সেকেন্ডের বেশি নয়, তাই পরের মিনিটে ঠোকাঠুকি হয় না
 *   --tries=3           সাময়িক ব্যর্থতা (SMTP আটকে যাওয়া) তিনবার চেষ্টা পায়
 *
 * ⓘ কিছু জমা না থাকলে খরচ কার্যত শূন্য — একটা PHP প্রক্রিয়া চালু হয়ে
 * সাথে সাথেই বেরিয়ে যায়।
 */
/*
 * ⭐ বিজ্ঞপ্তির আবার-চেষ্টা আর মাধ্যমের স্বাস্থ্য — বিজ্ঞপ্তি ব্যবস্থাপনা, ধাপ ২ (মালিকের স্পেক, ১০ অক্টোবর ২০২৬)।
 *
 * ⓘ পাঠানো নিজে নিচের `queue:work`-এ (database কিউ); এই কমান্ড কেবল সময় হওয়া আবার-চেষ্টা কিউয়ে দেয় আর আটকে থাকা সারি
 * ছাড়ায় ([[DeliveryService::retryDue()]])। স্বাস্থ্য ঘণ্টায় একবার — কিছু পাঠায় না, কেবল "সংযুক্ত কি" লেখে।
 */
Schedule::command('abos:notifications-deliver')->everyMinute()->withoutOverlapping();
Schedule::command('abos:notifications-health')->hourly()->withoutOverlapping();
// ⭐ বিজ্ঞপ্তি ব্যবস্থাপনা, ধাপ ৩ — সূচিমতো খবর (প্রতি মিনিটে) আর দিনের/সপ্তাহের সারসংক্ষেপ (প্রতি ঘণ্টায়)
Schedule::command('abos:notifications-schedule')->everyMinute()->withoutOverlapping();
Schedule::command('abos:notifications-digest')->hourly()->withoutOverlapping();
// ⭐ অফিসের SMS ফোন — নিয়ে চুপ থাকা SMS আবার সারিতে, ২ ঘণ্টার বেশি অপেক্ষা হলে মালিককে খবর (নমুনা ধাপ ২; [[SmsWatch]])
Schedule::command('abos:sms-watch')->everyFiveMinutes()->withoutOverlapping();
// ⭐ বাকির তাগাদা, নিজে থেকে — পাঁচ মিনিট পরপর দেখে কার সময় হলো; একজন দিনে একবারই (নমুনা HUXqpfhxng8823eEFrvH54 ট্যাব ঙ; [[PartyReminders]])
Schedule::command('abos:party-reminders')->everyFiveMinutes()->withoutOverlapping();
// ⭐ ওষুধ আবার কেনার মনে-করানো SMS — ঘণ্টায় একবার, যার দিন এসেছে (১৮ ডিসেম্বর ২০২৬; [[RefillReminders]])
Schedule::command('abos:refill-reminders')->hourly()->withoutOverlapping();
// ⭐ কোপাইলটের সকালের খবর — সকাল ৮টায়, প্রত্যেকের নিজের চাবির নজর ([[CopilotMorning]])
Schedule::command('abos:copilot-morning')->dailyAt('08:00')->withoutOverlapping();
// ⭐ পণ্যের নামের মানে-ছাপ — রাতে, কেবল নতুন বা বদলানো নাম ([[CopilotMeaning]], ১৩ নভেম্বর ২০২৬)
Schedule::command('abos:copilot-meaning')->dailyAt('03:20')->withoutOverlapping();
// ⭐ বিজ্ঞপ্তি ব্যবস্থাপনা, ধাপ ৪ — আর্কাইভ আর রাখার মেয়াদ। ⓘ ঘণ্টায় একবার, দিনে একবার নয়: ব্যাকআপের শিক্ষা (উপরে) — এক
//   মিনিট ফসকালে গোটা দিন বাদ যেত; কাজটা বারবার চালালেও একই ফল, আর প্রতিবার সীমিত সারি
Schedule::command('abos:notifications-retention')->hourlyAt(41)->withoutOverlapping();

// ⓘ মেয়াদ-শেষ ফোনের টোকেন — আর কিছু খোলে না, কেবল জমে (নিরীক্ষা, অংশ ৮; ২৯ ডিসেম্বর ২০২৬)
// ⭐ পেছনে তৈরি তালিকার ফাইল — সাত দিন পরে মোছে ([[ExportDesk]])
Schedule::command('abos:exports-prune')->dailyAt('03:55')->withoutOverlapping();
Schedule::command('sanctum:prune-expired --hours=168')->dailyAt('03:50')->withoutOverlapping();
// ⭐ Messenger: a ring nobody answered in 45 s → missed, and the ringing phones are told to stop ([[SweepRingingCalls]])
Schedule::command('messenger:sweep-calls')->everyMinute()->withoutOverlapping();

Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/queue.log'))
    ->onFailure(function () {
        /*
         * ⚠️ ব্যর্থ কাজ নীরবে `failed_jobs`-এ জমতে দেওয়া যায় না।
         *
         * ⓘ ওটা একটা টেবিল যা কেউ খোলে না — ঠিক যেমন `schedule.log`
         * কেউ খুলত না, আর ব্যাকআপ ছয় দিন ব্যর্থ হয়েছিল।
         */
        logger()->critical('কিউয়ের কাজ চালানো ব্যর্থ হয়েছে — failed_jobs দেখতে হবে।');
    });

/*
 * ⭐ মেয়াদ ও তাগাদার আগাম খবর — অর্থের মানচিত্র §১৪ক ও §১৪খ,
 * ২১ সেপ্টেম্বর ২০২৬।
 *
 * ── ⓘ কেন দিনে একবার, আর কেন সকালে ──────────────────────────────────
 * তারিখগুলো দিন ধরে গোনা, তাই ঘণ্টায় একবার দেখে কোনো লাভ নেই — একই
 * দিনে দ্বিতীয়বার দেখলে উত্তর বদলায় না। ⭐ সকাল ৮টা, কারণ খবরটা
 * অফিসের দিন **শুরুর** সময় কাজে লাগে: "আজ কাকে ফোন করতে হবে" প্রশ্নের
 * উত্তর সন্ধ্যায় পেলে একটা দিন নষ্ট।
 *
 * ⚠️ পুনরাবৃত্তি এখানে আটকানো হয় না, আটকায় [[DueNotices::QUIET_DAYS]] —
 * একই কাগজের খবর সাত দিনে একবার। ⛔ শিডিউলে সপ্তাহে একবার রাখলে ঠিক
 * ঐ দিনটা মিস হলে পুরো সপ্তাহ চলে যেত।
 */
/*
 * ⭐ মাসের ভাড়া মাসের শুরুতে প্রদেয় — মালিকের সিদ্ধান্ত প্র২, ৬ অক্টোবর ২০২৬ ([[RentAccrue]], [[RentalAccrualService]])।
 *
 * ⓘ ঘণ্টায় একবার, চলতি মাসের জন্য: যা বসেছে তা আবার বসে না, তাই বারবার প্রশ্ন করায় ক্ষতি নেই — আর একটা মিনিট ফসকালে মাসের
 * প্রথম দিনটা হারায় না (ব্যাকআপের শিক্ষা, উপরে)। মাসের মাঝে খোলা চুক্তিও পরের ঘণ্টায় ধরা পড়ে।
 */
Schedule::command('abos:rent-accrue')
    ->hourlyAt(10)
    ->withoutOverlapping()
    ->onFailure(function () {
        logger()->critical('মাসের প্রদেয় ভাড়া বসানো ব্যর্থ হয়েছে — হাতে দেখতে হবে।');
    });

/*
 * ⭐ সমন্বয় জাবেদা নিজের উল্টো দাখিলার তারিখে উল্টায় — ভাউচারের পরিকল্পনা ৩ঘ (fe, ৭ অক্টোবর ২০২৬; [[AdjustingReverse]])।
 * ⓘ ঘণ্টায় একবার: একটা জাবেদা একবারই উল্টায় (অনন্য index), তাই বারবার দেখায় ক্ষতি নেই, আর একটা মিনিট ফসকালে দিনটা হারায় না।
 */
Schedule::command('abos:adjusting-reverse')
    ->hourlyAt(20)
    ->withoutOverlapping()
    ->onFailure(function () {
        logger()->critical('সমন্বয় জাবেদা নিজে উল্টানো ব্যর্থ হয়েছে — হাতে দেখতে হবে।');
    });

/*
 * ⭐ মাসের অবচয় — মাসের প্রথম দিনে গত মাসেরটা, কেবল যেখানে মালিক `accounts.asset.auto_run` চালু করেছেন
 * (স্থায়ী সম্পদ ধাপ ২; [[AssetDepreciate]])। ⓘ ডিফল্টে কোথাও কিছু হয় না — দৌড় হাতে, আগে দেখে।
 */
Schedule::command('abos:depreciate')
    ->monthlyOn(1, '02:40')
    ->withoutOverlapping()
    ->onFailure(function () {
        logger()->critical('মাসের অবচয় নিজে বসানো ব্যর্থ হয়েছে — হাতে দেখতে হবে।');
    });

/*
 * ⭐ মালিকের কেন্দ্রের রাতের হিসাব — প্রতিটা কোম্পানি ও শাখার আটটা সংখ্যা (৯ অক্টোবর ২০২৬)।
 *
 * ⓘ ২৩:৫৫ — দিনের শেষ কাগজ বসার পরে, তারিখ বদলানোর আগে; "গত মাসের এই দিনে বাকি কত ছিল" এখান থেকেই পড়া হয়।
 * ⓘ তিন বছরের পুরনো সারি একই আদেশে সরে।
 *
 * ⛔ এক মিনিট নয়, ২৩:৫৫ থেকে ২৩:৫৯ প্রতি মিনিটে — ec, Executive লাইন-নিরীক্ষা, ১৪ অক্টোবর ২০২৬: এই ম্যাক মিনিতে
 * মিনিট ফসকায় (উপরে ১৬ আর ২০ আগস্ট), আর ফসকানো রাত পরে আর লেখা যায় না। ⓘ লেখাটা upsert, তাই বারবার চালালে
 * কেবল শেষ সংখ্যা থাকে। ⓘ তালা ৩০ মিনিটের — ডিফল্ট ২৪ ঘণ্টার তালা মরা দৌড়ের পরে পরের রাতেও আটকে রাখতে পারত।
 */
Schedule::command('abos:owner-snapshot')
    ->cron('55-59 23 * * *')
    ->withoutOverlapping(30)
    ->onFailure(function () {
        logger()->critical('মালিকের কেন্দ্রের রাতের হিসাব লেখা ব্যর্থ হয়েছে — হাতে দেখতে হবে।');
    });

/*
 * ⭐ মালিকের কেন্দ্রের সকালের মেইল — মালিকের উত্তর ৪, ১০ অক্টোবর ২০২৬ ([[OwnerMorningMail]])।
 * ⓘ সকাল ৮টা — রাত ২৩:৫৫-র হিসাব লেখা হয়ে গেছে, দিনের কাজ শুরুর আগে।
 */
/*
 * ⭐ প্রতিদিনের সারাংশ রাতে মালিকের ইমেইলে — মালিক, ৭ নভেম্বর ২০২৬ ([[DailySummaryMailCommand]]); ডিফল্ট রাত ১০টা।
 */
Schedule::command('abos:daily-summary-mail')
    ->dailyAt((string) config('abos.executive.daily_mail_at', '22:00'))
    ->withoutOverlapping(60)
    ->onFailure(function () {
        logger()->critical('প্রতিদিনের সারাংশের ইমেইল পাঠানো ব্যর্থ হয়েছে — হাতে দেখতে হবে।');
    });

/*
 * ⭐ বিকেলে কর্মীর হাতে কোম্পানির নগদ থাকলে সেই কর্মীকে খবর — মালিক, ১৮ নভেম্বর ২০২৬ ([[StaffCashAfternoon]]); দিনে একবার।
 */
Schedule::command('abos:staff-cash-afternoon')
    ->dailyAt('17:00')
    ->withoutOverlapping()
    ->onFailure(function () {
        logger()->critical('কর্মীর হাতে টাকার বিকেলের খবর পাঠানো ব্যর্থ হয়েছে — হাতে দেখতে হবে।');
    });

Schedule::command('abos:owner-morning-mail')
    ->dailyAt('08:00')
    ->withoutOverlapping()
    ->onFailure(function () {
        logger()->critical('মালিকের সকালের সারাংশ মেইল পাঠানো ব্যর্থ হয়েছে — হাতে দেখতে হবে।');
    });

Schedule::command('abos:money-due')
    ->dailyAt('08:00')
    ->withoutOverlapping()
    ->onFailure(function () {
        logger()->critical('মেয়াদ ও তাগাদার খবর পাঠানো ব্যর্থ হয়েছে — হাতে দেখতে হবে।');
    });

/*
 * ডেলিভারি অর্ডারের মালের ঘড়ি — বিক্রয়ের কাজের ধারা, ধাপ ঘ (৩ অক্টোবর ২০২৬)।
 *
 * ⓘ প্রতি ঘণ্টায়: ২৪ ঘণ্টার কড়া আটকানো নামে, ৭২ ঘণ্টায় টাকা না এলে মাল ছাড় ([[ExpireDeliveryOrderHolds]])।
 * দিনে একবার চালালে কিনারাটা প্রায় একদিন দেরিতে ধরা পড়ত, আর ঐ সময় অন্য ক্রেতা মাল পেত না।
 */
Schedule::command('abos:do-holds-expire')
    ->hourly()
    ->withoutOverlapping()
    ->onFailure(function () {
        logger()->critical('ডেলিভারি অর্ডারের মাল ছাড় ব্যর্থ হয়েছে — আটকানো মাল হাতে দেখতে হবে।');
    });

/*
 * মেয়াদ পেরোনো অফার নিজে থেকে বন্ধ — প্রোমোশন (869396c5)।
 *
 * ⓘ পনেরো মিনিট পর পর, কারণ অফারের শেষ সময় ঘণ্টা-মিনিটে ধরা; দিনে
 * একবার চালালে শেষ হয়ে যাওয়া অফার সারাদিন বিলে বসত।
 */
Schedule::command('promotion:expire')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onFailure(function () {
        logger()->critical('মেয়াদ পেরোনো অফার বন্ধ করা ব্যর্থ হয়েছে — হাতে দেখতে হবে।');
    });

/*
 * ডকুমেন্টের মেয়াদের খবর — ৯০ → ৬০ → ৩০ → ১৫ → ৭ → ১ দিন আগে, আর পেরোলে একবার (ডকুমেন্ট পরিকল্পনা §১২, ৯ অক্টোবর ২০২৬)।
 *
 * ⓘ ঘণ্টায় একবার — অবস্থা দেখে চলে, তাই একটা ঘণ্টা বাদ পড়লে পরেরটা ধরে; আর প্রতিটা খবর একবারই
 * যায় ([[DocumentExpiry]], `dms_expiry_notices`)। মাঝের সই পড়া কাগজও এখানে "পর্যালোচনায়" ওঠে।
 */
Schedule::command('abos:documents-expiry')
    ->hourlyAt(35)
    ->withoutOverlapping()
    ->onFailure(function () {
        logger()->critical('ডকুমেন্টের মেয়াদের খবর পাঠানো ব্যর্থ হয়েছে — হাতে দেখতে হবে।');
    });

/*
 * ডকুমেন্টের রাখার নিয়ম — আর্কাইভ, তারপর রিসাইকেল বিন; ⛔ কখনো চিরতরে মোছা নয় (ডকুমেন্ট পরিকল্পনা §২০, ৯ অক্টোবর ২০২৬)।
 *
 * ⓘ রাতে একবার — অবস্থা দেখে চলে, তাই বাদ পড়া রাত পরের রাতে ধরে ([[DocumentRetention]])।
 */
Schedule::command('abos:documents-retention')
    ->dailyAt('02:40')
    ->withoutOverlapping()
    ->onFailure(function () {
        logger()->critical('ডকুমেন্টের রাখার নিয়ম চালানো ব্যর্থ হয়েছে — হাতে দেখতে হবে।');
    });

/*
 * ⭐ মেইল (মালিক, ২৬ নভেম্বর ২০২৬, নমুনা v4): দিনের কাজ — মেয়াদ শেষের ব্যক্তিগত মেইল বন্ধ, বন্ধ ঠিকানা নিজে চালু, 30 দিন পেরোনো ঠিকানা
 * ব্যাকআপ রেখে মোছা ([[MailDaily]]); আর ঘণ্টায় একবার — প্রশাসকের চালু করা নিজে থেকে পাঠানো মেইল ([[MailAuto]], প্রথমে সব বন্ধ)।
 */
Schedule::command('abos:mail-daily')
    ->dailyAt('03:10')
    ->withoutOverlapping()
    ->onFailure(function () {
        logger()->critical('মেইলের দিনের কাজ ব্যর্থ হয়েছে — হাতে দেখতে হবে।');
    });

Schedule::command('abos:mail-auto')
    ->hourlyAt(5)
    ->withoutOverlapping();

/*
 * ⭐ CRM-এর ঘড়ি ([[CrmClock]], ১৭ ডিসেম্বর ২০২৬) — পাঁচ মিনিটে সময় হওয়া প্রচারণা আর অভিযোগের সময়-সীমা;
 *   ভোরে একবার পূর্বাভাসের ছবি, ফলো-আপ, গ্রাহকের স্তর, চুক্তি নবায়নের খবর। CRM বন্ধ কোম্পানিতে কিছুই চলে না।
 */
Schedule::command('abos:crm-clock')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('abos:crm-clock --daily')
    ->dailyAt('05:40')
    ->withoutOverlapping();

// ⓘ "পরে পাঠান" — সময় হলে পাঠায় ([[MailOutboxRun]])
Schedule::command('abos:mail-outbox')
    ->everyFiveMinutes()
    ->withoutOverlapping();

/*
 * ⭐ প্ল্যাটফর্মের মাসিক বিল আর তার ইমেইল/ভয়েস খবর — রোজ সকালে (মালিক, ১৫ ডিসেম্বর ২০২৬; [[PlatformBills]])।
 * ⓘ ভাড়ার ইনস্টল ছাড়া কিছুই করে না।
 */
Schedule::command('platform:bills')->dailyAt('09:30')->withoutOverlapping();

/*
 * ⭐ কোম্পানির নিজের ব্যাকআপ — প্রতি ঘণ্টায় দেখে, যার যা চালু ([[CompanyBackupsDue]]; মালিক, ১৬ ডিসেম্বর ২০২৬)
 */
Schedule::command('abos:company-backups')
    ->hourlyAt(23)
    ->withoutOverlapping(120)
    ->appendOutputTo(storage_path('logs/company-backups.log'));

/*
 * ⭐ সদস্যপদের স্তর — রোজ রাতে গত ১২ মাসের কেনা ধরে নিজে থেকে ওঠানামা ([[MemberTiers]]; মালিক, ১৭ ডিসেম্বর ২০২৬)।
 * ⓘ হাতে বসানো (manual) স্তর ছোঁয় না — সেটা সইয়ে বসেছে।
 */
Schedule::command('promotion:member-tiers')->dailyAt('02:40')->withoutOverlapping();

/*
 * ⭐ EFD/SDC — যে বিল যন্ত্রে যেতে ব্যর্থ, তাকে আবার পাঠায় ([[EfdLink]]; মালিক, ১৭ ডিসেম্বর ২০২৬)।
 */
Schedule::command('pos:efd-retry')->everyTenMinutes()->withoutOverlapping();

/*
 * ⭐ D5ঙ — অনলাইন দোকানের সাবস্ক্রিপশন: আজকের অর্ডার বসানো, ক্রেতাকে পেমেন্ট লিংকসহ SMS ([[Subscriptions]]; 24 Dec 2026)।
 * ⓘ সকালে — মজুদ আর কর্মী দুটোই তখন থাকে; না বসলে পরদিন আবার, টানা তিনবারে থামে।
 */
Schedule::command('commerce:subscriptions')->dailyAt('07:10')->withoutOverlapping();

/*
 * ⭐ D5ছ — রেফারালের পুরস্কার: প্রথম অনলাইন অর্ডার পৌঁছে ফেরতের দিন পেরোলে, স্টোর ক্রেডিটে ([[Referrals]]; 25 Dec 2026)।
 */
Schedule::command('commerce:referral-rewards')->dailyAt('07:20')->withoutOverlapping();

/*
 * ⭐ D5জ — ফেলে যাওয়া কার্টের মনে করানো: ক্রেতার নিজের টিকে, দিনে একবার, সব মিলিয়ে দুবার, অর্ডার হলে থামে ([[CartReminders]]; 25 Dec 2026)।
 * ⓘ সকাল দশটা — রাতের SMS নয়।
 */
Schedule::command('commerce:cart-reminders')->dailyAt('10:00')->withoutOverlapping();

/*
 * ⭐ D5ঝ — পছন্দের তালিকার পণ্য তাকে ফিরলে ক্রেতাকে একবার SMS ([[Wishlists]]; 26 Dec 2026)। ⓘ দুবার দেখা — সকালে আর বিকেলে মাল এলে।
 */
Schedule::command('commerce:back-in-stock')->twiceDaily(9, 16)->withoutOverlapping();
// ⭐ গ্যাপ ১৭ — হাতে পাওয়ার কয়েক দিন পরে একবার রিভিউ চাওয়া (সম্মতি থাকলে)
Schedule::command('commerce:review-asks')->dailyAt('11:00')->withoutOverlapping();

/*
 * ⭐ D6ঘ — Daraz-এর অর্ডার টানা আর Daraz/Shopify/WooCommerce-এ মজুদ/দাম পাঠানো ([[Marketplaces]]; 28 Dec 2026)।
 * ⓘ ১৫ মিনিট পরপর — বাইরে বিক্রি হয়ে যাওয়া মাল দোকানেও দ্রুত কমে।
 */
Schedule::command('commerce:marketplace-sync')->everyFifteenMinutes()->withoutOverlapping();

/*
 * ⭐ D6ঙ — দোকান-ভিজিটের ছাপ ৯০ দিন পরে মোছা ([[ShopReports::prune()]]; 28 Dec 2026)।
 */
Schedule::command('commerce:visits-prune')->dailyAt('03:40')->withoutOverlapping();

// ⭐ বুকিং ইঞ্জিন — পাকা বুকিংয়ের আগে একবার মনে-করানো SMS ([[BookingRemind]])
Schedule::command('booking:remind')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// ⭐ হোটেলের স্পা (বিউটি সারি 95) — PMS-এ না-পৌঁছানো রুমের চার্জ আবার সারিতে ([[BeautyRoomChargesResend]])
Schedule::command('beauty:room-charges-resend')
    ->everyTenMinutes()
    ->withoutOverlapping();
