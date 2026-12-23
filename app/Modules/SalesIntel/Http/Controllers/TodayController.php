<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Models\User;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\TodayBoard;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * আজকের কাজ — নমুনা v4-এর পর্দা ১৩ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)। হিসাব [[TodayBoard]]-এ।
 *
 * ⓘ যে খোলে তার পদ ধরে খোলে: দলে SR হলে "SR হিসেবে", যাচাইয়ের চাবি থাকলে আর SR না হলে "Area Manager হিসেবে"।
 * ⓘ যাচাইয়ের চাবিওয়ালা (AM, মালিক) নিজের নিচের যেকোনো SR-এর দিনটা SR ট্যাবে দেখতে পারেন (`sr`); অন্যরা কেবল নিজেরটা।
 * ⓘ দেখার চাবিই যথেষ্ট (রুটের দল) — পাতায় কিছু বদলায় না, প্রতিটা কাজ তার নিজের পাতায় নিয়ে যায়।
 */
final class TodayController
{
    public const TABS = ['sr', 'am'];

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly TodayBoard $board,
        private readonly SettingsService $settings,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $today = Carbon::today();
        $me = $this->board->memberOf($user->id);
        $canReview = $user->can('sales_intel.entry.approve');
        $under = $canReview ? $this->board->srsUnder($me) : [];

        $default = $me?->position === 'sr' || ! $canReview ? 'sr' : 'am';
        $tab = in_array($request->query('tab'), self::TABS, true) && ($request->query('tab') === 'sr' || $canReview) ? PhoneInput::text($request, 'tab') : $default;

        $shared = [
            'menu' => $this->menu->forUser($user),
            'tab' => $tab,
            'canReview' => $canReview,
            'today' => $today,
            'deadline' => (string) ($this->settings->get('sales_intel.entry_deadline') ?: '22:00'),
        ];

        if ($tab === 'am') {
            $team = $this->board->teamToday($under, $today);
            $rows = TeamMember::query()->with(['boss', 'geoUnit'])->whereKey($under)->orderBy('name')
                ->paginate(PerPage::of())->withQueryString();

            return view('sales_intel::today.index', $shared + [
                'team' => $team,
                'teamTotals' => TodayBoard::teamTotals($team),
                'rows' => $rows,
            ]);
        }

        // ⓘ কার দিন: যাচাইয়ের চাবিওয়ালা নিচের SR বাছতে পারেন; না হলে নিজের ঘর
        $picked = (int) $request->query('sr');
        // ⛔ নিচের দলের বাইরের SR চাইলে কিছুই নয় (নিজেরটায় ফেরা নয়); SR নন এমন কারো "দিন" হয় না
        $sr = $canReview && $picked > 0 ? (in_array($picked, $under, true) ? TeamMember::query()->find($picked) : null) : $me;
        if ($sr !== null && $sr->position !== 'sr') {
            $sr = null;
        }

        $route = $sr === null ? null : $this->board->routeFor($sr, $today);
        $outlets = $route === null ? null : $this->board->outlets($route)->paginate(PerPage::of())->withQueryString();

        return view('sales_intel::today.index', $shared + [
            'sr' => $sr,
            'pickable' => $canReview ? TeamMember::query()->whereKey($under)->orderBy('name')->pluck('name', 'id')->all() : [],
            'route' => $route,
            'tasks' => $sr === null ? [] : $this->board->tasks($sr, $route, $today),
            'returned' => $sr === null ? collect() : $this->board->returned($sr, $user->id)->limit(20)->get(),
            'month' => $sr === null ? null : $this->board->month($sr, $today),
            'outlets' => $outlets,
            'sales' => $sr === null || $outlets === null ? [] : $this->board->salesToday($sr, $this->board->outlets($route)->pluck('id')->all(), $today), // ⓘ রুটের সব দোকান — সর্বমোট সব পাতার
            'visited' => $sr === null ? null : $this->board->visited($sr, $today),
            'deciders' => User::query()->whereKey($sr === null ? [] : $this->board->returned($sr, $user->id)->pluck('decided_by')->filter()->unique()->values()->all())->pluck('name', 'id')->all(),
        ]);
    }
}
