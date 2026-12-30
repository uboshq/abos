<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Engines\Map\MapEngine;
use App\Core\Engines\Report\ReportCenterPlan;
use App\Core\Navigation\ReportFold;
use App\Core\Services\MenuBuilder;
use App\Core\Support\ScreenAddress;
use App\Models\SavedView;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * রিপোর্ট সেন্টার — সব মডিউলের রিপোর্ট এক পাতায়, মডিউল ধরে ভাগ (রিপোর্ট সেন্টার ধাপ ১, ২ অক্টোবর ২০২৬)।
 *
 * ── ⭐ মালিকের নীতি ──────────────────────────────────────────────────
 * *"যা তৈরি, কেবল সেটাই দেখায়"* — মেনুতে "শীঘ্রই আসছে" জাতীয় খালি সারি নয়। আর *"ফিন্যান্স মানচিত্রের মতো সব
 * জায়গায়"* — তাই পাতাটা একটা মানচিত্র ([[MapEngine]]): প্রথম মানচিত্র রিপোর্ট সেন্টারই।
 *
 * ── ⛔ তালিকা কোথা থেকে ──────────────────────────────────────────────
 * প্রতিটা মডিউলের মেনুর "রিপোর্ট" দল — [[MenuBuilder::forUser()]] যেভাবে সাইডবারে আঁকে, হুবহু সেটাই: অনুমতি, কোম্পানি ও
 * শাখার মডিউল-সুইচ, সারির সুইচ সব আগেই ছাঁকা। ⓘ দ্বিতীয় একটা তালিকা লিখলে একদিন সাইডবার আর রিপোর্ট সেন্টার দুই কথা
 * বলত — আর বেশি দেখানোটা ফাঁস, কম দেখানোটা হারানো রিপোর্ট।
 * ⓘ সাথে মালিকের তালিকার যেগুলো এখনো বাকি ([[ReportCenterPlan]]) — সেগুলো কেবল মালিক/অ্যাডমিন দেখেন, আর বানানো হলে
 * নিজে লিংক হয়।
 *
 * ── ⭐ প্রিয় ─────────────────────────────────────────────────────────
 * রিপোর্টের পাতায় "এই দৃশ্যটা রেখে দিন" ([[SavedView]]) — নিজের, এই কোম্পানির। এখানে কেবল সেগুলো যাদের রিপোর্ট এখনো
 * এই মানুষের তালিকায় আছে: চাবি কেড়ে নিলে প্রিয়টাও সরে, পুরনো লিংক দরজা হয় না। ⛔ খুললে ছাঁকনিগুলো রিপোর্টের নিজের
 * পথেই যায় ([[ReportFilters::resolve()]]) — প্রিয়তে অন্যের নম্বর থাকলে রিপোর্টই ফেরে।
 *
 * ⓘ রুটে `can:` নেই, ইচ্ছাকৃত: প্রতিটা সারি তার নিজের চাবিতে ছাঁকা; চাবিহীন মানুষ খালি পাতা পান, কিছু নয়।
 * ⓘ `show`, `index` নয়: এটা কোনো টেবিলের তালিকা নয় — সারিগুলো মডিউলের ঘোষণা, ডাটাবেজের নয় (প্রিয় ছাড়া, আর সেগুলো
 * একজনের নিজের হাতে রাখা কয়েকটা)।
 */
final class ReportCenterController extends Controller
{
    /** কোনো মডিউলের নয় এমন বাকি লাইনের ভাগ */
    private const ACROSS = 'across';

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly MapEngine $maps,
    ) {}

    public function show(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $menu = $this->menu->forUser($user);

        [$sections, $reports] = $this->sections($menu);

        /*
         * ⭐ মডিউলের নিজের রিপোর্ট — মালিক, ২৪ ডিসেম্বর ২০২৬: *"সব মডিউলের রিপোর্ট একসাথে দেখাইলে খুঁজতে পাওয়াটাই
         *   অসুবিধা … সেলস মডিউলে রিপোর্ট নামে একটা মেনু থাকবে … ক্লিক করলে তার এখানে কী কী রিপোর্ট আছে এগুলো সবগুলো
         *   ওপেন হবে"*। ⓘ মেনুর "রিপোর্ট" সারি `?module=<কোড>` পাঠায় — আগে সেটা পড়াই হত না, তাই সেলস থেকেও সব মডিউল আসত।
         * ⓘ অচেনা বা বন্ধ মডিউল — পুরো সেন্টার, খালি পাতা নয় (চাবিহীন মানুষের কাছে অন্যের মডিউলের নাম ফাঁস হয় না)।
         */
        $map = $this->maps->draw($sections, $user);

        // ⓘ মডিউলের চিপ — আঁকা মানচিত্র থেকে, তাই কেবল যে মডিউলের অন্তত একটা রিপোর্ট এই মানুষ খুলতে পারেন
        $chips = [];

        foreach ($map->sections as $section) {
            if ($section['code'] !== null && $section['code'] !== self::ACROSS) {
                $chips[] = ['code' => (string) $section['code'], 'title' => $section['title']];
            }
        }

        $module = $this->moduleOf($menu, $request->query('module'));

        if ($module !== null) {
            [$sections, $reports] = $this->sections([$module], true, $menu);
            $map = $this->maps->draw($sections, $user);
        }

        // ⭐ মেনুর পাশের প্যানেল (পথ ক) — একই তালিকা, কেবল টুকরোটা ([[report-finder.js]] `reportPanel()`)
        if ($request->boolean('panel')) {
            return view('reports.panel', [
                'map' => $map,
                'title' => $module === null ? __('report_center.title') : __('report_center.module_title', ['module' => $module['label']]),
                'full' => route('reports.center', $module === null ? [] : ['module' => $module['code']]),
            ]);
        }

        return view('reports.center', [
            'menu' => $menu,
            'map' => $map,
            'favourites' => $this->favourites($user, $reports),
            'reconciledOn' => ReportCenterPlan::RECONCILED_ON,
            'chips' => $chips,
            'module' => $module === null ? null : ['code' => $module['code'], 'label' => $module['label']],
        ]);
    }

    /**
     * মেনুর কোন মডিউল — নিজের কোডে, বা এক করা মডিউলের অতিথির কোডে ([[MenuBuilder::settleGuestsIntoTheirHosts()]])।
     *
     * @param  list<array<string, mixed>>  $menu
     * @return array<string, mixed>|null
     */
    private function moduleOf(array $menu, mixed $code): ?array
    {
        if (! is_string($code) || $code === '') {
            return null;
        }

        foreach ($menu as $module) {
            if ($module['code'] === $code || in_array($code, $module['codes'] ?? [], true)) {
                return $module;
            }
        }

        return null;
    }

    /**
     * মডিউল ধরে ভাগ — তৈরি রিপোর্ট মেনু থেকে, বাকিগুলো মালিকের তালিকা থেকে।
     *
     * ⭐ `$split` — একটা মডিউলের নিজের পাতা: রিপোর্টগুলো সারির `report_group` ধরে ভাগ (বিক্রয়, গ্রাহক ও আদায়, পণ্য …),
     *   অতিথি মডিউলের রিপোর্ট তার নিজের নামে; ভাগ না বলা সারি মডিউলের নামের ভাগে। ⓘ সব মডিউলের পাতায় আগের মতোই
     *   মডিউল-প্রতি এক ভাগ।
     *
     * @param  list<array<string, mixed>>  $menu
     * @param  list<array<string, mixed>>|null  $all  পুরো মেনু — এক মডিউলের পাতায় সাজানো তালিকার জন্য
     * @return array{0: list<array<string, mixed>>, 1: array<string, string>} ভাগগুলো, আর লিংক → রিপোর্টের নাম
     */
    private function sections(array $menu, bool $split = false, ?array $all = null): array
    {
        $plan = [];

        foreach (ReportCenterPlan::pending() as $line) {
            $plan[$line['module'] ?? ''][] = $line;
        }

        $sections = [];
        $reports = [];

        foreach ($menu as $module) {
            /** @var array<string, array{title: string, items: list<array<string, mixed>>}> $buckets */
            $buckets = [(string) $module['code'] => ['title' => (string) $module['label'], 'items' => []]];

            // ⓘ মেনুর রিপোর্টের সারি আর শুধু-রিপোর্ট-সেন্টারের সারি ([[MenuBuilder]] `center`) — দুটোই এখানে
            foreach (array_merge_recursive($module['groups'], $module['center'] ?? []) as $group => $rows) {
                // ⓘ অতিথি মডিউলের দলের চাবি `অতিথি:দল` ([[MenuBuilder::settleGuestsIntoTheirHosts()]])
                $ofReports = ReportFold::inReportsGroup((string) $group);

                foreach ($rows as $row) {
                    // ⓘ অন্য দলে লেখা রিপোর্ট নিজে বলে (`report_fold`) — মেনুর ভাঁজের একই নিয়ম ([[ReportFold]])
                    if (! $ofReports && ! ReportFold::isReport($row, (string) $group)) {
                        continue;
                    }

                    // ⛔ "শীঘ্রই" সারি নয় — কেবল যা খোলে
                    if (($row['url'] ?? null) === null || ($row['planned'] ?? false)) {
                        continue;
                    }

                    // ⓘ মেনু ছাঁটাইয়ের "রিপোর্ট" সারি (নিয়ম ক, ২২ ডিসেম্বর ২০২৬) এই পাতাই খোলে — সেন্টারের ভিতরে নিজের দিকে লিংক নয়
                    if (strtok((string) $row['url'], '?') === route('reports.center')) {
                        continue;
                    }

                    [$key, $title] = ReportFold::bucketOf($module, (string) $group, $row);
                    $home = $split ? $key : (string) $module['code'];
                    $buckets[$home] ??= ['title' => $title, 'items' => []];
                    // ⓘ সব মডিউলের পাতায় মডিউল এক ভাগ, ভিতরে ছোট ভাগের নাম (`group`) — আন্তর্জাতিক ধারা: এলাকা › ভাগ › রিপোর্ট
                    $buckets[$home]['items'][] = ['label' => $row['label'], 'url' => $row['url'], 'group' => $split || $key === $home ? null : $title];
                    $reports[$row['url']] = $row['label'];
                }
            }

            // ⭐ অন্য মডিউলের রিপোর্ট নিজের ভাগে সাজানো তালিকা (রিটেইল) — কেবল মডিউলের নিজের পাতায়; সব মডিউলের পাতায় ওগুলো নিজের ঘরেই আছে
            if ($split) {
                foreach (ReportFold::fromCatalogue(ReportFold::catalogueOf($module), $all ?? $menu) as $key => $bucket) {
                    $buckets[$module['code'].'.'.$key] = ['title' => $bucket['title'], 'items' => $bucket['rows']];
                }
            }

            foreach ($module['codes'] ?? [$module['code']] as $code) {
                foreach ($plan[$code] ?? [] as $line) {
                    $buckets[(string) $module['code']]['items'] = $this->withPlanLine($buckets[(string) $module['code']]['items'], $line, $reports);
                }
            }

            foreach ($buckets as $key => $bucket) {
                if ($bucket['items'] !== []) {
                    $sections[] = ['title' => $bucket['title'], 'code' => $key, 'items' => $split ? $bucket['items'] : $this->groupedTogether($bucket['items'])];
                }
            }
        }

        if ($split) {
            return [$sections, $reports];
        }

        $across = [];

        foreach ($plan[''] ?? [] as $line) {
            $across = $this->withPlanLine($across, $line, $reports);
        }

        if ($across !== []) {
            $sections[] = ['title' => __('report_center.across'), 'code' => self::ACROSS, 'items' => $across];
        }

        return [$sections, $reports];
    }

    /**
     * একই ছোট ভাগের রিপোর্ট পাশাপাশি — ভাগগুলো প্রথম যেখানে আসে সেই ক্রমে; ভাগ-না-বলা সারি আগে।
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function groupedTogether(array $items): array
    {
        $byGroup = ['' => []];

        foreach ($items as $item) {
            $byGroup[$item['group'] ?? ''][] = $item;
        }

        return array_merge(...array_values($byGroup));
    }

    /**
     * মালিকের তালিকার একটা লাইন — ⓘ বানানো হয়ে মেনুতে উঠে গেলে আর দ্বিতীয়বার নয়: সারিটা তখন উপরেই আছে।
     *
     * @param  list<array<string, mixed>>  $items
     * @param  array{key: string, module: ?string, route: string, step: int}  $line
     * @param  array<string, string>  $reports
     * @return list<array<string, mixed>>
     */
    private function withPlanLine(array $items, array $line, array $reports): array
    {
        $url = $this->maps->urlFor($line['route']);

        if ($url !== null && isset($reports[$url])) {
            return $items;
        }

        $items[] = [
            'label' => __('report_center.plan.'.$line['key']),
            'route' => $line['route'],
            'note' => __('report_center.steps.s'.$line['step']),
        ];

        return $items;
    }

    /**
     * নিজের প্রিয় রিপোর্ট — এই কোম্পানির ([[BelongsToCompany]]), আর কেবল যাদের রিপোর্ট এখনো তালিকায় আছে।
     *
     * @param  array<string, string>  $reports  লিংক → রিপোর্টের নাম
     * @return list<array{name: string, url: string, report: string}>
     */
    private function favourites(User $user, array $reports): array
    {
        $out = [];

        $views = SavedView::query()
            ->where('user_id', $user->id)
            ->orderBy('name')
            ->limit(200)
            ->get();

        foreach ($views as $view) {
            $base = ScreenAddress::url((string) $view->screen);

            if ($base === null || ! isset($reports[$base])) {
                continue;
            }

            $out[] = ['name' => (string) $view->name, 'url' => $view->url(), 'report' => $reports[$base]];
        }

        return $out;
    }
}
