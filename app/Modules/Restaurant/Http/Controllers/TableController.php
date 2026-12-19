<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Modules\Restaurant\Services\RestaurantBranch;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Services\FloorBoard;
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
            new Middleware('can:restaurant.table.manage', only: ['store', 'update']),
            new Middleware('can:restaurant.order.manage', only: ['cleaned']),
        ];
    }

    public function index(Request $request, FloorBoard $floor): View
    {
        $asked = (int) $request->query('branch');
        $branchId = $asked > 0 && RestaurantBranch::allowed($asked) ? $asked : (RestaurantBranch::current() ?? 0);

        $q = trim((string) $request->query('q', ''));
        $areas = DiningTable::query()->where('branch_id', $branchId)->whereNotNull('area')->distinct()->orderBy('area')->pluck('area')->all();
        // ⭐ টেবিল সাজানোর তালিকা — ABOS-এর ছাঁচ: শাখা (পাতা যে শাখা দেখাচ্ছে), এলাকা, আকার, চালু ধরে গোনা ছাঁকনি ([[Panel::of()]]);
        //   ⓘ উপরের মেঝের ছবি সব টেবিল দেখায়, ছাঁকনি কেবল নিচের তালিকার
        $set = new \App\Core\ListFilter\FilterSet([
            \App\Core\ListFilter\Facets::one('branch', __('restaurant::tables.branch'), RestaurantBranch::reachable()->mapWithKeys(fn ($b) => [(string) $b->id => $b->name()])->all(), (string) $branchId),
            \App\Modules\Restaurant\Support\RestaurantLists::choice('area', __('restaurant::tables.area'), array_combine($areas, $areas) ?: [], 'area', 'teal', '▦'),
            \App\Modules\Restaurant\Support\RestaurantLists::choice('shape', __('restaurant::tables.shape'), collect(DiningTable::SHAPES)->mapWithKeys(fn ($s) => [$s => __('restaurant::tables.shape_'.$s)])->all(), 'shape', 'blue', '◯'),
            \App\Modules\Restaurant\Support\RestaurantLists::yesNo('active', __('restaurant::tables.active'), 'is_active'),
        ]);
        $base = fn () => DiningTable::query()->where('branch_id', $branchId)->when($q !== '', fn ($w) => $w->where('code', 'like', '%'.$q.'%'));
        $rows = $base();
        $set->apply($rows, $request);
        $sort = \App\Modules\Restaurant\Support\RestaurantLists::sort($rows, $request, ['code' => fn ($w) => $w->orderBy('area')->orderBy('sort')->orderBy('code'), 'recent' => fn ($w) => $w->orderByDesc('id')]);

        return view('restaurant::tables.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
            'sort' => $sort,
            'filters' => \App\Core\ListFilter\Panel::of($set, $base, $request),
            'branches' => RestaurantBranch::reachable(),
            'branchId' => $branchId,
            'tables' => DiningTable::query()->where('branch_id', $branchId)->orderBy('area')->orderBy('sort')->orderBy('code')->get(),
            'states' => $floor->statesFor($branchId),
            'shapes' => DiningTable::SHAPES,
            'canManage' => (bool) $request->user()?->can('restaurant.table.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        DiningTable::query()->create($data + ['company_id' => CompanyContext::id(), 'is_active' => true]);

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
