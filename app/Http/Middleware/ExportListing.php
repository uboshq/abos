<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Contracts\ExportRules;
use App\Core\Services\ExportDesk;
use App\Core\Services\ExportJournal;
use App\Core\Services\ListExport;
use App\Core\Services\ListPaper;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ?export=csv — পর্দাটা যা দেখাত, ফাইল হয়ে নামে।
 *
 * ── কেন মিডলওয়্যারে ─────────────────────────────────────────────────
 * কলামগুলো জানে কেবল Blade-এর টেবিলটা, আর সেটা জানা যায় ভিউ রেন্ডার
 * হওয়ার পর। কন্ট্রোলারে বসালে প্রতিটা কন্ট্রোলারকে নিজের কলাম দ্বিতীয়বার
 * লিখতে হত — আর দুই তালিকা একদিন আলাদা হয়ে যেত।
 *
 * এখানে উল্টো ক্রমে: রেসপন্সটা আগে তৈরি হতে দেওয়া হয়, getContent()
 * ভিউটাকে রেন্ডার করায়, রেন্ডার হওয়ার সময় x-ui.table নিজের সারিগুলো
 * ListExport-এ জমা দেয়, আর তারপর সেই জমাটা ফাইল হয়ে ফেরে।
 */
class ExportListing
{
    /** ⓘ ৫০ সারির পাতায় দশ হাজার সারি — মাসের সব বিলের চেয়ে ঢের বেশি */
    private const MAX_PAGES = 200;

    public function __construct(
        private readonly ListExport $export,
        private readonly ExportJournal $log,
        private readonly ExportDesk $desk,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // আগের অনুরোধের তালিকা যেন এই অনুরোধের ফাইলে না নামে
        $this->export->reset();

        // ⛔ "তালিকা নামানো" চাবি ছাড়া ফাইল নয় — মেনু লুকানো যথেষ্ট নয়, ঠিকানায় `?export=` লিখলেও (পরিকল্পনা §৩.১)
        /* ⭐ মডিউলের বাড়তি চাবিসহ ([[ListExport::mayExport()]], CRM চতুর্থ ফাঁক ৩০) */
        if ($this->export->wanted() && ! ListExport::mayExport($request->user(), $request)) {
            abort(403);
        }
        /* ⓘ মডিউলের সারির সীমা ([[ExportRules]]) */
        $rule = $this->export->wanted() ? app(ExportRules::class)->for($request) : null;

        // ⭐ কিউয়ের টুকরো — আগে যতদূর হয়েছে সেখান থেকে ([[ExportDesk]])
        if ($this->desk->working()) {
            $this->desk->resume($request, $this->export);
        }

        /** @var Response $response */
        $response = $next($request);

        if (! $this->export->wanted()) {
            return $response;
        }

        /*
         * শুধু সফল HTML পাতা।
         *
         * রিডিরেক্ট বা ৪০৩-এর গায়ে ?export=csv লাগিয়ে দিলে সেটা যেন
         * খালি একটা CSV না হয়ে আসল উত্তরটাই দেয় — নাহলে অনুমতি নেই
         * এমন কেউ একটা ফাঁকা ফাইল পেয়ে ভাবত তালিকাটা খালি।
         */
        if ($response->getStatusCode() !== 200 || $response instanceof StreamedResponse) {
            return $response;
        }

        // ভিউটা এখানেই রেন্ডার হয়, আর তাতেই টেবিলটা জমা পড়ে
        $content = $response->getContent();

        if ($this->desk->working()) {
            return $this->desk->gather($request, $next, $this->export, $rule['max_rows'] ?? null);
        }

        // ⭐ লম্বা তালিকা পেছনে — পর্দা সঙ্গে সঙ্গে ফেরে, ফাইল হলে বিজ্ঞপ্তি
        if ($this->desk->wants($request, $this->export, $rule['max_rows'] ?? null)) {
            $this->desk->order($request, $this->export, $rule['permission'] ?? null);

            return redirect()->route('me.exports')->with('saved', __('core.export.ordered'));
        }

        $this->gatherEveryPage($request, $next, $rule['max_rows'] ?? null);
        $capped = $rule !== null && $this->export->capRows((int) $rule['max_rows']) ? (int) $rule['max_rows'] : $this->export->cutAt();

        $format = $this->export->format();

        // চাওয়া ফরম্যাট ধরে বিষয়বস্তু — উৎস একটাই ধরা-টেবিল
        $body = match ($format) {
            'xlsx' => $this->export->xlsx(),
            'json' => $this->export->json(),
            'pdf', 'print' => $this->export->captured() === null ? null : app(ListPaper::class)->render($this->export, $request),
            default => $this->export->csv(),
        };

        /*
         * পর্দায় কোনো টেবিলই নেই — যেমন একটা ফর্ম বা ড্যাশবোর্ড।
         *
         * তখন পাতাটাই ফেরে। খালি ফাইল নামালে ব্যবহারকারী ভাবত ডেটা নেই,
         * অথচ আসলে ওই পর্দার রপ্তানি করার মতো তালিকাই নেই।
         *
         * ⛔ কিন্তু চুপচাপ পাতাটা ফেরানো নয় — Tab 3, ২৩ ডিসেম্বর ২০২৬, mgo ডেমোর ছাপা/এক্সপোর্ট-হাঁটা:
         *   ১৬ কোম্পানির ১৬টা পাতায় (চার্ট অব অ্যাকাউন্টস-এর গাছ, এলাকার গাছ, নম্বর-ধারা, ডকুমেন্টের ইনবক্স,
         *   উপহার, রোটা, খালি নোটিফিকেশন-তালিকা …) "CSV"/"Excel" চাপলে **কিছুই ঘটত না** — একই পাতা আবার।
         *   ⓘ মানুষ তিনবার চাপেন, তারপর ভাবেন ব্যবস্থাটা ভাঙা ([[x-ui.errors]]-এর একই শিক্ষা)।
         * ⭐ তাই HTML পাতায়: ঠিকানা থেকে `export` সরিয়ে একই পাতায় ফেরা, আর পাতার উপরে কারণটা
         *   ([[x-ui.errors]] layout-ই বসায়)। ⓘ ফাইল তো নয়ই, খালি ফাইলও নয় — আগের নিয়মটা থাকল।
         * ⓘ JSON/API অনুরোধে আগের মতোই উত্তরটা নিজেই — সেখানে রিডাইরেক্ট মানে নেই।
         */
        if ($body === null || $content === false) {
            if (! $request->expectsJson() && str_contains(strtolower((string) $response->headers->get('Content-Type')), 'text/html')) {
                return redirect()->to($request->fullUrlWithoutQuery(['export']))
                    ->withErrors(['export' => __('core.export.no_list_here')]);
            }

            return $response;
        }

        /*
         * খাতায় বসে ঠিক এখানেই — ফাইলটা সত্যিই বেরোনোর মুহূর্তে।
         *
         * ── কেন কন্ট্রোলারে নয় ──────────────────────────────────────
         * বাইশটা কন্ট্রোলারে একটা করে লেখা মানে তেইশতমটায় কেউ ভুলবে,
         * আর ঠিক ওই পর্দাটা দিয়েই ফাইল বেরোবে বিনা চিহ্নে। এখানে
         * লিখলে ভোলার কোনো উপায় নেই।
         *
         * ── কেন উপরে নয়, এতটা নিচে ──────────────────────────────────
         * উপরে বসালে সেই অনুরোধগুলোও খাতায় উঠত যেগুলোয় আসলে কিছু
         * নামেইনি — অনুমতি নেই, বা পর্দায় কোনো তালিকাই নেই। তখন খাতা
         * পড়ে মনে হত ফাইল গেছে, অথচ যায়নি — আর ভুল চিহ্ন কোনো চিহ্ন
         * না থাকার চেয়ে খারাপ।
         */
        $this->log->wrote($this->export->rowCount(), $capped);

        return response($body, 200, [
            'Content-Type' => match ($format) {
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'json' => 'application/json; charset=UTF-8',
                'pdf', 'print' => 'application/pdf',
                default => 'text/csv; charset=UTF-8',
            },
            // ⭐ প্রিন্ট ভিউ ব্রাউজারেই খোলে (সব পাতা দেখা, ছাপা, সেভ) — PDF নামে ফাইল হয়ে
            'Content-Disposition' => ($format === 'print' ? 'inline' : 'attachment').'; filename="'.$this->export->filename().'"',

            /*
             * রপ্তানি কখনো ক্যাশ হবে না — একই ঠিকানা কাল অন্য সংখ্যা
             * দেবে, আর পুরনো ফাইলটা দেখে কেউ ভুল হিসাব করত।
             */
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * ⭐ সব পাতা — চলতিটা নয় (৩০ সেপ্টেম্বর ২০২৬, নিরাপত্তা-অডিট ২৯ সেপ্টেম্বরের খোলা খোঁজ)।
     *
     * ⛔ আগে ফাইলে যেত কেবল পর্দার পাতাটা — ৮০০ সারির তালিকায় ৫০টা। paginator নিজের
     * কোয়েরি ধরে রাখে না, তাই বাকি পাতা ওখান থেকে চাওয়া যায় না। ⭐ তাই একই অনুরোধ
     * প্রতিটা পাতার জন্য আবার চলে — একই দরজা, একই চাবি, একই ছাঁকনি — আর টেবিলগুলো
     * পরপর জোড়া লাগে ([[ListExport::capture()]])। একশো কন্ট্রোলারে হাত দিতে হয় না।
     *
     * ⚠️ সীমা [[self::MAX_PAGES]] পাতা — একটা ভুল ছাঁকনিতে গোটা খাতা টেনে সার্ভার আটকে
     * দেওয়া যাবে না। ⭐ সীমা পেরোলে, বা মাঝের কোনো পাতা না এলে, ফাইলের শেষ সারিতেই লেখা থাকে কোথায় থামল
     * ([[ListExport::stopShort()]]) — নীরবে কাটা ফাইল পুরোটা বলে ধরা পড়ত।
     */
    private function gatherEveryPage(Request $request, Closure $next, ?int $maxRows = null): void
    {
        $whole = $this->export->lastPage();
        $pages = min($whole, self::MAX_PAGES);
        /* ⓘ সারির সীমা থাকলে যত পাতায় সীমা ভরে, তার বেশি নয় — একটা পাতা বাড়তি, যাতে "কাটা হলো" জানা যায় */
        $perPage = $this->export->rowCount();
        if ($maxRows !== null && $perPage > 0) {
            $pages = min($pages, intdiv($maxRows, $perPage) + 1);
        }

        if ($pages <= 1 || $this->export->captured() === null) {
            return;
        }

        $name = $this->export->pageName();
        $asked = $request->query->all()[$name] ?? null;

        $this->export->restartFromTheFirstPage();
        $read = 0;

        try {
            for ($page = 1; $page <= $pages; $page++) {
                $request->query->set($name, (string) $page);
                $this->export->nextPage();

                /** @var Response $again */
                $again = $next($request);

                if ($again->getStatusCode() !== 200) {
                    break;
                }

                $again->getContent();
                $read++;
            }
        } finally {
            $asked === null ? $request->query->remove($name) : $request->query->set($name, $asked);
        }

        // ⓘ বাছা সারির ফাইল: বাছা সবগুলো পাওয়া গেলে বাকি পাতা না পড়াটা কাটা নয়
        $picked = $this->export->picked();

        if ($read < $whole && ($picked === null || $this->export->rowCount() < count($picked))) {
            $this->export->stopShort();
        }
    }
}
