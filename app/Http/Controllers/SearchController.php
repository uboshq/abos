<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Engines\Assistant\AssistantEngine;
use App\Core\Engines\Search\SearchEngine;
use App\Core\Engines\Search\SearchHit;
use App\Core\Engines\Search\StartingPoints;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CreateMenu;
use App\Core\Support\EveryCreate;
use App\Core\Support\PhoneInput;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * উপরের খোঁজার ঘরটা — যা এতদিন কিছুই করত না।
 *
 * ── কী ভাঙা ছিল, ১৪ সেপ্টেম্বর ২০২৬ ──────────────────────────────────
 * ⛔ টপবারের "যেকোনো কিছু খুঁজুন" বোতামটা `open-command-center` নামে
 * একটা ঘটনা পাঠাত, আর **পুরো রিপোতে তার কোনো শ্রোতা ছিল না**। বোতামটা
 * দেখতে জীবিত, চাপলে কিছুই হয় না।
 *
 * ⚠️ আর কথাটা টপবারের মন্তব্যে **লেখাও ছিল** — *"খোঁজার বোতামটা আজও
 * কিছুই করে না… ততক্ষণ বোতামটা নতুন জায়গায় বসল, কিন্তু প্রতিশ্রুতিটা
 * এখনো ফাঁকা।"* ⓘ অর্থাৎ ভুলটা কেউ ধরেনি এমন নয়; ধরা ছিল, লেখা ছিল,
 * আর তবু মাসখানেক পর্দায় একটা মৃত বোতাম বসে ছিল।
 *
 * ⓘ `SearchEngine`-ও লেখা হয়ে গিয়েছিল, কেবল তাকে কেউ ডাকত না। এই
 * কন্ট্রোলারটা সেই একটা অনুপস্থিত তার।
 *
 * ── কেন JSON, পুরো পাতা নয় ───────────────────────────────────────────
 * খোঁজা একটা **চলমান** কাজ: মানুষ টাইপ করেন, ফল সরু হয়, তারপর একটায়
 * চাপেন। প্রতিটা অক্ষরে পুরো পাতা বদলালে সেটা খোঁজা নয়, নেভিগেশন।
 */
class SearchController extends Controller
{
    public function __construct(private readonly SearchEngine $search) {}

    public function __invoke(Request $request): JsonResponse
    {
        // ⭐ "+" বোতামের বাকি তালিকা — চাপলে তবেই আসে, প্রতিটা পাতায় নয় ([[EveryCreate]]; মালিক, ৩১ ডিসেম্বর ২০২৬)
        if ($request->boolean('create')) {
            $user = $request->user();
            $chosen = app(CreateMenu::class)->groups($user)->flatten(1)->pluck('href')->all();

            return response()->json([
                'modules' => $user === null ? [] : app(EveryCreate::class)->forUser($user, PhoneInput::text($request, 'here', ''), $chosen),
            ]);
        }

        $term = trim(PhoneInput::text($request, 'q', ''));

        /*
         * ⭐ খালি বাক্স — সাম্প্রতিক কাগজ আর প্রস্তাবিত কাজ, ২ অক্টোবর ২০২৬।
         *
         * ⓘ ডিজাইন-চেকলিস্ট, ধাপ ৭ · ৫। ⚠️ কেবল **একেবারে খালি** হলে — এক
         * অক্ষরে মানুষ খুঁজছেন, তখন পুরনো তালিকা ফিরিয়ে দিলে মনে হত খোঁজাটা
         * কিছুই শুনছে না। ⛔ দেয়াল [[StartingPoints]]-এ, প্রতিটা সারিতে।
         */
        if ($term === '') {
            $start = app(StartingPoints::class);
            $user = $request->user();

            $recent = $user === null ? [] : $start->recent($user);

            return response()->json([
                'hits' => [],
                'recent' => $recent,
                'actions' => $user === null ? [] : $start->actions($user, $recent),
            ]);
        }

        /*
         * ⓘ দুই অক্ষরের নিচে খোঁজা হয় না — একটা অক্ষরে প্রায় সব সারিই
         * মেলে, আর তাতে ফলের তালিকাটা কাজে আসে না, কেবল ডাটাবেজ ব্যস্ত
         * করে। ⚠️ খালি ফল ফেরানো হয়, ভুল নয়: মানুষ তখনো টাইপ করছেন।
         * ⭐ তিন অক্ষর — টাইপের সাথে চলা সব সার্ভার-খোঁজার একই সীমা ([[SearchEngine::MIN_TERM]]; মালিক, ২৩ নভেম্বর ২০২৬)।
         */
        if (mb_strlen($term) < SearchEngine::MIN_TERM) {
            return response()->json(['hits' => []]);
        }

        $hits = $this->search->search($term, $request->user());
        $pages = $this->pagesMatching($term, $request->user());
        // ⭐ লিখেও কাজ পাওয়া যায়; যে "নতুন" পাতা মেনুর ফলেই আছে তা দ্বিতীয়বার নয় ([[StartingPoints::actionsMatching()]])
        $actions = $request->user() === null ? [] : array_filter(
            app(StartingPoints::class)->actionsMatching($request->user(), $term),
            fn (array $action): bool => ! in_array($action['url'], array_column($pages, 'url'), true),
        );
        $all = [...$pages, ...$actions, ...array_map(fn (SearchHit $hit): array => [
            'type' => $hit->type,
            'no' => $hit->documentNo,
            'label' => $hit->label,
            'url' => $hit->url,
        ], $hits)];

        /*
         * ⭐ কে কী খুঁজল — কন্ট্রোল প্যানেলের খাতায় (মালিক, ১০ নভেম্বর ২০২৬: "ke ki search korlo … control penel e alada vabe
         * rakte hobe"; কোপাইলট ধাপ ০)। ⓘ যে পাতা থেকে খুঁজল, তা ব্রাউজারের Referer থেকে — কেবল পথ, ঠিকানার প্রশ্ন-অংশ নয়।
         * ⓘ খাতায় লেখা না গেলেও খোঁজা চলে — খাতার ভুল মানুষের কাজ আটকায় না।
         */
        if ($request->user() !== null) {
            try {
                app(AssistantEngine::class)->recordSearch(
                    $request->user(), $term, count($all), parse_url((string) $request->headers->get('referer', ''), PHP_URL_PATH) ?: null,
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json([
            // ⭐ পাতা আগে, তারপর কাগজ ([[pagesMatching()]]) — একটাই খোঁজা (ওয়েবের মান ধাপ ২, ভুল ২)
            'hits' => $all,
        ]);
    }

    /**
     * ⭐ মেনুর পাতাও খোঁজায় — ওয়েবের মান ধাপ ২ (মালিকের আদেশ "100% int. standard", ২০ অক্টোবর ২০২৬; SAP Fiori: একটাই খোঁজা)।
     *
     * ⛔ আগে দুইটা খোঁজার ঘর ছিল: বারের "যেকোনো কিছু খুঁজুন" (কেবল কাগজ আর মানুষ) আর মডিউল-প্যানেলের "হিসাব · খুঁজুন" (কেবল
     * সেই মডিউলের পাতা)। Fiori-তে একটাই — তাই প্যানেলের ঘর উঠে গেল, আর তার কাজ এখানে এল: যিনি পাতাটার নাম আধা মনে রাখেন
     * ("রোল"), তিনিও একই ঘরে পান। ⓘ মেনু যেমন দেখায় তেমনই — [[MenuBuilder::forUser()]] অনুমতি আর ফোন-সুইচ ছেঁকে দেয়,
     * পরিকল্পিত (লিংক নেই) পাতা বাদ; ধরন-ঘরে মডিউলের নাম। সর্বোচ্চ ৮টা, যাতে কাগজের ফলও দেখা যায়।
     *
     * @return list<array{type: string, no: string, label: string, url: string}>
     */
    private function pagesMatching(string $term, ?User $user): array
    {
        $needle = mb_strtolower($term);
        $out = [];

        foreach (app(MenuBuilder::class)->forUser($user) as $module) {
            /*
             * ⭐ মডিউলের নামেও — লিখলে সরাসরি তার প্রথম পাতায় (মালিক, ২৪ অক্টোবর ২০২৬): বাঁ রেলে সব মডিউল ধরে না, বাকিগুলো
             * "⋯ আরও"-তে; নাম জানা থাকলে খোঁজার ঘর থেকেই এক চালে। ⓘ চাবিহীন মডিউল এখানে আসেই না (forUser ছেঁকে দেয়)।
             */
            $first = collect($module['groups'] ?? [])->flatten(1)->firstWhere('url', '!==', null);
            if ($first !== null && str_contains(mb_strtolower((string) $module['label']), $needle)) {
                $out[$first['url']] = ['type' => __('core.search.module'), 'no' => '', 'label' => (string) $module['label'], 'url' => (string) $first['url']];
            }

            /*
             * ⭐ এক করা মডিউলের ভিতরের পুরনো মডিউলের নামেও (মালিক, ২০ নভেম্বর ২০২৬) — "গ্রাহক", "অর্থ", "স্থায়ী সম্পদ" লিখলে তার নিজের
             *   ড্যাশবোর্ড/প্রথম পাতা, নাম "বিক্রয় › গ্রাহক"। ⓘ নিজের টাইল আর নেই, তাই আগের লাইনটা আর ধরত না।
             */
            foreach ((array) ($module['guest_labels'] ?? []) as $guestCode => $guestLabel) {
                if (! str_contains(mb_strtolower((string) $guestLabel), $needle)) {
                    continue;
                }

                // ⛔ `null['url']` লারাভেলে ব্যতিক্রম — তাই আগে সারি, তারপর ঠিকানা
                $guestRow = collect($module['members'] ?? [])->firstWhere('code', $guestCode)
                    ?? collect($module['groups'] ?? [])->flatten(1)
                        ->first(fn (array $r): bool => ($r['module'] ?? null) === $guestCode && ($r['url'] ?? null) !== null);
                $guestUrl = is_array($guestRow) ? ($guestRow['url'] ?? null) : null;

                if ($guestUrl !== null) {
                    $out[$guestUrl] = ['type' => __('core.search.module'), 'no' => '', 'label' => $module['label'].' › '.$guestLabel, 'url' => (string) $guestUrl];
                }
            }

            foreach (collect($module['groups'] ?? [])->flatten(1) as $item) {
                $label = (string) ($item['label'] ?? '');

                if (($item['url'] ?? null) === null || ! str_contains(mb_strtolower($label), $needle)) {
                    continue;
                }

                // ⓘ একই ঠিকানায় মডিউলের ফল আগে বসলে সেটাই থাকে — নইলে "মডিউল" ফলটা প্রথম পাতার নামে চাপা পড়ত
                $out[$item['url']] ??= ['type' => (string) $module['label'], 'no' => '', 'label' => $label, 'url' => (string) $item['url']];
            }
        }

        /*
         * ⭐ শব্দের শুরুতে মিল আগে, মাঝখানের মিল পরে (fe, ২৫ অক্টোবর ২০২৬; আন্তর্জাতিক মান — Fiori, Spotlight)। ⛔ আগে মেনুর ক্রমেই
         * আসত: "স্থায়ী" লিখলে "বাকি নিয়ন্ত্রণ · অস্থায়ী সীমা…" (মাঝখানে মিল) "মডিউল · স্থায়ী সম্পদ"-এর আগে বসত। ⓘ সমান হলে আগের
         * ক্রম (usort স্থির) — তাই মডিউলের ফল তার নিজের পাতাগুলোর আগেই থাকে। আটটা বাছা হয় সাজানোর পরে, যাতে পরে আসা শুরুর-মিল কাটা না পড়ে।
         */
        $hits = array_values($out);
        usort($hits, fn (array $a, array $b): int => $this->startsAWord($a['label'], $needle) <=> $this->startsAWord($b['label'], $needle));

        return array_slice($hits, 0, 8);
    }

    /** ০ — লেখার শুরুতে বা কোনো শব্দের শুরুতে মেলে; ১ — কেবল শব্দের মাঝখানে */
    private function startsAWord(string $label, string $needle): int
    {
        return preg_match('/(?:^|[\s·,\-—\/(])'.preg_quote($needle, '/').'/u', mb_strtolower($label)) === 1 ? 0 : 1;
    }
}
