<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\MasterData\Models\ProductCategory;
use App\Modules\Pos\Catalogue\KindCatalogue;
use App\Modules\Pos\Models\BusinessKind;
use App\Modules\Pos\Models\CategoryKind;
use App\Modules\Pos\Models\KindSetting;
use App\Modules\Pos\Services\PackEngine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * ⭐ ব্যবসার ধরন — ১০৪টা ধরন আর তাদের বিলের ঘর, কোথায় কোনটা চালু: কোম্পানি › শাখা › কাউন্টার
 * (মালিক, ১৭ ডিসেম্বর ২০২৬: "শীঘ্রই লেখা যেগুলো, করে ফেলো"; পরিকল্পনা ৪ ডিসেম্বর ২০২৬, ধাপ ১-এর পর্দা)।
 *
 * ⓘ নিচের স্তর না বদলালে উপরেরটা চলে ([[PackEngine::enabledKinds()]])। তাই এই পাতা কেবল **পার্থক্য** রাখে: উপরের স্তরের সাথে
 *   মিললে এই স্তরের সারি মুছে যায় — পরে কোম্পানিতে বদলালে শাখাও সাথে বদলায়, পুরনো সারি আটকে রাখে না।
 * ⓘ পণ্যের শ্রেণি → ধরন কোম্পানির স্তরে ([[PackEngine::kindOf()]]); শ্রেণির ধরন না থাকলে সাধারণ পণ্য, বাড়তি ঘর নেই।
 */
final class BusinessKindController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly PackEngine $packs) {}

    public static function middleware(): array
    {
        return [new Middleware('can:pos.settings.manage')];
    }

    public function edit(Request $request): View
    {
        $companyId = (int) CompanyContext::id();
        [$branch, $till] = $this->scope($request);

        $here = $this->packs->enabledKinds($companyId, $branch?->id, $till?->id);
        $above = $till !== null ? $this->packs->enabledKinds($companyId, $branch?->id)
            : ($branch !== null ? $this->packs->enabledKinds($companyId) : collect());
        $own = KindSetting::query()->where('branch_id', $branch?->id)->where('cash_till_id', $till?->id)
            ->pluck('enabled', 'business_kind_id');

        $kinds = BusinessKind::query()->visibleTo($companyId)->where('is_active', true)
            ->with(['fields' => fn ($q) => $q->where(fn ($w) => $w->whereNull('company_id')->orWhere('company_id', $companyId))])->orderBy('sort')->get()->groupBy('group_key');

        return view('pos::kinds', [
            'menu' => $this->menu->forUser($request->user()),
            'groups' => collect(KindCatalogue::GROUPS)->map(fn (array $g, string $key) => app()->getLocale() === 'bn' ? $g['bn'] : $g['en']),
            'kinds' => $kinds,
            'on' => $here->keys()->all(),
            'above' => $above->keys()->all(),
            'own' => $own->all(),
            'branches' => Branch::query()->orderBy('name_en')->get(),
            'tills' => $branch !== null ? CashTill::query()->where('branch_id', $branch->id)->orderBy('code')->get() : collect(),
            'branch' => $branch,
            'till' => $till,
            'categories' => $branch === null ? ProductCategory::query()->orderBy('name_en')->get() : collect(),
            'categoryKinds' => CategoryKind::query()->pluck('business_kind_id', 'product_category_id')->all(),
            'allKinds' => $kinds->flatten(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $companyId = (int) CompanyContext::id();
        [$branch, $till] = $this->scope($request);
        $wanted = array_map('intval', (array) $request->input('kinds', []));
        $visible = BusinessKind::query()->visibleTo($companyId)->where('is_active', true)->pluck('id')->all();
        $above = $till !== null ? $this->packs->enabledKinds($companyId, $branch?->id)->keys()->all()
            : ($branch !== null ? $this->packs->enabledKinds($companyId)->keys()->all() : []);

        DB::transaction(function () use ($companyId, $branch, $till, $wanted, $visible, $above, $request): void {
            foreach ($visible as $kindId) {
                $on = in_array($kindId, $wanted, true);
                $key = ['company_id' => $companyId, 'branch_id' => $branch?->id, 'cash_till_id' => $till?->id, 'business_kind_id' => $kindId];

                if ($on === in_array($kindId, $above, true)) {
                    KindSetting::query()->where($key)->get()->each->delete();

                    continue;
                }

                $row = KindSetting::query()->where($key)->first() ?? new KindSetting($key);
                $row->fill(['enabled' => $on, 'updated_by' => $request->user()?->id])->save();
            }

            // ⓘ শ্রেণি → ধরন কেবল কোম্পানির স্তরে
            if ($branch === null) {
                $chosen = (array) $request->input('category_kind', []);
                $categories = ProductCategory::query()->pluck('id')->all();

                foreach ($categories as $categoryId) {
                    $kindId = (int) ($chosen[$categoryId] ?? 0);
                    $row = CategoryKind::query()->where('product_category_id', $categoryId)->first();

                    if ($kindId === 0 || ! in_array($kindId, $visible, true)) {
                        $row?->delete();

                        continue;
                    }

                    ($row ?? new CategoryKind(['company_id' => $companyId, 'product_category_id' => $categoryId]))
                        ->fill(['business_kind_id' => $kindId])->save();
                }
            }
        });

        return redirect()->route('pos.kinds', array_filter(['branch' => $branch?->id, 'till' => $till?->id]))
            ->with('saved', __('pos::kinds.saved'));
    }

    /** @return array{0: ?Branch, 1: ?CashTill} ⓘ কোম্পানির ছাঁকনি পেরিয়ে আসে, অন্য কোম্পানির শাখা/কাউন্টার পাওয়া যায় না */
    private function scope(Request $request): array
    {
        $branch = $request->filled('branch') ? Branch::query()->findOrFail((int) $request->input('branch')) : null;
        $till = $branch !== null && $request->filled('till')
            ? CashTill::query()->where('branch_id', $branch->id)->findOrFail((int) $request->input('till')) : null;

        return [$branch, $till];
    }
}
