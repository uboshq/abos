<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\Restaurant\Http\Lists\RestaurantListFilters;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Services\FloorBoard;
use App\Modules\Restaurant\Services\RestaurantBranch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ রেস্টুরেন্ট › টেবিল ও মেঝে (১৭ ডিসেম্বর ২০২৬) — এলাকা ধরে টেবিল, আসন, আকার, চালু/বন্ধ, "পরিষ্কার হলো"।
 * ⛔ দেখা `restaurant.view`; সাজানো `restaurant.table.manage`; "পরিষ্কার হলো" সার্ভিসের লোকও চাপেন (`restaurant.order.manage`)।
 */
final class TableController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:restaurant.view'),
            new Middleware('can:restaurant.table.manage', only: ['create', 'store', 'edit', 'update', 'toggle']),
            new Middleware('can:restaurant.order.manage', only: ['cleaned']),
        ];
    }

    /**
     * The floor board (every table of the branch, its state now) above the house-rules list (CO, 19 Dec 2026):
     * filter bar, search, sort, the row "Action" menu and pages - new and edit open their own form.
     */
    public function index(Request $request, FloorBoard $floor): View
    {
        $branchId = $this->branchAsked($request);
        $q = trim(PhoneInput::text($request, 'q', ''));
        $all = DiningTable::query()->where('branch_id', $branchId)->orderBy('area')->orderBy('sort')->orderBy('code')->get();

        $list = DiningTable::query()->where('branch_id', $branchId)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('code', 'like', '%'.$q.'%')->orWhere('area', 'like', '%'.$q.'%')));
        ListSort::apply($list, $request, RestaurantListFilters::TABLE_SORTS);
        $filters = RestaurantListFilters::tables($all->pluck('area')->filter()->unique()->sort()->values()->all());
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at', branch: 'branch_id'));
        $filters->apply($list, $request);

        return view('restaurant::tables.index', [
            'menu' => $this->menu->forUser($request->user()),
            'branches' => RestaurantBranch::reachable(),
            'branchId' => $branchId,
            'floorTables' => $all,
            'rows' => $list->paginate(PerPage::of())->withQueryString(),
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'sortOptions' => ListSort::labels(array_keys(RestaurantListFilters::TABLE_SORTS)),
            'q' => $q,
            'states' => $floor->statesFor($branchId),
            'canManage' => (bool) $request->user()?->can('restaurant.table.manage'),
            'canServe' => (bool) $request->user()?->can('restaurant.order.manage'),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new DiningTable(['branch_id' => $this->branchAsked($request), 'seats' => 4, 'shape' => 'square', 'sort' => 0, 'is_active' => true]));
    }

    public function edit(Request $request, int $table): View
    {
        return $this->form($request, DiningTable::query()->inViewedBranch()->findOrFail($table));
    }

    /** In use / not in use - from the row menu; a table not in use leaves the floor board and the order screen. */
    public function toggle(int $table): RedirectResponse
    {
        $row = DiningTable::query()->inViewedBranch()->findOrFail($table);
        $row->update(['is_active' => ! $row->is_active]);

        return back()->with('status', __('restaurant::tables.saved'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        DiningTable::query()->create($data + ['company_id' => CompanyContext::id(), 'is_active' => true]);

        // "Save and add another" - the next table of the same branch and area opens at once (many tables in one go)
        if ($request->boolean('again')) {
            return redirect()->route('restaurant.table.create', ['branch' => $data['branch_id'], 'area' => $data['area']])->with('status', __('restaurant::tables.saved'));
        }

        return redirect()->route('restaurant.table.index', ['branch' => $data['branch_id']])->with('status', __('restaurant::tables.saved'));
    }

    public function update(Request $request, int $table): RedirectResponse
    {
        $row = DiningTable::query()->inViewedBranch()->findOrFail($table);
        $data = $this->validated($request, $row);
        $row->update($data + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('restaurant.table.index', ['branch' => $row->branch_id])->with('status', __('restaurant::tables.saved'));
    }

    public function cleaned(int $table): RedirectResponse
    {
        DiningTable::query()->inViewedBranch()->findOrFail($table)->update(['needs_cleaning' => false]);

        return back()->with('status', __('restaurant::tables.cleaned'));
    }

    private function form(Request $request, DiningTable $table): View
    {
        if (! $table->exists && filled($request->query('area'))) {
            $table->area = mb_substr(trim(PhoneInput::text($request, 'area')), 0, 40);
        }

        return view('restaurant::tables.form', [
            'menu' => $this->menu->forUser($request->user()),
            'table' => $table,
            'branches' => RestaurantBranch::reachable(),
            'shapes' => DiningTable::SHAPES,
        ]);
    }

    private function branchAsked(Request $request): int
    {
        $asked = (int) $request->query('branch');

        return $asked > 0 && RestaurantBranch::allowed($asked) ? $asked : (RestaurantBranch::current() ?? 0);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?DiningTable $row): array
    {
        $companyId = CompanyContext::id();
        $branchId = $row?->branch_id ?? (int) $request->input('branch_id');

        $data = $request->validate([
            'branch_id' => [$row ? 'nullable' : 'required', 'integer', Rule::exists('branches', 'id')->where('company_id', $companyId),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (filled($value) && ! RestaurantBranch::allowed((int) $value)) {
                        $fail(__('restaurant::orders.no_branch'));
                    }
                }],
            'code' => ['required', 'string', 'max:20',
                Rule::unique('rest_tables', 'code')->where('company_id', $companyId)->where('branch_id', $branchId)->ignore($row?->id)],
            'area' => ['nullable', 'string', 'max:40'],
            'seats' => ['required', 'integer', 'min:1', 'max:99'],
            'shape' => ['required', Rule::in(DiningTable::SHAPES)],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        return ['branch_id' => $branchId, 'code' => trim((string) $data['code']), 'area' => filled($data['area'] ?? null) ? trim((string) $data['area']) : null,
            'seats' => (int) $data['seats'], 'shape' => (string) $data['shape'], 'sort' => (int) ($data['sort'] ?? 0)];
    }
}
