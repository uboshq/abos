<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\SalesRoute;
use App\Modules\SalesIntel\Models\TeamMember;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * রুট — কোন ডিস্ট্রিবিউটরের, কোন SR-এর, সপ্তাহের কোন দিন (সেলস ইন্টেলিজেন্স ধাপ ২, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ ডিস্ট্রিবিউটর এই কোম্পানির চালু ডিস্ট্রিবিউটর; SR এই কোম্পানির চালু "sr" পদের মানুষ।
 * ⓘ সপ্তাহের দিন ISO-8601 (1 = সোমবার … 7 = রবিবার); খালি = নির্দিষ্ট দিন নেই।
 */
final class SalesRouteController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:sales_intel.master.view', only: ['index']),
            new Middleware('can:sales_intel.master.manage', only: ['create', 'store', 'edit', 'update']),
        ];
    }

    public function index(Request $request): View
    {
        $list = SalesRoute::query()->with(['distributor', 'sr'])->withCount('outlets')
            ->when(trim(PhoneInput::text($request, 'q')) ?: null, fn ($query, $term) => $query->where(
                fn ($w) => $w->where('code', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%")
            ))
            ->tap(fn ($q) => ListSort::apply($q, $request, ['name_az' => ['name', 'asc'], 'code' => ['code', 'asc'], 'newest' => ['id', 'desc']]));

        $filters = Columns::set([
            Columns::is('distributor', __('sales_intel::field.distributor'), 'distributor_id', $this->distributors()),
            Columns::is('weekday', __('sales_intel::field.weekday'), 'weekday', self::weekdays()),
            Columns::is('active', __('sales_intel::field.status'), 'is_active', ['1' => __('sales_intel::message.active'), '0' => __('sales_intel::message.inactive')]),
        ]);
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at'));
        $filters->apply($list, $request);

        return view('sales_intel::route.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'routes' => $list->paginate(PerPage::of())->withQueryString(),
            'q' => $request->query('q'),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new SalesRoute(['is_active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        $route = new SalesRoute;
        $route->fill($this->validated($request, null))->save();

        return redirect()->route('sales_intel.routes.index')->with('saved', __('sales_intel::message.saved', ['name' => $route->name]));
    }

    public function edit(Request $request, SalesRoute $salesRoute): View
    {
        return $this->form($request, $salesRoute);
    }

    public function update(Request $request, SalesRoute $salesRoute): RedirectResponse
    {
        $salesRoute->fill($this->validated($request, $salesRoute))->save();

        return redirect()->route('sales_intel.routes.index')->with('saved', __('sales_intel::message.saved', ['name' => $salesRoute->name]));
    }

    /** @return array<int, string> ISO দিন → নাম */
    public static function weekdays(): array
    {
        $out = [];
        foreach (range(1, 7) as $d) {
            $out[$d] = (string) __('sales_intel::message.weekday.'.$d);
        }

        return $out;
    }

    private function form(Request $request, SalesRoute $route): View
    {
        return view('sales_intel::route.form', [
            'menu' => $this->menu->forUser($request->user()),
            'salesRoute' => $route,
            'distributors' => $this->distributors(onlyActive: true),
            'srs' => TeamMember::query()->where('position', 'sr')->where('is_active', true)->orderBy('name')->get()
                ->mapWithKeys(fn (TeamMember $m) => [$m->id => $m->code.' · '.$m->name])->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?SalesRoute $route): array
    {
        $company = CompanyContext::id();

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('si_routes', 'code')->where('company_id', $company)->ignore($route?->id)],
            'name' => ['required', 'string', 'max:255'],
            'distributor_id' => ['required', 'integer', Rule::exists('si_distributors', 'id')->where('company_id', $company)->where('is_active', true)->whereNull('deleted_at')],
            'sr_member_id' => ['nullable', 'integer', Rule::exists('si_team_members', 'id')->where('company_id', $company)->where('position', 'sr')->where('is_active', true)->whereNull('deleted_at')],
            'weekday' => ['nullable', 'integer', 'between:1,7'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    /** @return array<int|string, string> */
    private function distributors(bool $onlyActive = false): array
    {
        return Distributor::query()->when($onlyActive, fn ($q) => $q->where('is_active', true))->orderBy('code')->get()
            ->mapWithKeys(fn (Distributor $d) => [$d->id => $d->code.' · '.$d->name])->all();
    }
}
