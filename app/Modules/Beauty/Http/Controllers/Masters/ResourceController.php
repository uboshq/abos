<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Masters;

use App\Core\Engines\Duplication\DuplicationEngine;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Beauty\Models\Resource;
use App\Modules\Beauty\Models\ResourceType;
use App\Modules\Beauty\Support\Lists\ResourceListFilters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ বিউটি B1 — চেয়ার/রুম/যন্ত্র (abos-64): শাখার প্রতিটা চেয়ার, রুম, যন্ত্র; ধরন (kind) আর কয়জন একসাথে; মেরামতে থাকলে কবে পর্যন্ত।
 *
 * ⓘ সেবার "রুম/যন্ত্রের দরকার" ধরন ধরে চায় ([[ServiceNeed]]); বুকিং ইঞ্জিন সেই শাখার ওই ধরনের খালি জিনিস খোঁজে।
 * ⓘ একই নাম দুই শাখায় চলে ("চেয়ার ১") — নকল-পাহারা কেবল সেই শাখার ভেতরে মেলায়।
 */
final class ResourceController extends Controller
{
    public const KINDS = ['chair', 'room', 'equipment'];

    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        $list = Resource::query()->when($q !== '', fn ($w) => $w->where('name', 'like', '%'.$q.'%'))
            ->tap(fn ($w) => ListSort::apply($w, $request, ResourceListFilters::SORTS));
        // ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026) — ছাঁকনি নিজের শ্রেণিতে ([[ResourceListFilters]]); পুরনো `?branch=` এখনো খাটে
        $filters = ResourceListFilters::set();
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at'));
        $filters->apply($list, $request);
        $rows = $list->paginate(PerPage::of())->withQueryString();

        return view('beauty::masters.resource.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'q' => $q,
            'types' => ResourceType::query()->orderBy('kind')->orderBy('name')->get(),
            'branches' => Branch::query()->get()->keyBy('id'),
        ]);
    }

    /** ⭐ চালু/বন্ধ — তালিকার সারির ⋮ মেনু থেকে (মালিকের আদেশ, 19 ডিসেম্বর 2026); বদল ইতিহাসে থাকে (IsAudited) */
    public function toggle(Resource $resource): RedirectResponse
    {
        $resource->forceFill(['active' => ! $resource->active])->save();

        return back()->with('status', __($resource->active ? 'beauty::list.action.activated' : 'beauty::list.action.deactivated', ['name' => $resource->name]));
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Resource(['capacity' => 1, 'active' => true, 'branch_id' => CompanyContext::branchId()]));
    }

    public function store(Request $request): RedirectResponse
    {
        Resource::query()->create($this->validated($request, null));

        return redirect()->route('beauty.resource.index')->with('status', __('beauty::master.saved'));
    }

    public function edit(Request $request, Resource $resource): View
    {
        return $this->form($request, $resource);
    }

    public function update(Request $request, Resource $resource): RedirectResponse
    {
        $data = $this->validated($request, $resource);
        DB::transaction(function () use ($resource, $data): void {
            Resource::query()->whereKey($resource->id)->lockForUpdate()->first();
            $resource->update($data);
        });

        return redirect()->route('beauty.resource.index')->with('status', __('beauty::master.saved'));
    }

    public function storeType(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(self::KINDS)],
            'allow_duplicate' => ['nullable', 'boolean'],
        ]);
        app(DuplicationEngine::class)->check(ResourceType::class, $data);
        ResourceType::query()->create($data);

        return redirect()->route('beauty.resource.index')->with('status', __('beauty::master.saved'));
    }

    private function form(Request $request, Resource $resource): View
    {
        return view('beauty::masters.resource.form', [
            'menu' => $this->menu->forUser($request->user()),
            'resource' => $resource,
            'types' => ResourceType::query()->orderBy('kind')->orderBy('name')->get(),
            'branches' => Branch::query()->get(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Resource $resource): array
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', ServiceController::mine(Branch::class)],
            'type_id' => ['required', 'integer', ServiceController::mine(ResourceType::class)],
            'name' => ['required', 'string', 'max:120'],
            'capacity' => ['required', 'integer', 'between:1,50'],
            'out_of_service_until' => ['nullable', 'date'],
            'active' => ['nullable', 'boolean'],
            'allow_duplicate' => ['nullable', 'boolean'],
        ]);
        $branch = (int) $data['branch_id'];
        app(DuplicationEngine::class)->check(Resource::class, $data, $resource?->id, fn ($q) => $q->where('branch_id', $branch));

        return [...$data, 'active' => $request->boolean('active')];
    }
}
