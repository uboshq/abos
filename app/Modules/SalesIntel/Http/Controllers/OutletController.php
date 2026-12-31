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
use App\Modules\SalesIntel\Models\Outlet;
use App\Modules\SalesIntel\Models\SalesRoute;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\View\View;

/**
 * দোকান (আউটলেট) — সেলস ইন্টেলিজেন্স ধাপ ২ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ রুট দিলে সেটা এই দোকানের ডিস্ট্রিবিউটরেরই রুট — অন্যের রুটে দোকান বসে না ([[validated()]])।
 */
final class OutletController implements HasMiddleware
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
        $list = Outlet::query()->with(['distributor', 'route'])
            ->when(trim(PhoneInput::text($request, 'q')) ?: null, fn ($query, $term) => $query->where(
                fn ($w) => $w->where('code', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%")
                    ->orWhere('keeper_name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")
            ))
            ->tap(fn ($q) => ListSort::apply($q, $request, ['name_az' => ['name', 'asc'], 'code' => ['code', 'asc'], 'newest' => ['id', 'desc']]));

        $filters = Columns::set([
            Columns::is('distributor', __('sales_intel::field.distributor'), 'distributor_id', $this->distributors()),
            Columns::is('route', __('sales_intel::field.route'), 'route_id', SalesRoute::query()->orderBy('code')->get()->mapWithKeys(fn (SalesRoute $r) => [$r->id => $r->code.' · '.$r->name])->all()),
            Columns::is('kind', __('sales_intel::field.kind'), 'kind', self::kinds()),
            Columns::is('active', __('sales_intel::field.status'), 'is_active', ['1' => __('sales_intel::message.active'), '0' => __('sales_intel::message.inactive')]),
        ]);
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at'));
        $filters->apply($list, $request);

        return view('sales_intel::outlet.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'outlets' => $list->paginate(PerPage::of())->withQueryString(),
            'q' => $request->query('q'),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Outlet(['is_active' => true, 'kind' => 'grocery']));
    }

    public function store(Request $request): RedirectResponse
    {
        $outlet = new Outlet;
        $outlet->fill($this->validated($request, null))->save();

        return redirect()->route('sales_intel.outlets.index')->with('saved', __('sales_intel::message.saved', ['name' => $outlet->name]));
    }

    public function edit(Request $request, Outlet $outlet): View
    {
        return $this->form($request, $outlet);
    }

    public function update(Request $request, Outlet $outlet): RedirectResponse
    {
        $outlet->fill($this->validated($request, $outlet))->save();

        return redirect()->route('sales_intel.outlets.index')->with('saved', __('sales_intel::message.saved', ['name' => $outlet->name]));
    }

    /** @return array<string, string> */
    public static function kinds(): array
    {
        $out = [];
        foreach (Outlet::KINDS as $k) {
            $out[$k] = (string) __('sales_intel::message.kind.'.$k);
        }

        return $out;
    }

    private function form(Request $request, Outlet $outlet): View
    {
        return view('sales_intel::outlet.form', [
            'menu' => $this->menu->forUser($request->user()),
            'outlet' => $outlet,
            'distributors' => $this->distributors(onlyActive: true),
            'routes' => SalesRoute::query()->where('is_active', true)->with('distributor')->orderBy('code')->get()
                ->mapWithKeys(fn (SalesRoute $r) => [$r->id => $r->code.' · '.$r->name.' ('.($r->distributor?->code ?? '—').')'])->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Outlet $outlet): array
    {
        $company = CompanyContext::id();

        $validator = validator($request->all(), [
            'code' => ['required', 'string', 'max:20', Rule::unique('si_outlets', 'code')->where('company_id', $company)->ignore($outlet?->id)],
            'name' => ['required', 'string', 'max:255'],
            'keeper_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'kind' => ['required', Rule::in(Outlet::KINDS)],
            'address' => ['nullable', 'string', 'max:1000'],
            'distributor_id' => ['required', 'integer', Rule::exists('si_distributors', 'id')->where('company_id', $company)->where('is_active', true)->whereNull('deleted_at')],
            'route_id' => ['nullable', 'integer', Rule::exists('si_routes', 'id')->where('company_id', $company)->whereNull('deleted_at')],
            'route_sequence' => ['nullable', 'integer', 'between:1,999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        // ⛔ অন্য ডিস্ট্রিবিউটরের রুটে দোকান নয়
        $validator->after(function (Validator $v) use ($request): void {
            $routeId = $request->integer('route_id');
            if ($routeId > 0 && ! $v->errors()->has('route_id')
                && (int) SalesRoute::query()->whereKey($routeId)->value('distributor_id') !== $request->integer('distributor_id')) {
                $v->errors()->add('route_id', (string) __('sales_intel::message.route_of_another_distributor'));
            }
        });

        $data = $validator->validate();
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
