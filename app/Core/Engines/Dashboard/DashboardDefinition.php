<?php

declare(strict_types=1);

namespace App\Core\Engines\Dashboard;

use App\Core\Dashboard\Widget;
use InvalidArgumentException;

/**
 * একটা মডিউলের ড্যাশবোর্ড কী কী দিয়ে তৈরি।
 *
 * ── কেন উপরে সংখ্যা, নিচে পট ─────────────────────────────────────────
 * পর্দায় ঢুকে মানুষ প্রথমে জানতে চান **আজ কেমন আছি** — সেটা কয়েকটা
 * সংখ্যা। তারপর **কেন এমন** — সেটা ধারা আর ভাগ। শেষে **এখন কী করব** —
 * সেটা তালিকা।
 *
 * ক্রমটা এখানে বাঁধা, প্রতিটা মডিউলের পছন্দে নয়। বারোটা মডিউল বারো
 * রকম সাজালে পর্দাগুলো এক পরিবারের মনে হত না, আর মানুষ প্রতিটায় নতুন
 * করে চোখ সেট করতেন।
 */
final class DashboardDefinition
{
    /**
     * @param  list<Stat>  $stats
     * @param  list<Series|Breakdown>  $panels
     * @param  list<Listing>  $listings
     * @param  list<Tile>  $tiles
     * @param  list<Widget>  $reminders
     */
    public function __construct(
        public readonly string $title,
        public readonly string $subtitle,
        public readonly array $stats = [],
        public readonly array $panels = [],
        public readonly array $listings = [],

        /**
         * দ্রুত-কাজের টাইল — পড়ার পর করার জায়গা।
         *
         * সবার উপরে বসে, সংখ্যারও আগে: মানুষ প্রায়ই ড্যাশবোর্ডে আসেন
         * কিছু **করতে**, আর তখন সংখ্যাগুলো পেরিয়ে নামতে হলে পরেরবার
         * তিনি সোজা মেনুতে যান।
         */
        public readonly array $tiles = [],

        /**
         * করণীয় — মডিউলের নিজের উইজেট থেকেই।
         *
         * ── কেন নতুন কোনো ধরন নয় ────────────────────────────────────
         * প্রতিটা মডিউল ইতিমধ্যেই [[DashboardWidgets]] দিয়ে বলে "কী
         * আটকে আছে" — হোম পর্দা সেটাই দেখায়। ড্যাশবোর্ডের জন্য
         * দ্বিতীয়বার একই কথা লেখালে দুইটা তালিকা একদিন আলাদা হত।
         */
        public readonly array $reminders = [],

        /**
         * ⭐ ড্যাশবোর্ডের মাথায় খোঁজার ঘর — কোথায় পাঠায় আর কোন নামে (কন্ট্রোল প্যানেলের পরিকল্পনা, দফা ৩: "হোম থেকে সব সেটিং জুড়ে
         * খোঁজা; ফল সরাসরি সেই সেটিংয়ে")। চাবি না থাকলে ঘরটাই নেই ([[DashboardEngine]])।
         *
         * @var array{action: string, name: string, placeholder: string, permission: string}|null
         */
        public readonly ?array $search = null,

        /**
         * ⭐ মডিউলের নিজের অংশ — পাতার সবার নিচে, তালিকারও পরে (মালিক, ৯ নভেম্বর ২০২৬: অর্থের ড্যাশবোর্ডে চলতি মূলধন "সবার নিচে",
         * মালিকের ছবির হুবহু, তারিখ বাছার ঘরসহ)। ⓘ সংখ্যা-চার্ট-তালিকার সাধারণ ছাঁচে যা ধরে না, তা মডিউল নিজের Blade-এ আঁকে।
         *
         * ⓘ `place` = `top` হলে সংখ্যার আগে মাথায়, নাহলে সবার নিচে; `data` একটা Closure-ও হতে পারে — তখন অঙ্ক কেবল পাতা আঁকার
         * সময় গোনা হয় (হোম অন্য মডিউলের সংজ্ঞা তোলে, অংশগুলো আঁকে না)।
         *
         * @var list<array{view: string, data: array<string, mixed>|\Closure(): array<string, mixed>, permission?: string|list<string>, place?: 'top'|'bottom', covers?: list<string>, hide_on_own_board?: bool}>
         */
        public readonly array $sections = [],

        /**
         * ⭐ পাতায় কেবল নিজের সারি (sections) — মালিকের চূড়ান্ত নমুনার হুবহু (10 নভেম্বর 2026 রাত: "100% স্যাম্পলের সাথে মিল রেখে")।
         * ⓘ সংখ্যা-চার্ট-তালিকা তবু থাকে — হোম, ফোন আর খোঁজা ওগুলো পড়ে; কেবল মডিউলের নিজের পাতায় আঁকা হয় না ([[forPage()]])।
         */
        public readonly bool $board = false,
    ) {
        // ⓘ নিজের সারিতে আঁকা ড্যাশবোর্ডও (মালিকের চূড়ান্ত নমুনার হুবহু, 10 নভেম্বর 2026 রাত) খালি নয় — sections-ই তার সবটা
        if ($stats === [] && $panels === [] && $listings === [] && $sections === []) {
            throw new InvalidArgumentException(
                "Dashboard '{$title}' has nothing on it. An empty dashboard is worse than none: "
                .'it teaches people the screen is not worth opening.'
            );
        }
    }

    /**
     * ⭐ মডিউলের নিজের পাতার রূপ — `board` হলে কেবল sections (সংখ্যা, চার্ট, তালিকা, টাইল, করণীয় পাতায় আঁকা হয় না); নাহলে হুবহু এটাই।
     */
    public function forPage(bool $own = false): self
    {
        $page = $this->coveredPage();

        return $own ? $page->onOwnBoard() : $page;
    }

    /**
     * ⭐ ABOS-এর নিজের রূপে প্রথম পর্দায় অন্তত বারোটা চার্ট — মালিক, ৭ ডিসেম্বর ২০২৬ (নমুনা dashboards-8-charts-7-dec: "ঠিক আছে … চেক দিয়া
     *   এটার কাজ শুরু করো")। গ্রাফের বোর্ডের কার্ডের পরে মডিউলের বাকি চার্ট (একই Series/Breakdown, বোর্ডের মাপে আঁকা) আর বাকি সূচক
     *   চারটা করে "এক নজরে" কার্ডে; যা বোর্ডে এল, পাতায় আর আলাদা নয় — একটাও হারায় না, একই অঙ্ক দুইবার নয়।
     * ⓘ তালিকা, টাইল আর "নজরে রাখুন" আগের মতো নিচে। ⛔ নকল রূপে ডাকা হয় না ([[Ui::wearsOwnDashboard()]]) — সেখানে পাতা হুবহু আগের।
     * ⓘ বোর্ড না থাকলে (নিজের সারিতে আঁকা অর্থ/মজুদ/বিক্রয়) কিছুই বদলায় না — ওদের সাজ [[board-arrange.js]]-এ।
     */
    private function onOwnBoard(): self
    {
        $at = null;
        foreach ($this->sections as $i => $section) {
            if ($section['view'] === 'dashboard.viz-board' && ($section['place'] ?? 'bottom') === 'top') {
                $at = $i;
                break;
            }
        }

        // ⓘ "নাম + অঙ্ক" দুই ঘরের তালিকা (সেরা পাঁচ, সবচেয়ে বেশি বকেয়া …) বোর্ডে আড়াআড়ি দাগ হয় — একই সারি, একই অঙ্ক, তালিকার "সব দেখুন"
        // ⛔ সুইচে-জন্মানো জিনিস ([[Stat::$onlyWithNewBoards]]) বোর্ডে ওঠে না — live 1.5.5-এর মতো নিজের টাইল/প্যানেল/তালিকায় থাকে
        $ranked = $at === null ? [] : array_filter($this->listings, fn (Listing $l): bool => ! $l->onlyWithNewBoards && self::chartable($l));
        $foldStats = array_values(array_filter($this->stats, fn (Stat $s): bool => ! $s->onlyWithNewBoards));
        $foldPanels = array_values(array_filter($this->panels, fn (Series|Breakdown $p): bool => ! $p->onlyWithNewBoards));

        // ⛔ বোর্ডের চাবি যাঁর নেই, তাঁর কাছে বোর্ডই আঁকা হয় না — তখন সূচক আর চার্ট আগের জায়গায়, হারায় না
        if ($at === null || ($foldStats === [] && $foldPanels === [] && $ranked === [])
            || (isset($this->sections[$at]['permission']) && ! auth()->user()?->can($this->sections[$at]['permission']))) {
            return $this;
        }

        $stats = $foldStats;
        $panels = $foldPanels;
        $rankCards = array_map(fn (Listing $l) => self::rankCard($l), array_values($ranked));
        $board = $this->sections[$at];
        $data = $board['data'];
        $label = __('core.viz.glance');

        $board['data'] = function () use ($data, $stats, $panels, $label, $rankCards): array {
            $base = value($data);
            $glances = array_map(
                fn (array $chunk, int $i) => \App\Core\Dashboard\Viz\Card::glance($i === 0 ? $label : $label.' · '.($i + 1), $chunk),
                array_chunk($stats, 4), array_keys(array_chunk($stats, 4)),
            );
            $charts = array_map(fn ($panel) => \App\Core\Dashboard\Viz\Card::fromPanel($panel), $panels);

            // ⓘ নমুনার ক্রম: "এক নজরে" আগে, তারপর বোর্ডের কার্ড, তারপর আগের চার্টগুলো; বাকি "এক নজরে" শেষে
            $base['vizCards'] = [...array_slice($glances, 0, 1), ...($base['vizCards'] ?? []), ...$charts, ...$rankCards, ...array_slice($glances, 1)];

            return $base;
        };

        $sections = $this->sections;
        $sections[$at] = $board;
        // ⓘ যে সারির সব চার্ট বোর্ডে উঠে এসেছে, সে নিজের রূপে নিচে আর আঁকা হয় না (`hide_on_own_board`) — একই অঙ্ক দুইবার নয়
        $sections = array_values(array_filter($sections, fn (array $s): bool => ($s['hide_on_own_board'] ?? false) !== true));

        return new self(
            title: $this->title,
            subtitle: $this->subtitle,
            stats: array_values(array_filter($this->stats, fn (Stat $s): bool => $s->onlyWithNewBoards)),
            panels: array_values(array_filter($this->panels, fn (Series|Breakdown $p): bool => $p->onlyWithNewBoards)),
            listings: array_values(array_filter($this->listings, fn (Listing $l): bool => ! in_array($l, $ranked, true))),
            tiles: $this->tiles,
            reminders: $this->reminders,
            search: $this->search,
            sections: $sections,
        );
    }

    /**
     * "নাম + অঙ্ক" তালিকা কি না — ঠিক দুই ঘর, একটা সংখ্যার, অন্তত দুই সারি; নোট, মোট বা বড় নায়কের তালিকা নয় (চার্টে সেগুলো হারাত)।
     */
    private static function chartable(Listing $l): bool
    {
        if (count($l->columns) !== 2 || $l->note !== null || $l->total !== null || $l->hero || $l->rows->count() < 2) {
            return false;
        }

        return count(array_filter($l->columns, fn (array $c): bool => ($c['numeric'] ?? false) === true)) === 1;
    }

    /** @return array<string, mixed> তালিকার সারিগুলো আড়াআড়ি দাগে — নাম বাঁয়ে, তালিকার একই লেখা অঙ্ক ডানে, বড় থেকে ছোট আটটা পর্যন্ত */
    private static function rankCard(Listing $l): array
    {
        $text = function (mixed $v): string {
            $v = $v instanceof \Illuminate\Contracts\Support\Htmlable ? $v->toHtml() : ($v instanceof \Illuminate\Contracts\View\View ? $v->render() : (string) $v);

            return trim(html_entity_decode(strip_tags($v), ENT_QUOTES));
        };
        [$name, $amount] = ($l->columns[0]['numeric'] ?? false) === true ? [$l->columns[1], $l->columns[0]] : [$l->columns[0], $l->columns[1]];
        $rows = [];
        foreach ($l->rows->take(8) as $row) {
            $shown = $text(($amount['render'])($row));
            $digits = preg_replace('/[^0-9.\-]/', '', strtr($shown, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9', '−' => '-']));
            // ⓘ অঙ্ক লেখা হয়েই থাকে (bcmath-এ তুলনা) — float নয় ([[MoneyIsNeverAFloatTest]]); আঁকার মাপ [[Svg]] নিজে নেয়
            $digits = is_numeric($digits) ? $digits : '0';
            $rows[] = [mb_strimwidth($text(($name['render'])($row)), 0, 16, '…'), $digits, $shown];
        }
        usort($rows, fn (array $a, array $b) => bccomp($b[1], $a[1], 4));

        return \App\Core\Dashboard\Viz\Card::make($l->label, 'hbars', [
            'v' => array_column($rows, 1), 'l' => array_column($rows, 0), 'top' => array_column($rows, 2),
        ], href: (string) $l->href);
    }

    private function coveredPage(): self
    {
        /*
         * ⓘ বোর্ডের কোনো সারির চাবি যাঁর নেই (যেমন কেবল মূলধনের চাবি — অর্থের সব সারি হিসাবের চাবি চায়), তাঁর পাতা খালি হত, আর খালি
         *   ড্যাশবোর্ড ভাঙে (৫০০; Mac run of 050355e0c, EveryModuleDashboardHasItsOwnDoorTest)। ⭐ তখন আগের কার্ড-চার্টের পাতা — চাবি মেনে
         *   যা তাঁর দেখার, সেটুকুই ([[DashboardEngine::for()]] আগেই ছেঁকেছে)।
         */
        if ($this->board && $this->sections !== []) {
            return new self(title: $this->title, subtitle: $this->subtitle, search: $this->search, sections: $this->sections);
        }

        /*
         * ⭐ গ্রাফের বোর্ড যা দেখায়, পাতায় সেই সংখ্যা-চার্ট-তালিকা আর আলাদা নয় — মালিক, ২০ নভেম্বর ২০২৬ ("একই জিনিস দুই জায়গায় দেখানোর
         *   দরকার নেই"; নমুনা RoPEayT7)। অংশটা `covers`-এ বলে কোন নামগুলো সে গ্রাফে এনেছে; বাকি সব আগের মতো নিচে, কিছু হারায় না।
         * ⓘ কেবল এই পাতায় — হোম, ফোন আর খোঁজা পুরো সংজ্ঞাই পড়ে।
         */
        $covers = [];
        foreach ($this->sections as $section) {
            foreach ($section['covers'] ?? [] as $label) {
                $covers[(string) $label] = true;
            }
        }

        if ($covers === []) {
            return $this;
        }

        $keep = fn (array $items) => array_values(array_filter($items, fn ($item) => ! isset($covers[$item->label])));

        return new self(
            title: $this->title,
            subtitle: $this->subtitle,
            stats: $keep($this->stats),
            panels: $keep($this->panels),
            listings: $keep($this->listings),
            tiles: $this->tiles,
            reminders: $this->reminders,
            search: $this->search,
            sections: $this->sections,
        );
    }
}
