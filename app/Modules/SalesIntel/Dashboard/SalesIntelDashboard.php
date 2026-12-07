<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Dashboard;

use App\Core\Contracts\ProvidesDashboard;
use App\Core\Dashboard\Viz\Card;
use App\Core\Dashboard\Viz\Svg;
use App\Core\Engines\Dashboard\DashboardDefinition;
use App\Core\Engines\Dashboard\Stat;
use App\Core\Support\Money;
use App\Core\Support\Ui;
use Illuminate\Support\Carbon;

/**
 * সেলস ইন্টেলিজেন্সের জাতীয় ড্যাশবোর্ড — নমুনা v2-এর পর্দা ১ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ গ্রাফ উপরে, সমস্যা কেন্দ্র সবার নিচে (মালিক, ১ ডিসেম্বর: *"সমস্যা কেন্দ্রগুলো সবার নিচে … গ্রাফগুলো সবার উপরে"*) —
 *    সমস্যার সারির view `…board-top`, [[dashboard.module]] তাকে নিচে বসায়।
 * ⓘ লক্ষ্য %, বাজেট আর ইনসেনটিভের সংখ্যা ধাপ ৪-এ (লক্ষ্য ও বাজেট তৈরি হলে) — তথ্য ছাড়া "0%" দেখানো মিথ্যা হত।
 * ⓘ মাঠের মান (কভারেজ, প্রোডাক্টিভ কল, LPC) দোকান ধরে এন্ট্রি এলে — ধাপ ৩খ।
 */
final class SalesIntelDashboard implements ProvidesDashboard
{
    public static function dashboard(): DashboardDefinition
    {
        $today = Carbon::today();
        $board = app(SalesIntelBoard::class);
        $totals = $board->monthTotals($today);
        $stat = fn (string $kind, string $tone = Stat::NEUTRAL) => new Stat(
            label: __('sales_intel::dashboard.kpi.'.$kind),
            value: Money::format($totals[$kind]),
            hint: __('sales_intel::dashboard.kpi_hint'),
            tone: $tone,
        );

        return new DashboardDefinition(
            title: __('sales_intel::menu.dashboard'),
            subtitle: '',
            stats: [
                $stat('secondary'),
                $stat('primary'),
                $stat('delivery'),
                $stat('return', Stat::WARN),
                $stat('collection'),
            ],
            sections: [
                Card::board(fn (): array => self::charts($board, $today, $totals), permission: 'sales_intel.view'),
                [
                    'view' => 'sales_intel::dashboard.board-top',
                    'place' => 'top',
                    'permission' => 'sales_intel.view',
                    'data' => fn (): array => ['problems' => $board->problems($today)],
                ],
            ],
        );
    }

    /** @return list<array<string, mixed>> */
    /** @param  array<string, string>  $totals */
    private static function charts(SalesIntelBoard $board, Carbon $today, array $totals): array
    {
        $trend = $board->trend($today);
        $mix = $board->productMix($today);
        $top = $board->topDistributors($today);

        return [
            Card::make(__('sales_intel::dashboard.c_trend'), 'line', [
                'v' => $trend['secondary'], 'v2' => $trend['primary'], 'l' => $trend['labels'], 'color' => Svg::PALETTE[0], 'c2' => Svg::PALETTE[1],
            ], sub: __('sales_intel::dashboard.c_trend_sub'), legend: [
                [__('sales_intel::dashboard.kpi.secondary'), Svg::PALETTE[0]], [__('sales_intel::dashboard.kpi.primary'), Svg::PALETTE[1]],
            ], href: route('sales_intel.review.index', ['tab' => 'done']), colour: '#2563eb'),

            Card::make(__('sales_intel::dashboard.c_mix'), 'donut', $mix === [] ? [] : [
                'p' => array_map(fn (array $p) => [$p[0], $p[1], null, Money::format($p[1])], $mix),
                'c' => Money::format(array_reduce($mix, fn (string $c, array $p) => bcadd($c, $p[1], 4), '0')), 'cs' => __('sales_intel::dashboard.this_month'),
            ], sub: __('sales_intel::dashboard.c_mix_sub'), colour: '#9333ea'),

            Card::make(__('sales_intel::dashboard.c_top'), 'hbars', $top === [] ? [] : [
                'v' => array_map(fn (array $t) => $t[1], $top), 'l' => array_map(fn (array $t) => $t[0], $top),
            ], sub: __('sales_intel::dashboard.c_top_sub'), href: route('sales_intel.distributors.index'), colour: '#16a34a'),
            ...(Ui::viewerWearsOwnDashboard() ? self::ownCharts($board, $today, $totals) : []),
        ];
    }

    /**
     * ⭐ নিজের রূপে আরও তিনটা — প্রথম পর্দায় আটটা (মালিক, ৭ ডিসেম্বর ২০২৬; নমুনা dashboards-8-charts "সেলস ইন্টেলিজেন্স")।
     * ⓘ সব অনুমোদিত এন্ট্রি থেকে ([[SalesIntelBoard]]-এর একই নিয়ম): প্রাইমারি থেকে সেকেন্ডারি রূপান্তর (উপরের দুই মোটের ভাগ, নতুন গোনা নেই),
     *   এ মাসের দিন ধরে সেকেন্ডারি (যোগ = সেকেন্ডারির মোট), ডিস্ট্রিবিউটর ধরে প্রাইমারি বনাম সেকেন্ডারি।
     *
     * @param  array<string, string>  $totals
     * @return list<array<string, mixed>>
     */
    private static function ownCharts(SalesIntelBoard $board, Carbon $today, array $totals): array
    {
        $t = fn (string $key, array $with = []): string => (string) __('sales_intel::dashboard.'.$key, $with);
        // ⓘ ভাগ bcmath-এ, লেখা হয়ে — float নয়; দাগ একশোর বেশি টানে না, লেখায় আসল ভাগ
        $rate = bccomp($totals['primary'], '0', 4) > 0 ? bcdiv($totals['secondary'], $totals['primary'], 4) : null;
        $percent = $rate === null ? '' : bcadd(bcmul($rate, '100', 4), '0.5', 0).'%';
        $days = $board->daily($today);
        $pairs = $board->distributorPairs($today);

        return [
            Card::make($t('c_conversion'), 'gauge', $rate === null ? [] : [
                'v' => bccomp($rate, '1', 4) > 0 ? '1' : $rate, 'label' => $percent,
                'sub' => $t('c_conversion_gauge', ['secondary' => Money::format($totals['secondary'], 0), 'primary' => Money::format($totals['primary'], 0)]),
            ], value: $percent, sub: $t('c_conversion_sub'), colour: Svg::PALETTE[2]),
            Card::make($t('c_daily'), 'bars', bccomp(array_reduce($days['v'], fn (string $c, string $v) => bcadd($c, $v, 4), '0'), '0', 4) <= 0 ? [] : [
                'v' => $days['v'], 'l' => $days['l'], 'top' => array_map(fn () => '', $days['v']), 'color' => Svg::PALETTE[0],
            ], value: Money::format($totals['secondary'], 0), sub: $t('c_daily_sub'), href: route('sales_intel.review.index', ['tab' => 'done']), colour: Svg::PALETTE[0]),
            Card::make($t('c_pairs'), 'pairs', $pairs === [] ? [] : [
                'a' => array_column($pairs, 1), 'b' => array_column($pairs, 2), 'l' => array_column($pairs, 0),
                'ca' => Svg::PALETTE[1], 'cb' => Svg::PALETTE[0],
            ], sub: $t('c_pairs_sub'), legend: [[$t('kpi.primary'), Svg::PALETTE[1]], [$t('kpi.secondary'), Svg::PALETTE[0]]],
                href: route('sales_intel.distributors.index'), colour: Svg::PALETTE[1]),
        ];
    }
}
