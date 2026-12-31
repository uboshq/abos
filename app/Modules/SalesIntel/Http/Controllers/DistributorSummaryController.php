<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\Facets;
use App\Core\ListFilter\Panel;
use App\Core\Services\MenuBuilder;
use App\Core\Support\DateFormat;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Services\DistributorBook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ডিস্ট্রিবিউটর সারাংশ — নমুনা v4-এর পর্দা ১৫ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)। হিসাব [[DistributorBook]]-এ।
 *
 * ট্যাব: এ মাস · গত মাস · বছর (১ জানুয়ারি থেকে আজ)। ছাঁকনি: এলাকার গাছের যেকোনো ঘর; সাজানো: বকেয়া (ডিফল্ট), নাম, লিফটিং।
 * ⓘ প্রতিটা অঙ্কে চাপলে সেই অঙ্কের এন্ট্রির তালিকা (রিপোর্ট "entries", একই ধরন-তারিখ-ডিস্ট্রিবিউটর) — অঙ্ক আর তালিকার মোট এক।
 */
final class DistributorSummaryController implements HasMiddleware
{
    public const TABS = ['month', 'last', 'year'];

    public const SORTS = ['due' => ['due', 'desc'], 'name_az' => ['si_distributors.name', 'asc'], 'primary' => ['primary_total', 'desc']];

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly DistributorBook $book,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.report')];
    }

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? PhoneInput::text($request, 'tab') : 'month';
        [$from, $to] = self::period($tab);
        // ⭐ যেকোনো মাস (মালিক, ৩১ ডিসেম্বর ২০২৬: তালিকায় ছাঁকনি) — বাছলে ট্যাবের বদলে সেই মাসের হিসাব; মাস এখনো চললে আজ পর্যন্ত
        $month = DateFormat::plainMonth($request->query('month'));
        if ($month !== null) {
            $tab = 'picked';
            $from = Carbon::parse($month.'-01')->startOfDay();
            $to = $from->copy()->endOfMonth()->startOfDay();
            $to = $from->isSameMonth(now()) ? now()->startOfDay() : $to;
        }
        $term = trim(PhoneInput::text($request, 'q')) ?: null;

        $query = $this->book->query($from, $to)
            ->when($term, fn ($q) => $q->where(fn ($w) => $w->where('si_distributors.name', 'like', "%{$term}%")->orWhere('si_distributors.code', 'like', "%{$term}%")));

        $filters = Columns::set([$this->areaFacet(), Facets::month('month', __('sales_intel::report.month'))]);
        $whole = clone $query;
        $filters->apply($query, $request);

        $sort = array_key_exists(PhoneInput::text($request, 'sort'), self::SORTS) ? PhoneInput::text($request, 'sort') : 'due';
        [$column, $direction] = self::SORTS[$sort];
        $totals = $this->book->totals($query);
        $rows = $query->orderBy($column, $direction)->orderBy('si_distributors.id')->paginate(PerPage::of())->withQueryString();

        return view('sales_intel::summary.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tab' => $tab,
            'from' => $from,
            'to' => $to,
            'rows' => $rows,
            'totals' => $totals,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'q' => $term,
        ]);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public static function period(string $tab): array
    {
        $today = now()->startOfDay();

        return match ($tab) {
            'last' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            'year' => [$today->copy()->startOfYear(), $today],
            default => [$today->copy()->startOfMonth(), $today],
        };
    }

    /** ⓘ এলাকার গাছের যেকোনো ঘর — বিভাগ বাছলে তার নিচের সব টেরিটরির ডিস্ট্রিবিউটর */
    private function areaFacet(): ?ChoiceFacet
    {
        $under = DistributorBook::territoriesUnder();
        $choices = [];
        // ⓘ চাবি ধরে ঘোরা, [[Columns::is()]]-এর মতো — ChoiceFacet চাবি চায় লেখা হিসেবে (`?area=12` যেমন আসে)
        foreach (GeoUnit::query()->where('is_active', true)->orderBy('level')->orderBy('code')->get()->keyBy('id') as $key => $g) {
            $ids = $under[(int) $g->id] ?? [(int) $g->id];
            $choices[(string) $key] = [
                'label' => __('sales_intel::geo.level_'.$g->level).' · '.($g->name_bn ?: $g->name_en ?: $g->code),
                'apply' => fn (Builder $q) => $q->whereIn('si_distributors.territory_id', $ids),
            ];
        }

        return $choices === [] ? null : (new ChoiceFacet('area', (string) __('sales_intel::summary.area'), $choices))->look('violet', '●');
    }
}
