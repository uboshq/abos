<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Catalog\CatalogBrand;
use App\Core\Platform\Catalog\CatalogCategory;
use App\Core\Platform\Catalog\CatalogGroup;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Support\PhoneInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ রেডিমেড ক্যাটালগের দল, শ্রেণি/উপ-শ্রেণি আর ব্র্যান্ড — যোগ আর সম্পাদনা এক পাতায় (মালিক, ১৬ ডিসেম্বর ২০২৬:
 *   "ব্র্যান্ড, ক্যাটাগরি, সাব ক্যাটাগরি … এডিট"; "কয়েকটা গ্রুপে ভাগ … মোবাইল দোকানের জন্য মোবাইলের ক্যাটালগ")।
 * ⛔ মোছা নেই — মডেল ঝুলে থাকা শ্রেণি/ব্র্যান্ড মুছলে দোকানের পণ্যের ঠিকানা হারাত; নাম বদলানো যায়।
 */
class PlatformCatalogSetupController extends PlatformController
{
    public function index(Request $request): View
    {
        $this->authorizePlatform('view');
        $tab = in_array($request->query('tab'), ['groups', 'categories', 'brands'], true) ? $request->query('tab') : 'categories';
        $term = self::term($request);

        $groups = CatalogGroup::query()->withCount('categories')->orderBy('sort')->orderBy('name_en')->get();
        $categories = CatalogCategory::query()->with(['group', 'parent'])->withCount('models')
            ->when($term && $tab === 'categories', fn ($q) => $q->where(fn ($w) => $w->where('name_en', 'like', "%{$term}%")->orWhere('name_bn', 'like', "%{$term}%")))
            ->when($tab === 'categories' && ctype_digit(PhoneInput::text($request, 'group')), fn ($q) => $q->where('group_id', (int) $request->query('group')))
            ->orderBy('group_id')->orderBy('sort')->orderBy('name_en')->get();
        $brands = CatalogBrand::query()->withCount('models')
            ->when($term && $tab === 'brands', fn ($q) => $q->where('name', 'like', "%{$term}%"))
            ->orderBy('name')->get();

        return $this->page('catalog-setup', [
            'tab' => $tab, 'groups' => $groups, 'categories' => $categories, 'brands' => $brands,
            'parents' => CatalogCategory::query()->whereNull('parent_id')->orderBy('name_en')->get(),
        ]);
    }

    public function groupSave(Request $request, ?int $group = null): RedirectResponse
    {
        $this->authorizePlatform('catalog');
        $row = $group ? CatalogGroup::query()->findOrFail($group) : new CatalogGroup;
        $data = $request->validate([
            'key' => ['required', 'string', 'max:32', 'alpha_dash', Rule::unique('platform_catalog_groups', 'key')->ignore($row->id)],
            'name_en' => ['required', 'string', 'max:80'],
            'name_bn' => ['nullable', 'string', 'max:80'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);
        $row->fill($data + ['sort' => 0])->save();
        PlatformEvent::write($request->user(), null, 'catalog', 'group', null, $row->key.' · '.$row->name_en);

        return redirect()->route('platform.catalog.setup', ['tab' => 'groups'])->with('saved', __('platform.cs.saved'));
    }

    public function categorySave(Request $request, ?int $category = null): RedirectResponse
    {
        $this->authorizePlatform('catalog');
        $row = $category ? CatalogCategory::query()->findOrFail($category) : new CatalogCategory;
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:80', Rule::unique('platform_catalog_categories', 'name_en')->ignore($row->id)],
            'name_bn' => ['nullable', 'string', 'max:80'],
            'group_id' => ['required', 'integer', 'exists:platform_catalog_groups,id'],
            'parent_id' => ['nullable', 'integer', 'exists:platform_catalog_categories,id', Rule::notIn(array_filter([$row->id]))],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);
        // ⓘ এক ধাপের উপ-শ্রেণি — মূল শ্রেণির নিচে আরেক স্তর নয়
        if (! empty($data['parent_id']) && CatalogCategory::query()->whereKey($data['parent_id'])->whereNotNull('parent_id')->exists()) {
            return back()->withErrors(['parent_id' => __('platform.cs.one_level')])->withInput();
        }
        $row->fill($data + ['sort' => $row->sort ?? 0])->save();
        PlatformEvent::write($request->user(), null, 'catalog', 'category', null, $row->name_en);

        return redirect()->route('platform.catalog.setup', ['tab' => 'categories'])->with('saved', __('platform.cs.saved'));
    }

    public function brandSave(Request $request, ?int $brand = null): RedirectResponse
    {
        $this->authorizePlatform('catalog');
        $row = $brand ? CatalogBrand::query()->findOrFail($brand) : new CatalogBrand;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('platform_catalog_brands', 'name')->ignore($row->id)],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);
        $row->fill($data + ['sort' => $row->sort ?? 0])->save();
        PlatformEvent::write($request->user(), null, 'catalog', 'brand', null, $row->name);

        return redirect()->route('platform.catalog.setup', ['tab' => 'brands'])->with('saved', __('platform.cs.saved'));
    }
}
