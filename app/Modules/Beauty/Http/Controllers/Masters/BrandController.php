<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Masters;

use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Http\Middleware\OpensTheBrandDoor;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Support\Lists\BrandListFilters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The salon's brands - the name and web address (/book/{slug}) its online booking pages, app and Book Now links open under.
 *
 * Found on the demo walk (19 Dec 2026): a brand could be picked on a branch and every online page read one, but no screen made
 *   one - so no salon could ever open its booking page. The address is checked against the same rule the public door uses
 *   ([[OpensTheBrandDoor::SLUG]]) and is unique across all companies (the public address has no company in it).
 */
final class BrandController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        $list = Brand::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name_en', 'like', '%'.$q.'%')->orWhere('name_bn', 'like', '%'.$q.'%')
                ->orWhere('booking_slug', 'like', '%'.$q.'%')))
            ->tap(fn ($w) => ListSort::apply($w, $request, BrandListFilters::SORTS));
        $filters = BrandListFilters::set();
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at'));
        $filters->apply($list, $request);
        $rows = $list->paginate(PerPage::of())->withQueryString();

        return view('beauty::masters.brand.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'q' => $q,
            'branchCount' => BranchProfile::query()->whereIn('brand_id', $rows->pluck('id'))
                ->selectRaw('brand_id, count(*) as n')->groupBy('brand_id')->pluck('n', 'brand_id'),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Brand(['active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        Brand::query()->create($this->validated($request, null));

        return redirect()->route('beauty.brand.index')->with('status', __('beauty::master.saved'));
    }

    public function edit(Request $request, Brand $brand): View
    {
        return $this->form($request, $brand);
    }

    public function update(Request $request, Brand $brand): RedirectResponse
    {
        $data = $this->validated($request, $brand);
        DB::transaction(function () use ($brand, $data): void {
            Brand::query()->whereKey($brand->id)->lockForUpdate()->first();
            $brand->update($data);
        });

        return redirect()->route('beauty.brand.index')->with('status', __('beauty::master.saved'));
    }

    /** On/off from the row menu - an off brand's pages answer 404 at once ([[OpensTheBrandDoor]]); the change is in the history (IsAudited). */
    public function toggle(Brand $brand): RedirectResponse
    {
        $brand->forceFill(['active' => ! $brand->active])->save();

        return back()->with('status', __($brand->active ? 'beauty::list.action.activated' : 'beauty::list.action.deactivated', ['name' => $brand->name_en]));
    }

    private function form(Request $request, Brand $brand): View
    {
        return view('beauty::masters.brand.form', [
            'menu' => $this->menu->forUser($request->user()),
            'brand' => $brand,
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Brand $brand): array
    {
        $request->merge(['booking_slug' => strtolower(trim(PhoneInput::posted($request, 'booking_slug')))]);
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'booking_slug' => ['required', 'string', 'max:80', 'regex:'.OpensTheBrandDoor::SLUG,
                Rule::unique('bw_brands', 'booking_slug')->ignore($brand?->id)],
            'accent' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'active' => ['nullable', 'boolean'],
        ], [
            'booking_slug.regex' => __('beauty::master.brands.slug_rule'),
            'booking_slug.unique' => __('beauty::master.brands.slug_taken'),
            'accent.regex' => __('beauty::master.brands.accent_rule'),
        ]);

        return [...$data, 'active' => $request->boolean('active')];
    }
}
