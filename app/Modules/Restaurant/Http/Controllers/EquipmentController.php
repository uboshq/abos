<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\ListFilter\FilterSet;
use App\Core\ListFilter\Panel;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\Actor;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Restaurant\Models\Equipment;
use App\Modules\Restaurant\Services\RestaurantBranch;
use App\Modules\Restaurant\Support\RestaurantLists;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ যন্ত্রপাতি — "শীঘ্রই" থেকে আসল (মালিক, ১৭ ডিসেম্বর ২০২৬)। চুলা, ফ্রিজ, ওভেন, কফি মেশিন: কোথায়, কবে সার্ভিস, পরেরটা কবে।
 * ⓘ সার্ভিস কাছে এলে (সেটিংসের দিন) তালিকার উপরে আর রঙে। "আজ সার্ভিস হলো" এক চাপে।
 * ⛔ যন্ত্রের দাম/অবচয় এখানে নয় — ওটা স্থায়ী সম্পদের খাতায়; এখানে কেবল রান্নাঘরের চোখে যন্ত্রটা।
 */
class EquipmentController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly SettingsService $settings) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:restaurant.view'),
            new Middleware('can:restaurant.equipment.manage', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        $warn = max(0, (int) $this->settings->get('restaurant.equipment.warn_days', 7));
        $q = trim(PhoneInput::text($request, 'q', ''));
        $branches = RestaurantBranch::reachable();
        // ⭐ ABOS-এর তালিকার ছাঁচ — অবস্থা আর শাখা ধরে গোনা ছাঁকনি ([[Panel::of()]]); অবস্থা না বাছলে আগের মতোই অবসরপ্রাপ্ত বাদ
        //   (`?retired=1` পুরনো লিংকে অবসরপ্রাপ্তও)
        $set = new FilterSet(array_values(array_filter([
            RestaurantLists::choice('status', __('restaurant::screen.status'), (array) __('restaurant::screen.eq_status'), 'status', 'violet'),
            $branches->count() > 1 ? RestaurantLists::choice('branch', __('restaurant::screen.branch'), $branches->mapWithKeys(fn ($b) => [(string) $b->id => $b->name()])->all(), 'branch_id', 'teal', '🏬') : null,
        ])));
        $base = fn () => Equipment::query()->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', '%'.$q.'%')->orWhere('code', 'like', '%'.$q.'%')));
        $query = $base()->with('branch');
        $set->apply($query, $request);
        $picked = $request->query('status');
        $query->when(($picked === null || $picked === '' || $picked === []) && ! $request->boolean('retired'), fn ($w) => $w->where('status', '!=', Equipment::RETIRED));
        $sort = RestaurantLists::sort($query, $request, ['due' => fn ($w) => $w->orderBy('name'), 'name' => fn ($w) => $w->orderBy('name'), 'recent' => fn ($w) => $w->orderByDesc('id')]);
        $all = $query->get();
        // ⓘ "যার সময় আগে" — সার্ভিস কাছে/পেরোনো আর বন্ধ যন্ত্র উপরে (হিসাব মডেলে, তাই PHP-তে সাজানো)
        if ($sort === 'due') {
            $all = $all->sortBy(fn (Equipment $e) => [$e->serviceDueWithin($warn) ? 0 : 1, $e->status === Equipment::DOWN ? 0 : 1, $e->name])->values();
        }
        $per = PerPage::of();
        $items = new LengthAwarePaginator($all->forPage(Paginator::resolveCurrentPage(), $per)->values(), $all->count(), $per, null,
            ['path' => $request->url(), 'query' => $request->query()]);

        return view('restaurant::equipment.index', ['menu' => $this->menu->forUser($request->user()), 'items' => $items, 'warn' => $warn,
            'sort' => $sort, 'filters' => Panel::of($set, $base, $request)]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Equipment(['status' => Equipment::WORKING]));
    }

    public function store(Request $request): RedirectResponse
    {
        Equipment::query()->create([...$this->validated($request), 'created_by' => Actor::userId()]);

        return redirect()->route('restaurant.equipment.index')->with('saved', __('restaurant::message.saved'));
    }

    public function edit(Request $request, Equipment $equipment): View
    {
        return $this->form($request, $equipment);
    }

    public function update(Request $request, Equipment $equipment): RedirectResponse
    {
        $equipment->update($this->validated($request));

        return redirect()->route('restaurant.equipment.index')->with('saved', __('restaurant::message.saved'));
    }

    public function serviced(Equipment $equipment): RedirectResponse
    {
        $equipment->update(['last_serviced_on' => CarbonImmutable::today(), 'status' => $equipment->status === Equipment::DOWN ? Equipment::WORKING : $equipment->status]);

        return back()->with('saved', __('restaurant::message.serviced', ['name' => $equipment->name]));
    }

    private function form(Request $request, Equipment $equipment): View
    {
        return view('restaurant::equipment.form', [
            'menu' => $this->menu->forUser($request->user()),
            'item' => $equipment,
            'branches' => Branch::query()->get()->mapWithKeys(fn (Branch $b) => [$b->id => $b->name()])->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'code' => ['nullable', 'string', 'max:40'],
            'location' => ['nullable', 'string', 'max:120'],
            'branch_id' => ['nullable', 'integer', Rule::in(Branch::query()->pluck('id')->all())],
            'bought_on' => ['nullable', 'date', 'before_or_equal:today'],
            'service_every_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'last_serviced_on' => ['nullable', 'date', 'before_or_equal:today'],
            'status' => ['required', Rule::in(Equipment::STATUSES)],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
    }
}
