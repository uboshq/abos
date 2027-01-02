<?php

use App\Core\Engines\Posting\PostingException;
use App\Core\Services\ErrorJournal;
use App\Http\Middleware\ContentSecurityPolicy;
use App\Http\Middleware\ExportListing;
use App\Http\Middleware\AWaitingPaperIsNotEdited;
use App\Http\Middleware\KeepsAFormInItsOwnBranch;
use App\Http\Middleware\NormalizeUnicodeInput;
use App\Http\Middleware\NudgePhonesAfterWrite;
use App\Http\Middleware\OneSubmitPerForm;
use App\Http\Middleware\PeekVaries;
use App\Http\Middleware\RemembersOpenedPapers;
use App\Http\Middleware\RefuseInactiveAccounts;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Http\Middleware\RefusesWritesInAllBranchesView;
use App\Http\Middleware\RefuseWorkWithoutALicence;
use App\Http\Middleware\ResolveCompanyContext;
use App\Http\Middleware\SuperAdminMustHaveTwoSteps;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        /*
         * সামনের প্রক্সিটাকে বিশ্বাস করা হয়।
         *
         * ── কী ভেঙেছিল ─────────────────────────────────────────────────
         * সার্ভারে ABOS একটা রিভার্স প্রক্সির পেছনে বসে, আর TLS ওখানেই
         * শেষ হয়। তাই Laravel-এর কাছে অনুরোধটা পৌঁছায় সাধারণ HTTP হয়ে,
         * আর সে প্রতিটা ঠিকানা `http://` দিয়ে বানায় — CSS, JS, ছবি,
         * পাসওয়ার্ড রিসেটের লিংক, সব।
         *
         * ব্রাউজার HTTPS পাতার ভেতরে http:// ফাইল আনতে দেয় না। ফল:
         * লগইনের পর্দা সাজসজ্জাহীন খালি HTML হয়ে এল, কোনো ত্রুটিবার্তা
         * ছাড়াই — সার্ভারে সবকিছু ২০০ দিচ্ছিল, ব্রাউজারই ফাইলগুলো
         * আটকে দিচ্ছিল।
         *
         * প্রক্সি `X-Forwarded-Proto: https` পাঠাচ্ছিল ঠিকই; বলা ছিল না
         * যে ওটাকে বিশ্বাস করা যায়।
         *
         * ── '*' কেন, আর কখন নয় ─────────────────────────────────────────
         * প্রক্সিটা একই মেশিনে, লুপব্যাকে। বাইরের কেউ সরাসরি অ্যাপে
         * পৌঁছাতেই পারে না, তাই মিথ্যা হেডার পাঠানোর কোনো পথ নেই।
         *
         * অ্যাপটা যদি কখনো সরাসরি ইন্টারনেটে খোলা থাকে, '*' বিপজ্জনক:
         * তখন যে কেউ X-Forwarded-For পাঠিয়ে নিজের IP লুকাতে পারত, আর
         * অডিট ট্রেইলে ভুল ঠিকানা লেখা থাকত। সেদিন এখানে প্রক্সির
         * ঠিকানাটা লিখতে হবে।
         */
        // ⓘ দুই দরজার `abos_returning` কুকির এনক্রিপশন-ছাড় এখানে ছিল — ওয়েলকাম পাতা মোছার সাথে কুকিটাও মোছা (মালিক, ৭ ডিসেম্বর ২০২৬)

        /*
         * ⛔ কোনো প্রক্সিকেই বিশ্বাস নয় — ১৭ সেপ্টেম্বর ২০২৬।
         *
         * ── এখানে আগে কী ছিল ────────────────────────────────────────
         *     $middleware->trustProxies(at: '*');
         *
         * ⚠️ `'*'` মানে **যেকোনো** উৎসের `X-Forwarded-For` মেনে নেওয়া।
         * ⛔ ফলে যে কেউ একটা হেডার জুড়ে দিয়ে নিজের ঠিকানা বদলে
         * দেখাতে পারত, আর তাতে দুইটা জিনিস ভাঙত:
         *
         *   • **rate-limit এড়ানো** — প্রতি অনুরোধে নতুন IP দেখিয়ে
         *     লগইনে যত খুশি চেষ্টা করা যেত
         *   • **অডিট মিথ্যা বলত** — "কে কোথা থেকে করেছে" ঘরটায়
         *     আক্রমণকারীর বেছে দেওয়া ঠিকানা বসত
         *
         * ── ⭐ কেন এখন কিছুই বিশ্বাস করা হয় না, মেপে দেখা ───────────
         * লাইভ সাইটে কোনো প্রক্সি বা CDN নেই:
         *
         *     Server: LiteSpeed          (কোনো CDN হেডার নেই)
         *     erp.adi.com.bd → 115.187.19.55   (সরাসরি সার্ভারের IP)
         *
         * ⓘ অর্থাৎ ব্রাউজার সরাসরি কথা বলে, আর `REMOTE_ADDR`-ই আসল
         * ঠিকানা। ⚠️ কোনো হেডারের দরকার নেই, তাই কোনোটাই মানা হয় না।
         *
         * ── ⚠️ ভবিষ্যতে Cloudflare বা লোড ব্যালান্সার বসলে ───────────
         * তখন এখানে **তাদের IP রেঞ্জটা** লিখতে হবে, `'*'` নয় —
         * নাহলে সবার ঠিকানা প্রক্সির ঠিকানা দেখাবে, আর rate-limit
         * সবাইকে একটাই বালতিতে ফেলবে।
         */
        /*
         * ⭐ সংশোধন — ২৪ সেপ্টেম্বর ২০২৬। উপরের শেষ লাইনটাই বলেছিল:
         * "প্রক্সি বসলে তখন এখানে তাদের IP রেঞ্জটা লিখতে হবে।"
         * ⓘ অনুমান নয়, বসেই আছে — আর সেটা মেপে পাওয়া।
         *
         * ── ⛔ যে মাপটা অসম্পূর্ণ ছিল ───────────────────────────────
         * ১৭ সেপ্টেম্বরে দেখা হয়েছিল **একটা** সাইট:
         *
         *     erp.adi.com.bd → 115.187.19.55   Server: LiteSpeed
         *
         * ⓘ সেখানে সত্যিই কোনো প্রক্সি নেই, তাই `[]` খাটে।
         * ⚠️ কিন্তু অ্যাপটা একাধিক সার্ভারে চলে, আর দ্বিতীয়টা বসে
         * আছে প্রক্সির পেছনে:
         *
         *     abos.univer.com.bd → 27.123.254.80
         *     ubos.adi.com.bd    → 27.123.254.80   (একই সার্ভার)
         *     Server: nginx/1.27.5     Via: 0.0 Caddy
         *
         * ── ⛔ তাতে যা ভাঙে, মেপে দেখা ──────────────────────────────
         * প্রক্সি `X-Forwarded-Proto: https` পাঠায়, কিন্তু খালি
         * তালিকার অর্থ হলো সেটা অগ্রাহ্য করা — তখন Laravel ভাবে
         * অনুরোধটা সাদা HTTP, আর প্রতিটা উৎস `http://` দিয়ে বানায়:
         *
         *     https://abos.univer.com.bd/  →  Location: http://.../login
         *     <link href="http://abos.univer.com.bd/build/assets/app-…css">
         *     <form method="POST" action="http://abos.univer.com.bd/login">
         *
         * ⛔ ব্রাউজার HTTPS পাতার ভেতরে http:// ফাইল আটকায়, তাই
         * লগইনের পর্দা সাজসজ্জাহীন খালি HTML হয়ে আসে — আর
         * পাসওয়ার্ডের ফরমটাও সাদা HTTP-তে পাঠাতে চায়।
         *
         * ── ⭐ কেন লুপব্যাক আর ব্যক্তিগত রেঞ্জ, `'*'` নয় ──────────
         * ⓘ প্রক্সিটা অ্যাপের নিজের মেশিনেই, তাই অনুরোধটা আসে
         * লুপব্যাক বা ব্যক্তিগত ঠিকানা থেকে।
         *
         * ⭐ আর এই তালিকায় erp কিছুই হারায় না: সেখানে ব্রাউজার
         * সরাসরি কথা বলে, তাই REMOTE_ADDR সবসময় একটা **পাবলিক**
         * ঠিকানা — কখনো লুপব্যাক বা ব্যক্তিগত রেঞ্জে পড়ে না।
         * ⓘ ফলে ইন্টারনেট থেকে জুড়ে দেওয়া X-Forwarded-For আগের মতোই
         * অগ্রাহ্য হয় — rate-limit এড়ানো বা অডিটে মিথ্যা ঠিকানা,
         * দুইটাই বন্ধ থাকে।
         *
         * ── ⚠️ যেটা এখনও যাচাই করা হয়নি ────────────────────────────
         * 27.123.254.80-তে আমার ssh নেই, তাই nginx অ্যাপকে কোন
         * ঠিকানা দেখায় সেটা মেপে দেখতে পারিনি। ⓘ তালিকায় না
         * মিললে অবস্থা আজকের মতোই থাকবে, খারাপ হবে না — তবে
         * ডিপ্লয়ের পর দুইটা জিনিস দেখতে হবে:
         *
         *   • `https://abos.univer.com.bd/` এর Location যেন `https://`
         *   • `abos-session` কুকিতে `secure;` যেন আসে
         *
         * ⛔ কুকির `secure` আলাদা হাতল: config/session.php ওটা
         * env থেকে নেয়, তাই ওই সার্ভারের .env-তে
         * `SESSION_SECURE_COOKIE=true` বসানো লাগবে — এই লাইনটা
         * সেটা করতে পারে না।
         */
        $middleware->trustProxies(at: [
            '127.0.0.1',
            '::1',
            '10.0.0.0/8',
            '172.16.0.0/12',
            '192.168.0.0/16',
        ]);

        /*
         * টোকেনের ability — মোবাইল অ্যাপের দুই-টোকেন ব্যবস্থার ভিত্তি
         * (২ সেপ্টেম্বর ২০২৬)।
         *
         * ── কেন এটা নিবন্ধন করতেই হয় ───────────────────────────────
         * Sanctum এই দুইটা মিডলওয়্যার সাথে আনে কিন্তু **নিজে থেকে নাম
         * দেয় না**। নাম না দিলে `abilities:sync` লেখা রুটটা বুট-টাইমেই
         * "Target class [abilities] does not exist" বলে থামত — যা অন্তত
         * জোরে ভাঙত, নীরবে নয়।
         *
         * ── কেন এটা ছাড়া পুরো ব্যবস্থাটা অর্থহীন ────────────────────
         * `auth:sanctum` **যেকোনো** বৈধ টোকেন মেনে নেয়, refresh টোকেনও।
         * ability না দেখলে চুরি যাওয়া একটা refresh টোকেন দিয়েই সরাসরি
         * সিঙ্কের সব দরজা খোলা যেত, আর access টোকেনের ৩০ মিনিটের ছোট
         * মেয়াদটার কোনো মানেই থাকত না।
         *
         * `abilities` = সবগুলো লাগবে · `ability` = যেকোনো একটা।
         */
        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
        ]);

        /*
         * লগইন না থাকলে কাকে কোথায় পাঠানো হবে।
         *
         * ── কেন এটা লাগে ────────────────────────────────────────────
         * ডিফল্টে Laravel সবাইকে `login`-এ পাঠায়, অর্থাৎ কর্মীর পর্দায়।
         * ডিলার তাঁর পোর্টালের লিংকে ক্লিক করে সেশন শেষ হয়ে গেলে
         * কর্মীর লগইন পর্দা দেখতেন — যেখানে তাঁর কোনো পরিচয়ই কাজ করে
         * না। তিনি ধরে নিতেন ব্যবস্থাটা ভেঙে গেছে, আর ফোন করতেন।
         *
         * ঠিকানার শুরু দেখে সিদ্ধান্ত, গার্ড দেখে নয়: এই মুহূর্তে কেউ
         * লগইন নেই, তাই "ইনি কে" প্রশ্নের উত্তরও নেই। কিন্তু তিনি
         * কোথায় যেতে চাইছিলেন সেটা জানা আছে।
         */
        $middleware->redirectGuestsTo(fn ($request) => $request->is('portal', 'portal/*')
            ? route('sales.portal.login')
            : route('login'));

        // প্রতিটা ওয়েব রিকোয়েস্টে কোম্পানি, শাখা, অর্থবছর ও ভাষা বসে।
        // এখানে না বসালে BelongsToCompany ব্যতিক্রম ছুঁড়বে — সেটাই উদ্দেশ্য,
        // কারণ প্রসঙ্গ ছাড়া টেন্যান্ট ডাটা ছোঁয়া মানে সব কোম্পানির রো দেখা।
        $middleware->web(append: [
            /*
             * ⛔ বরখাস্ত হাতে চাবি নেই — নিরীক্ষা §১.৫, ২৭ সেপ্টেম্বর ২০২৬।
             *
             * `is_active` আগে কেবল লগইনে দেখা হত, তারপর সেশন চলতেই থাকত।
             * ⓘ সবার আগে, যাতে বরখাস্ত মানুষের অনুরোধ কোনো কাজ (এমনকি
             * ফর্মের টোকেন খরচও) করার আগেই থামে।
             */
            RefuseInactiveAccounts::class,

            /*
             * ⛔ একটা ফর্ম একবার আঁকা, একবারই জমা — ১৩ সেপ্টেম্বর ২০২৬।
             *
             * ── কেন সবার আগে ────────────────────────────────────────
             * মালিক মূলধনের ফর্মে Save-এ দুইবার ক্লিক করেছেন আর
             * ২৫,০০,০০০ টাকা দুইবার বসেছে। ⚠️ দ্বিতীয় অনুরোধটা যত
             * পরে থামানো হবে তত বেশি কাজ সে ইতিমধ্যে করে ফেলবে, তাই
             * সিদ্ধান্তটা প্রথমেই — কোনো কন্ট্রোলার চলার আগে।
             *
             * ⓘ কোম্পানির প্রসঙ্গের আগেও চলে, আর সেটা নিরাপদ: টোকেনের
             * টেবিলে `company_id` নেই (যন্ত্রের হিসাব), তাই প্রসঙ্গ
             * লাগে না।
             */
            OneSubmitPerForm::class,

            ResolveCompanyContext::class,

            // ⭐ কোম্পানির নীতির মিনিট কিছু না করলে বেরিয়ে যাওয়া (লগইনের নমুনা ৭ ডিসেম্বর ২০২৬, পর্দা ২৬) — প্রসঙ্গের পরে, কারণ নীতিটা
            // কোম্পানির সেটিং; বাকি সব কাজের আগে, যাতে মেয়াদ-পেরোনো সেশন কিছুই না ছোঁয়
            \App\Http\Middleware\LogsOutWhenIdle::class,

            // ⭐ কাউন্টারের লক (Ctrl+L) — তালা থাকলে এই লগইনের কোনো পাতা বা লেখা চলে না ([[ScreenLock]]); বেরোনোর ঘড়ির পরে, বাকি কাজের আগে
            \App\Http\Middleware\ScreenLock::class,

            // ⭐ লগইনের পরে একবার — "কতক্ষণ কিছু না করলে বেরিয়ে যাবেন?" (মালিক, ৮ ডিসেম্বর ২০২৬); ঘড়ির পরে, যাতে মেয়াদ-পেরোনো সেশন আগে বের হয়
            \App\Http\Middleware\AsksForIdleMinutesOnce::class,

            // ⭐ কে কোন পাতা খুলল বা কী নামাল — কোপাইলটের খাতায় (মালিক, ১১ নভেম্বর ২০২৬); উত্তর তৈরির পরে লেখে, কাজ আটকায় না
            \App\Http\Middleware\RecordsVisits::class,

            /*
             * Control Panel-এ বন্ধ করা পর্দা রুট-স্তরেও বন্ধ।
             *
             * প্রসঙ্গের পরেই, কারণ সুইচগুলো কোম্পানিভিত্তিক — কোন
             * কোম্পানি তা না জেনে কোন সুইচ পড়তে হবে বলা যায় না।
             */
            RefuseSwitchedOffScreens::class,

            /*
             * ⛔ সুপার অ্যাডমিনের দুই ধাপ বাধ্যতামূলক — নিরীক্ষা §৩, ২৮ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ যন্ত্রটা আগেই ছিল, কিন্তু চালু করা ছিল ঐচ্ছিক — অর্থাৎ
             * যিনি সবচেয়ে বেশি ঝুঁকিতে, তাঁর জন্যই তালাটা ঐচ্ছিক ছিল।
             *
             * ⭐ সবার শেষে, আর সেটা ইচ্ছাকৃত: বরখাস্ত হলে বা পর্দা
             * বন্ধ হলে উত্তরটা আগেই দেওয়া ভালো — তাই দুই ধাপের পর্দায়
             * পাঠানোর আগে ওই দুইটা সিদ্ধান্ত হয়ে যায়।
             *
             * ⚠️ এই লাইনটা সবার **শেষে** বসেছে, আর সেটাও মেপে শেখা:
             * প্রথমবার শ্রেণিটা লিখেই এখানে জুড়ে দিয়েছিলাম, অথচ
             * [[DemoSeeder]]-এ ফিকশ্চারটা তখনো নেই — ফলে এই গাছে কাজ
             * করা প্রতিটা সেশনের HTTP পরীক্ষা ৩০২ পেয়েছিল।
             * ⓘ বাঁধাটা সবশেষে, আর একই কমিটে ফিকশ্চারের সাথে।
             */
            SuperAdminMustHaveTwoSteps::class,

            /*
             * ⭐ লাইসেন্সের তালা — ২২ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ `RefuseSwitchedOffScreens`-এর ঠিক পরে, আর কারণটা একই
             * পরিবারের: দুইটাই "এই পর্দাটা আজ খোলা কি না" বলে। ⚠️
             * কোম্পানির প্রসঙ্গের **পরে**, কারণ তালাবদ্ধ পর্দাটা
             * ব্যবহারকারীর নিজের ভাষায় কথা বলে।
             *
             * ── ⛔ আর এই লাইনটাই প্রায় বাদ পড়েছিল ──────────────────
             * ক্লাসটা লেখা হয়েছিল, পরীক্ষাও লেখা হয়েছিল — কিন্তু
             * এখানে বসানো হয়নি, তাই **তালাটা কোনোদিন চলত না**।
             * ⓘ ধরা পড়েছে পরীক্ষা চালিয়ে: তিনটা দাবি বলল "তালাবদ্ধ
             * হওয়ার কথা, অথচ পাতা খুলছে"।
             *
             * ⚠️ ABOS-এর চেনা রোগ, আবার: কাজটা হয়েছে, জোড়াটা নয়।
             */
            RefuseWorkWithoutALicence::class,

            /*
             * ⛔ "সব শাখা" = কেবল দেখা — মালিকের চূড়ান্ত সিদ্ধান্ত, ২০ নভেম্বর ২০২৬ (লাইভে আদায় ভুল শাখায় বসল, তারপর আবার লেখা)।
             *
             * ⓘ প্রসঙ্গ আর পর্দার তালাগুলোর **পরে** (কোম্পানি না জেনে নাগালের শাখা গোনা যায় না), শাখার ছাপের **আগে** — "এখানে
             * লেখাই চলে না" ছাপ মেলানোর আগের প্রশ্ন। ছাড়ের দরজা [[AllBranchesView::ALLOWED]]-এ।
             */
            RefusesWritesInAllBranchesView::class,

            /*
             * ⛔ সইয়ের অপেক্ষার কাগজ কেউ বদলান না — মালিক, ২০ নভেম্বর ২০২৬ (COL-0008: মালিক বদলালেন, অনুরোধ তাঁর নামে, কেউ সই দিতে
             * পারলেন না)। ⓘ বাঁধাইয়ের পরে চলে, তাই রুটের কাগজটা হাতে থাকে ([[WaitingPaper]])।
             */
            AWaitingPaperIsNotEdited::class,

            /*
             * ⛔ ফর্ম যে শাখায় খোলা, জমাও সেই শাখায় — RCV-0143 / মালিক: "কোনোভাবেই অন্য শাখায় নয়" (ec, ১৯ অক্টোবর ২০২৬)।
             *
             * ⓘ `OneSubmitPerForm`-এর পাশে নয়, প্রসঙ্গ আর পর্দার তালাগুলোর **পরে**: শাখাটা `ResolveCompanyContext` বসায়, আর
             * বন্ধ পর্দা বা মেয়াদ-শেষের উত্তর আগে। ⚠️ ExportListing-এর আগে, যাতে "খোলার শাখায় জমা" বাকি সবকিছু ঘিরে থাকে।
             */
            KeepsAFormInItsOwnBranch::class,

            /*
             * ?export=csv থাকলে পর্দার তালিকাটা ফাইল হয়ে নামে।
             *
             * ভিউ রেন্ডার হওয়ার পরে কাজ করে, তাই সবার শেষে।
             */
            ExportListing::class,

            /*
             * ⓘ এক ঠিকানার দুইটা চেহারা আছে — পিক আর আসল পাতা
             * ([[App\Core\Support\Peek]])। ⚠️ `Vary` ছাড়া ক্যাশ
             * একটাকে অন্যটার উত্তর হিসেবে দিত।
             */
            PeekVaries::class,

            /*
             * ⭐ কাগজের পাতা খুললে মনে রাখা — Ctrl+K-এর খালি বাক্সের
             * "সাম্প্রতিক কাগজ", ২ অক্টোবর ২০২৬ ([[StartingPoints]])।
             * ⓘ উত্তর তৈরি হওয়ার পরে কাজ করে, আর ব্যর্থ হলেও পাতা ভাঙে না।
             */
            RemembersOpenedPapers::class,

            // ⭐ লেখার পরে ঐ কোম্পানির ফোনে নীরব ডাক — রিয়েল-টাইম সিঙ্ক (মালিক, ১০ অক্টোবর ২০২৬)
            NudgePhonesAfterWrite::class,

            // ⛔ অ্যাপের ভিতরে খোলা ওয়েবে SR মজুদ দেখেন না (মালিক, ১ ও ১৩ অক্টোবর ২০২৬) — ব্রাউজারে কিছু বদলায় না
            \App\Http\Middleware\InAppHidesStock::class,

            // ⭐ ভাড়ার ইনস্টলে রূপ, ব্যাকআপ, কোম্পানি-মডিউল পাতা কেবল প্ল্যাটফর্ম কর্মীর (১৬ ডিসেম্বর ২০২৬)
            \App\Http\Middleware\PlatformOwnsThisPage::class,

            // ⭐ সাপোর্টের "কোম্পানির চোখে দেখা" — কেবল পড়া, মেয়াদ শেষে নিজে থেকে ফেরে
            \App\Http\Middleware\ViewAsIsReadOnly::class,

            // ⭐ ★ দেওয়া দৃশ্যটা সত্যিই শুরুতে খোলে — আগে তারাটা কেউ পড়ত না (অডিট C-05, ৩০ ডিসেম্বর ২০২৬); সব পাহারার পরে
            \App\Http\Middleware\OpensTheFavouriteView::class,
        ]);

        /*
         * ⛔ ফোনের দরজাতেও একই পাহারা — নিরীক্ষা §১.৫। নিষ্ক্রিয় মানুষের
         * টোকেন পরের অনুরোধেই ৪০১ পায় আর মুছে যায়।
         */
        $middleware->api(append: [
            // ⭐ ঢোকা না থাকলে ফোনের ভাষা Accept-Language থেকে; ঢোকা মানুষের users.locale পরে বসে (০.৪.৪৩)
            \App\Http\Middleware\ApiLocaleFromHeader::class,
            RefuseInactiveAccounts::class,
            // ⛔ মেয়াদ শেষে ফোনও বন্ধ, কেবল ঢোকা-বেরোনো খোলা — ওয়েবের একই তালা (Api/Sync নিরীক্ষা, ১৪ অক্টোবর ২০২৬)
            RefuseWorkWithoutALicence::class,
            // ⛔ অতিথির দরজায় (`picks_its_company`) ওয়েবের একই পাহারা — স্থগিত বা বন্ধ কোম্পানি ৪০৪ (১৯ ডিসেম্বর ২০২৬)
            \App\Http\Middleware\GuardsGuestApiRoutes::class,
            // ⭐ ফোন থেকে লেখাও বাকি ফোনগুলোকে ডাকে ([[SyncNudge]])
            NudgePhonesAfterWrite::class,
            // ⛔ বন্ধ করা বিল্ডের লেখা ৪২৬ — ফোন তখন আপডেটের দেয়াল তোলে (পূর্ণ নিরীক্ষা §৯ ⚠️৯, ১৮ অক্টোবর ২০২৬)
            \App\Http\Middleware\RefuseRetiredAppBuilds::class,
            // ⭐ অ্যাপ থেকে কাগজ খোলা আর নামানো — কোপাইলটের খাতায় (মালিক, ১১ নভেম্বর ২০২৬)
            \App\Http\Middleware\RecordsVisits::class,
        ]);

        /*
         * ইউনিকোড নিয়মিতকরণ সবার আগে — ভ্যালিডেশন, খোঁজা ও সংরক্ষণ
         * তিনটাই যেন একই বাইট দেখে। পরে বসালে ভ্যালিডেশন এক রূপ দেখত
         * আর ডাটাবেজে আরেক রূপ যেত।
         */
        $middleware->prepend(NormalizeUnicodeInput::class);

        /*
         * ⭐ POST-এর মাপ — ini-র বদলে [[UploadLimit::postMax()]] পড়ে (fe, ২১ অক্টোবর ২০২৬): একই সংখ্যা যা ফর্মের পাশে লেখা,
         * আর পরীক্ষা `abos.uploads.post_max_size` দিয়ে লাইভের ৮ MB-র মতো সীমা বসাতে পারে। ⓘ কাজ একই — বড় হলে PostTooLargeException,
         * সেশন আর CSRF-এর আগেই; নিচে `withExceptions` তাকে ফর্মে ফেরায়।
         */
        $middleware->replace(\Illuminate\Http\Middleware\ValidatePostSize::class, \App\Http\Middleware\ValidatePostSizeFromLimit::class);

        /*
         * ⛔ নিরাপত্তার হেডার **প্রতিটা** উত্তরে — ২৭ সেপ্টেম্বর ২০২৬, নিরীক্ষা §৯।
         *
         * ⓘ আগে এটা `web` গোষ্ঠীর শেষে ছিল। ⚠️ কিন্তু যে ঠিকানা কোনো রুটের সাথে
         * মেলে না, সে `web` গোষ্ঠীতে ঢোকেই না — তার ৪০৪-এ CSP, HSTS, nosniff,
         * Referrer আর Permissions, কিছুই যেত না। ⭐ বিশ্বব্যাপী মিডলওয়্যার সব
         * অনুরোধ ঘিরে থাকে, ত্রুটির উত্তরও।
         *
         * ⓘ HTTPS-নির্ভর কিছুই এখানে বাঁধা নয়: HSTS কেবল `secure()` অনুরোধে
         * ([[ContentSecurityPolicy::hardenTransport()]]) — লাইভের cPanel আর
         * ম্যাক মিনির Caddy, দুই জায়গাতেই প্রক্সি যা বলে তা-ই।
         */
        $middleware->append(ContentSecurityPolicy::class);

        // ⭐ a GET/HEAD page asks each permission key once ([[GateMemo]], speed work 23 Nov 2026)
        $middleware->append(\App\Http\Middleware\RemembersPermissionAnswersOnReads::class);

        /*
         * রুট-মডেল বাইন্ডিং-এর আগে।
         *
         * append করলে এটা SubstituteBindings-এর পরে চলত, আর তখন
         * /customers/4 খুলতে গেলে বাইন্ডিং Customer খুঁজতে যেত এমন সময়ে
         * যখন কোনো কোম্পানি বসানো হয়নি — BelongsToCompany ঠিক কাজটাই
         * করত, ব্যতিক্রম ছুঁড়ত, আর পাতাটা ৫০০ দিত।
         *
         * StartSession-এর পরেই থাকতে হবে (ব্যবহারকারী কে জানা দরকার),
         * কিন্তু বাইন্ডিং-এর আগে। priority তালিকা ঠিক এই কাজের জন্য।
         *
         * টেস্টে ধরা পড়েনি কারণ setUp()-এ CompanyContext::set() ডাকা
         * হত — আসল রিকোয়েস্টে যা কখনো ঘটে না। CustomerTest-এ এখন একটা
         * পরীক্ষা আছে যা লগইন থেকে শুরু করে, প্রসঙ্গ নিজে বসায় না।
         */
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: ResolveCompanyContext::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        /*
         * ভাঙলে কেউ যেন জানতে পারে — ১ সেপ্টেম্বর ২০২৬।
         *
         * ── কী ছিল না ───────────────────────────────────────────────
         * এই অ্যাপে `Log::` কল ছিল ছয়টা, error tracking শূন্য। কিছু
         * ভাঙলে ব্যবহারকারী একটা ৫০০ দেখতেন আর তারপর নীরবতা — কোথাও
         * কোনো চিহ্ন নয়।
         *
         * ৩১ আগস্টের নিরীক্ষায় ছয়টা জিনিস নীরবে ভাঙা পাওয়া গেছে, আর
         * সবচেয়ে জোরালোটা: ডিপ্লয়ের পর **লাইভে বিল কাটা প্রায় দুই
         * ঘণ্টা ভাঙা ছিল**, আর জানা গেছে দৈবক্রমে।
         *
         * ── কেন `report`, `render` নয় ───────────────────────────────
         * `report` চলে ভুলটা ব্যবহারকারীর পর্দায় যাওয়ার আগে, আর
         * প্রতিটা ভুলে একবার — API হোক বা পর্দা, কনসোল হোক বা ওয়েব।
         * `render`-এ বসালে কেবল যেগুলোর পাতা আঁকা হয় সেগুলোই লেখা হত।
         *
         * খাতাটা নিজে কখনো ছোঁড়ে না ([[ErrorJournal::record()]]) —
         * ভুল লিখতে গিয়ে দ্বিতীয় ভুল হলে আসলটাই ঢাকা পড়ত।
         */
        $exceptions->report(function (Throwable $e): void {
            app(ErrorJournal::class)->record($e);
        });

        /*
         * ⭐ বড় ফাইলের POST — ৪১৯ নয়, নীরব ফেরাও নয় (fe, ২১ অক্টোবর ২০২৬)।
         *
         * ⛔ লাইভে post_max_size ৮ MB: তার বেশি পাঠালে PHP গোটা দেহ ফেলে দেয়, `_token`-সহ — CSRF তখন ৪১৯ দিত, আর মানুষ জানতেন
         * না কী হলো। ⓘ এই ভুলটা সেশন আর CSRF-এর আগেই ওঠে ([[ValidatePostSizeFromLimit]]), তাই সেশনে বার্তা রাখা যায় না —
         * ফর্মে ফেরানো হয় ঠিকানায় `?file_too_big=1` বসিয়ে, আর ফর্ম বাংলা বার্তাটা দেখায়।
         * ⓘ কেবল কোম্পানির ফর্ম (তৈরি আর সম্পাদনা), যেখানে লোগো তোলা হয়; বাকি জায়গায় আগের মতো ৪১৩-এর পাতা।
         */
        $exceptions->render(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, Request $request) {
            $path = trim($request->path(), '/');

            if ($request->expectsJson()) {
                return null;
            }

            if ($path === 'system/companies') {
                return redirect()->to(url('system/companies/create').'?file_too_big=1');
            }

            if (preg_match('#^system/companies/([A-Za-z0-9-]+)$#', $path, $company) === 1) {
                return redirect()->to(url('system/companies/'.$company[1].'/edit').'?file_too_big=1');
            }

            return null;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        /*
         * ⛔ ওয়েবের JSON প্রশ্নের ভুল-যাচাই ৪২২ JSON-এ, ফেরত-পাঠানো (৩০২) নয় — a6, ২৩ অক্টোবর ২০২৬ (Mac-এর লাল a59a63dc2,
         * CollectionAppContractTest::test_item_18_one_reach_rule_on_the_web_and_the_phone: ওয়েবের প্রিভিউ ৩০২)।
         *
         * ⓘ উপরের নিয়ম JSON কেবল `api/*`-এ দেয়, তাই পাতার নিজের fetch (Accept: application/json, যেমন টাকা নেওয়ার প্রিভিউ,
         * [[collection.js]]) ভুল-যাচাইয়ে ৩০২ পেত, fetch আগের পাতার HTML-এ যেত, আর `response.json()` ভেঙে পাতা কেবল "প্রিভিউ
         * আনা গেল না" দেখাত — কারণটা ("গ্রাহক চেনা নেই" …) কখনো নয়। ⓘ কেবল ভুল-যাচাই বদলায়: সাধারণ ফর্ম-জমা (JSON চায় না)
         * আগের মতো ফেরত-পাঠানো আর সেশনে ভুল পায়; বাকি ভুলের (৪০৩/৪০৪/৫০০) পাতা অপরিবর্তিত।
         * ⓘ `message` প্রথম ভুলের বাক্য (বাংলা), Laravel-এর ইংরেজি সারাংশ নয়; `errors` ঘর ধরে, ফোনের ৪২২-এর একই আকার।
         */
        $exceptions->render(function (\Illuminate\Validation\ValidationException $e, Request $request) {
            if ($e->response !== null || $request->is('api/*') || ! $request->expectsJson()) {
                return null;
            }

            $errors = $e->errors();

            return response()->json([
                'message' => (string) (collect($errors)->flatten()->first() ?? $e->getMessage()),
                'errors' => $errors,
            ], $e->status);
        });

        /*
         * ⭐ "বসানো যাবে না" একটা উত্তর, ভাঙা নয় — ২১ সেপ্টেম্বর ২০২৬।
         *
         * ── ⛔ মালিক যা দেখেছেন ─────────────────────────────────────
         * PBL-0002 নিশ্চিত করতে গিয়ে পর্দায় এল **"Something broke on
         * our side"** আর একটা ৫০০। ⓘ অথচ ভিতরে কিছুই ভাঙেনি: হিসাবের
         * ইঞ্জিন নিয়ম মেনে **না** বলেছিল — *"অর্থবছর ২০২৬-২০২৭ বন্ধ;
         * ওটা খোলা একটা অনুমোদিত কাজ, পোস্ট করার পার্শ্বপ্রতিক্রিয়া
         * নয়"*।
         *
         * ⚠️ [[PostingException]] `RuntimeException` থেকে আসে আর তার
         * কোনো `render()` ছিল না, তাই প্রতিটা বৈধ অস্বীকার ৫০০ হয়ে
         * বেরোত। ⛔ ফল দুইদিকেই খারাপ: ব্যবহারকারী **কারণটা জানতেন
         * না**, আর আমরা খাতায় একটা "ত্রুটি" পেতাম যেটা আসলে ব্যবস্থার
         * ঠিকভাবে কাজ করার প্রমাণ।
         *
         * ── ⓘ এটা কেবল ক্রয় বিলের কথা নয় ──────────────────────────
         * একই ইঞ্জিন দিয়ে বিক্রয়, ভাউচার, জাবেদা — সবই বসে। অর্থাৎ
         * বন্ধ বছর, তালাবদ্ধ সময়কাল বা অমিল ডেবিট-ক্রেডিট, প্রতিটাই
         * এতদিন ৫০০ দিত।
         *
         * ── ⚠️ তবু খাতায় লেখা বন্ধ করা হয়নি ───────────────────────
         * `report` চলে আগেই, আর সেটা রাখা হলো ইচ্ছা করেই: কোন কাগজ
         * কতবার আটকাচ্ছে সেটা জানা দরকার। ⓘ `dontReport` বসালে
         * অস্বীকারগুলো নীরব হয়ে যেত, আর এই অ্যাপে নীরবতাই সবচেয়ে
         * দামি ভুল হয়ে এসেছে ([[ErrorJournal]]-র উপরের কারণটা দেখুন)।
         */
        $exceptions->render(function (PostingException $e, Request $request) {
            // ⛔ মানুষের ভাষায় — ইংরেজি কারণ কেবল লগে ([[PostingException::forPeople()]]; [[APostingRefusalSpeaksBanglaTest]])
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->forPeople()], 422);
            }

            /*
             * ⓘ `back()`, কোনো নির্দিষ্ট পাতা নয়: একই ইঞ্জিন বহু পর্দা
             * থেকে ডাকা হয়, আর ব্যবহারকারী যেখানে ছিলেন সেখানেই কারণটা
             * পড়া উচিত। ⭐ প্রতিটা পর্দা কারণটা দেখায়: layout নিজে পাতার
             * উপরে `<x-ui.errors />` বসায়, পাতা যা দেখায়নি কেবল তা, আর
             * পাতার নিজের বাক্স থাকলে সেটাই — প্রতি অনুরোধে একবার (fe,
             * ২৪ অক্টোবর ২০২৬; [[AReasonWithNoFieldStillReachesThePageTest]])।
             * ⛔ আগে এখানে লেখা ছিল "প্রতিটা পর্দায় আছে", অথচ ১৪টা কাগজের
             * পাতায় (বিলের তালিকা, চালানের ভাড়া …) ছিল না, আর কারণ হারাত।
             */
            return back()
                ->withInput()
                ->withErrors(['posting' => $e->forPeople()]);
        });

        /*
         * ⭐ ঘরে ধরে না এমন বড় সংখ্যা — ৫০০ নয়, ফর্মে ফেরত (২ জানুয়ারি ২০২৭)।
         *
         * ⛔ লাইভে (Managio, ৩০ ডিসেম্বর ২০২৬) প্রারম্ভিক মজুদে খুব বড় পরিমাণ লিখে মানুষ "আমাদের দিকে কিছু ভেঙেছে" পেয়েছিলেন।
         * ⓘ ঘরে ঘরে সীমা বসালেও পরিমাণ × দর সীমা পেরোতে পারে, তাই ডেটাবেসের নিজের "ধরে না" (SQLSTATE 22003) এখানে এক জায়গায়।
         * ⓘ কেবল যা লেখে (POST/PUT/PATCH/DELETE); পাতা খোলার ভুল ফেরত পাঠালে একই পাতায় ঘুরত। ত্রুটির খাতায় আগের মতোই ওঠে।
         */
        $exceptions->render(function (\Illuminate\Database\QueryException $e, Request $request) {
            if ((string) $e->getCode() !== '22003' || $request->isMethodSafe()) {
                return null;
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => __('core.error.number_too_big')], 422);
            }

            return back()
                ->withInput()
                ->withErrors(['number' => __('core.error.number_too_big')]);
        });

        /*
         * ভ্যালিডেশন ব্যর্থ হলে ইনপুট সেশনে ফ্ল্যাশ হয় — পাসওয়ার্ড ছাড়া।
         *
         * Laravel নিজে থেকে `password` ও `password_confirmation` বাদ
         * দেয়। কাউন্টারে ম্যানেজারের অনুমোদনের ঘরটার নাম
         * `approver_password`, যা ওই তালিকায় পড়ে না — অর্থাৎ ভুল
         * পাসওয়ার্ড টাইপ হলে **সেটা হুবহু সেশনে গিয়ে বসত**, আর
         * সেশন ফাইল/টেবিল যাঁরা দেখতে পান তাঁরা পড়তে পারতেন।
         *
         * নামটা `password` রাখলে এই লাইনটা লাগত না, কিন্তু তখন
         * লগইন ফর্মের ঘরের সাথে নাম মিলে যেত — একই পাতায় দুইটা
         * আলাদা অর্থের `password`।
         */
        $exceptions->dontFlash(['approver_password']);

        /*
         * ⛔ ফোনের ৪০৩ আর ৪২৯ বাংলায় — পুরো ERP অডিট, ৬ অক্টোবর ২০২৬, ফোন ⓘ১৯ (মালিক কেবল বাংলা পড়েন)।
         *
         * চাবির দেয়াল (`can:`), টোকেনের চাবি (`abilities:`), খালি `abort(403)` আর থলের সীমা — চারটাই Laravel/Sanctum-এর
         * নিজের ইংরেজি বাক্য পাঠাত ("This action is unauthorized." …), আর ফোন সেটাই দেখাত। ⓘ কেবল ঐ বাঁধা বাক্যগুলো বদলায়,
         * ওয়েবের ভুলের পাতার একই কথায় (`core.error.body_*`); কোনো দরজা নিজে কারণ লিখলে (`module_off`, ছাপার পাহারা) সেটাই থাকে।
         */
        $exceptions->respond(function (Response $response, Throwable $e, Request $request): Response {
            if (! $request->is('api/*') || ! $response instanceof JsonResponse || ! in_array($response->getStatusCode(), [403, 429], true)) {
                return $response;
            }

            $data = (array) $response->getData(true);
            if (! in_array(trim((string) ($data['message'] ?? '')), ['', 'Forbidden', 'This action is unauthorized.', 'Invalid ability provided.', 'Too Many Attempts.'], true)) {
                return $response;
            }

            return $response->setData([...$data, 'message' => __('core.error.body_'.$response->getStatusCode())]);
        });
    })->create();
