<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Catalog\CatalogBrand;
use App\Core\Platform\Catalog\CatalogCategory;
use App\Core\Platform\Catalog\CatalogColour;
use App\Core\Platform\Catalog\CatalogDesk;
use App\Core\Platform\Catalog\CatalogModel;
use App\Core\Platform\Catalog\CatalogVersion;
use App\Core\Support\PerPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ প্ল্যাটফর্ম › রেডিমেড ক্যাটালগ — মালিক, ১৩ ডিসেম্বর ২০২৬ (নমুনা পর্দা ৫ ওকে)।
 *
 * ⓘ দেখা সবার (`platform.view`), রাখা ও প্রকাশ মালিক/সাপোর্টের (`platform.catalog`)। ⓘ "দোকানে" = কয়টা কোম্পানি এই মডেলের কোনো
 *   সংস্করণ এনেছে — পণ্যের টেবিল সরাসরি গোনা (কোম্পানির ছাঁকনি ছাড়া, কারণ প্রশ্নটাই সব কোম্পানি জুড়ে)।
 */
final class PlatformCatalogController extends PlatformController
{
    public function __construct(private readonly CatalogDesk $desk) {}

    public function index(Request $request): View
    {
        $this->authorizePlatform('view');

        $data = $request->validate([
            'status' => ['nullable', Rule::in([CatalogModel::DRAFT, CatalogModel::PUBLISHED])],
            'brand' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:80'],
        ]);
        $q = trim((string) ($data['q'] ?? ''));

        $models = CatalogModel::query()->with(['brand', 'category', 'versions.colours'])
            ->when(($data['status'] ?? null) !== null, fn ($w) => $w->where('status', $data['status']))
            ->when(($data['brand'] ?? null) !== null, fn ($w) => $w->where('brand_id', (int) $data['brand']))
            ->when($q !== '', fn ($w) => $w->where('name', 'like', '%'.addcslashes($q, '%_\\').'%'))
            ->orderByRaw("status = 'draft' desc")->orderBy('brand_id')->orderBy('name')
            ->paginate(PerPage::of())->withQueryString();

        $shops = $this->shopsPerModel($models->getCollection()->pluck('id')->all());

        return $this->page('catalog', [
            'models' => $models,
            'shops' => $shops,
            'brandList' => CatalogBrand::query()->orderBy('sort')->orderBy('name')->get(),
            'stats' => [
                'brands' => CatalogBrand::query()->count(),
                'models' => CatalogModel::query()->count(),
                'items' => $this->saleItems(),
                'drafts' => CatalogModel::query()->where('status', CatalogModel::DRAFT)->count(),
                'shops' => (int) DB::table('inv_products')->whereNotNull('catalog_version_id')->distinct()->count('company_id'),
            ],
            'filters' => ['status' => $data['status'] ?? null, 'brand' => $data['brand'] ?? null, 'q' => $q],
        ]);
    }

    public function create(): View
    {
        $this->authorizePlatform('catalog');

        return $this->form(null);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizePlatform('catalog');

        $model = $this->desk->save(null, $this->validated($request), $request->user());

        return redirect()->route('platform.catalog.edit', $model)->with('saved', __('platform.catalog_saved'));
    }

    public function edit(CatalogModel $catalogModel): View
    {
        $this->authorizePlatform('view');

        return $this->form($catalogModel->load(['brand', 'category', 'versions.colours']));
    }

    public function update(Request $request, CatalogModel $catalogModel): RedirectResponse
    {
        $this->authorizePlatform('catalog');

        $this->desk->save($catalogModel, $this->validated($request), $request->user());

        return back()->with('saved', __('platform.catalog_saved'));
    }

    public function publish(Request $request, CatalogModel $catalogModel): RedirectResponse
    {
        $this->authorizePlatform('catalog');

        $this->desk->publish($catalogModel, $request->user());

        return back()->with('saved', __('platform.catalog_published_ok'));
    }

    private function form(?CatalogModel $model): View
    {
        return $this->page('catalog-form', [
            'model' => $model,
            'versionsText' => $model === null ? '' : $this->desk->versionsText($model),
            'categoryList' => CatalogCategory::query()->orderBy('sort')->get(),
            'brandNames' => CatalogBrand::query()->orderBy('name')->pluck('name'),
        ]);
    }

    /** @return array{brand: string, category_id: int, name: string, track_serial: bool, versions: string|null} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'brand' => ['required', 'string', 'max:80'],
            'category_id' => ['required', 'integer', Rule::exists('platform_catalog_categories', 'id')],
            'name' => ['required', 'string', 'max:120'],
            'track_serial' => ['nullable', 'boolean'],
            'versions' => ['nullable', 'string', 'max:4000'],
        ]);

        return [
            'brand' => (string) $data['brand'],
            'category_id' => (int) $data['category_id'],
            'name' => (string) $data['name'],
            'track_serial' => (bool) ($data['track_serial'] ?? false),
            'versions' => $data['versions'] ?? null,
        ];
    }

    /**
     * @param  list<int>  $modelIds
     * @return array<int, int>
     */
    private function shopsPerModel(array $modelIds): array
    {
        if ($modelIds === []) {
            return [];
        }

        return DB::table('inv_products')
            ->join('platform_catalog_versions', 'platform_catalog_versions.id', '=', 'inv_products.catalog_version_id')
            ->whereIn('platform_catalog_versions.model_id', $modelIds)
            ->groupBy('platform_catalog_versions.model_id')
            ->selectRaw('platform_catalog_versions.model_id as model_id, COUNT(DISTINCT inv_products.company_id) as shops')
            ->pluck('shops', 'model_id')->map(fn ($n) => (int) $n)->all();
    }

    /** সংস্করণ × রং — রং না থাকা সংস্করণ একটা পণ্য */
    private function saleItems(): int
    {
        $colours = CatalogColour::query()->count();
        $bare = CatalogVersion::query()->whereDoesntHave('colours')->count();

        return $colours + $bare;
    }
}
