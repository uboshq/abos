<?php

declare(strict_types=1);

namespace App\Modules\Governance\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Models\ErrorEvent;
use App\Modules\Governance\Services\CompanylessRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ভুলের খাতা — শুধু পড়া, আর "দেখেছি" বলা।
 *
 * ── কেন এই পর্দাটা লাগে ─────────────────────────────────────────────
 * ভুলগুলো ফাইলেও লেখা হয়, কিন্তু ফাইল দেখতে ssh লাগে — আর যিনি ব্যবসা
 * চালান তিনি ssh করেন না। বিক্রির জন্য বানানো পণ্যে "সার্ভারে ঢুকে লগ
 * দেখুন" কোনো উত্তর নয়।
 *
 * ── কেন নিজের চাবি, `governance.audit.view` নয় ──────────────────────
 * অডিট বলে **কে কী বদলেছে** — ব্যবসার কথা। এই পর্দা দেখায় ফাইলের পথ,
 * লাইন নম্বর আর স্ট্যাক ট্রেস — ভিতরের গড়ন। দুইটা আলাদা প্রশ্ন, আর
 * হিসাবরক্ষককে দ্বিতীয়টা দেখানোর কোনো কারণ নেই।
 *
 * ── কেন মোছা যায় না ────────────────────────────────────────────────
 * মুছতে দিলে যে ভুলটা কেউ বুঝতে পারেনি সেটাই সবার আগে মুছে যেত।
 * "দেখেছি" বললে তালিকা পরিষ্কার হয়, ইতিহাস থাকে — আর কে দেখেছেন,
 * সেটাও লেখা থাকে।
 */
class ErrorLogController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly CompanylessRows $companyless,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:governance.error.view')];
    }

    public function index(Request $request): View
    {
        /*
         * কোম্পানির ছাঁকনি [[CompanylessRows::errors()]]-এ — [[ErrorEvent]]
         * গ্লোবাল স্কোপ ব্যবহার করে না, কারণ ভুল প্রসঙ্গ বসার আগেও ঘটতে পারে।
         *
         * ⛔ প্রসঙ্গহীন ভুলগুলো (company_id খালি) আগে **সবাই** দেখতেন।
         * ⚠️ ওগুলো সবচেয়ে গুরুতর, কিন্তু গোটা ব্যবস্থার — বার্তায় অন্য
         * কোম্পানির তথ্যও থাকতে পারে। ⭐ ২৭ সেপ্টেম্বর ২০২৬ (অডিট §৩)
         * থেকে কেবল সুপার অ্যাডমিন দেখেন; নিয়মটা এক জায়গায়, তাই তালিকা,
         * মাথার সংখ্যা আর "দেখেছি" তিনটাই একই উত্তর পায়।
         */
        $rows = $this->companyless->errors($request->user())
            ->with(['user', 'acknowledger'])
            ->when($request->query('only') !== 'all', fn (Builder $q) => $q->open())
            // ⭐ পুরো বারের সাজানো ([[ListSort]], ২৭ নভেম্বর ২০২৬) — প্রথমটা আগের ক্রম
            ->tap(fn ($q) => \App\Core\ListFilter\ListSort::apply($q, $request, ['newest' => ['last_seen_at', 'desc'], 'oldest' => ['last_seen_at', 'asc']]))
            ->tap(Standard::on(by: 'user_id', find: ['class', 'message', 'path']))
            ->paginate(\App\Core\Support\PerPage::of())
            ->withQueryString();

        return view('governance::error.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,

            /*
             * গত চব্বিশ ঘণ্টায় কয়টা — পাতার মাথায়, একটা সংখ্যা।
             *
             * কেউ এই পর্দায় রোজ আসে না। যেদিন আসে, প্রথম প্রশ্ন
             * "এখন কিছু ভাঙা আছে কি না", আর সেটা তালিকা পড়ে বের করতে
             * হলে বেশিরভাগ দিন কেউ বের করত না।
             *
             * শূন্য হলে দেখানোই হয় না — রোজ "০টি ভুল" দেখলে সংখ্যাটা
             * অদৃশ্য হয়ে যায়, আর যেদিন ১৭ হবে সেদিনও চোখে পড়ত না।
             */
            'freshCount' => $this->companyless->errors($request->user())
                ->open()
                ->where('last_seen_at', '>=', now()->subDay())
                ->count(),
        ]);
    }

    /**
     * "দেখেছি" — সারিটা তালিকা থেকে সরে, কিন্তু থেকে যায়।
     */
    public function acknowledge(Request $request, ErrorEvent $error): RedirectResponse
    {
        /*
         * ⛔⛔ অন্য কোম্পানির ভুল চাপা দেওয়া যায় না — ২১ সেপ্টেম্বর ২০২৬।
         *
         * ── ⚠️ যা ভাঙা ছিল ──────────────────────────────────────────
         * **তালিকাটা** ছাঁকা হয়েছিল (উপরে, `index()`), কিন্তু **কাজটা**
         * হয়নি। ⓘ রুট বাইন্ডিং যেকোনো কোম্পানির সারি ধরে আনত, তাই id
         * টাইপ করে অন্য কোম্পানির একটা ভুল "দেখেছি" বলে তালিকা থেকে
         * সরিয়ে দেওয়া যেত — আর ঐ কোম্পানির কেউ কোনোদিন জানত না যে
         * ভুলটা ঘটেছিল।
         *
         * ⓘ `company_id` `null` হলে সেটা ব্যবস্থার নিজের ভুল — ⭐ ২৭
         * সেপ্টেম্বর ২০২৬ থেকে সেটা কেবল সুপার অ্যাডমিন দেখেন ও চাপেন।
         * ⚠️ প্রশ্নটা তালিকার সেই একই [[CompanylessRows::errors()]]-কে —
         * যা তালিকায় আসে না, তা "দেখেছি" বলেও চাপা যায় না।
         */
        abort_unless(
            $this->companyless->errors($request->user())->whereKey($error->getKey())->exists(),
            404,
        );

        $error->forceFill([
            'acknowledged_at' => now(),
            'acknowledged_by' => $request->user()?->getKey(),
        ])->save();

        return back()->with('saved', __('governance::message.error_acknowledged'));
    }

    /**
     * ⭐ সব দেখা হয়েছে — তালিকা পরিষ্কার (মালিক, ১ অক্টোবর ২০২৬: *"poriskar koro"*)।
     *
     * ⓘ মোছা নয়: প্রতিটা খোলা সারি "দেখা হয়েছে" হয় — কে, কখন — আর তালিকা থেকে সরে যায়; "দেখা গুলোও" টিক দিলে
     * ইতিহাসে ফেরে। একই ভুল আবার ঘটলে সারিটা আবার খোলে, তাই নতুন ভাঙন চাপা পড়ে না।
     * ⓘ কেবল নিজের নাগালের সারি ([[CompanylessRows::errors()]]) — একটা-একটা "দেখা হয়েছে"-র একই সীমা।
     */
    public function acknowledgeAll(Request $request): RedirectResponse
    {
        $count = $this->companyless->errors($request->user())
            ->open()
            ->update([
                'acknowledged_at' => now(),
                'acknowledged_by' => $request->user()?->getKey(),
            ]);

        return back()->with('saved', trans_choice('governance::message.errors_all_acknowledged', $count, ['count' => $count]));
    }
}
