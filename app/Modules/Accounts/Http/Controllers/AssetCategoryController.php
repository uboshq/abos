<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\AssetCategory;
use App\Modules\Accounts\Models\FixedAsset;
use App\Modules\Accounts\Services\AssetCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ সম্পদের শ্রেণি — তালিকা, নতুন, বদল (স্থায়ী সম্পদ ধাপ ১, মালিক, ১০ অক্টোবর ২০২৬)।
 *
 * ⓘ শ্রেণি বানানো হিসাবের নীতি — তাই `accounts.asset.manage`। খাতের ধরন মেলানো [[AssetCategoryService]]-এ, এখানে নয়।
 */
class AssetCategoryController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly AssetCategoryService $categories,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:accounts.asset.manage')];
    }

    public function index(Request $request): View
    {
        // ⭐ সব তালিকার একই ছাঁকনি আর কাজের খোঁজা (মালিকের অডিট, ২৫ নভেম্বর ২০২৬; [[Columns]])
        $base = fn () => AssetCategory::query()
            ->when(trim(PhoneInput::text($request, 'q')) ?: null, fn ($q, $term) => $q->where(
                fn ($w) => $w->where('code', 'like', "%{$term}%")->orWhere('name_en', 'like', "%{$term}%")->orWhere('name_bn', 'like', "%{$term}%")));
        $filters = Columns::set([
            Columns::is('method', __('accounts::asset.method'), 'method', AssetCategory::query()->distinct()->pluck('method')->filter()
                ->mapWithKeys(fn ($m) => [$m => __('accounts::asset.'.$m)])->all()),
            Columns::is('active', __('accounts::field.state'), 'is_active', ['1' => __('core.state.active'), '0' => __('core.state.inactive')]),
        ]);
        $query = $base();
        $filters = $filters->plus(Standard::facets($base(), dates: 'created_at', by: 'created_by'));
        $filters->apply($query, $request);

        return view('accounts::asset.category.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, $base, $request),
            'categories' => $query
                ->with(['assetAccount', 'expenseAccount'])
                ->withCount('assets')
                // ⭐ পুরো বারের সাজানো ([[ListSort]], ২৭ নভেম্বর ২০২৬) — প্রথমটা আগের ক্রম
                ->tap(fn ($q) => ListSort::apply($q, $request, ['code' => ['code', 'asc'], 'name_az' => ['name_en', 'asc'], 'name_za' => ['name_en', 'desc'], 'newest' => ['id', 'desc']]))
                ->paginate(PerPage::of())->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new AssetCategory(['method' => FixedAsset::STRAIGHT_LINE, 'residual_percent' => 0, 'is_active' => true]));
    }

    public function edit(Request $request, AssetCategory $category): View
    {
        return $this->form($request, $category);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->categories->create($this->validated($request));

        return redirect()->route('accounts.asset.category.index')->with('status', __('accounts::asset.category_saved'));
    }

    public function update(Request $request, AssetCategory $category): RedirectResponse
    {
        $this->categories->update($category, $this->validated($request));

        return redirect()->route('accounts.asset.category.index')->with('status', __('accounts::asset.category_saved'));
    }

    private function form(Request $request, AssetCategory $category): View
    {
        return view('accounts::asset.category.form', [
            'menu' => $this->menu->forUser($request->user()),
            'category' => $category,
            'accounts' => $this->accountsByType(),
        ]);
    }

    /** @return array<string, Collection<int, Account>> ধরন → পোস্টযোগ্য সক্রিয় খাত */
    private function accountsByType(): array
    {
        $all = Account::query()->postable()->active()->whereNull('money_kind')->orderBy('code')->get();

        return [
            Account::ASSET => $all->where('type', Account::ASSET)->values(),
            Account::EXPENSE => $all->where('type', Account::EXPENSE)->values(),
            Account::INCOME => $all->where('type', Account::INCOME)->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name_en' => ['required', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'asset_account_id' => ['required', 'integer'],
            'accumulated_account_id' => ['required', 'integer'],
            'expense_account_id' => ['required', 'integer'],
            'gain_account_id' => ['nullable', 'integer'],
            'loss_account_id' => ['nullable', 'integer'],
            'impairment_account_id' => ['nullable', 'integer'],
            'method' => ['required', Rule::in(FixedAsset::METHODS)],
            'life_months' => ['nullable', 'integer', 'min:1', 'max:1200'],
            'rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'residual_percent' => ['nullable', 'numeric', 'min:0', 'max:99.99'],
            'capitalisation_threshold' => ['nullable', 'numeric', 'min:0'],
            'tax_method' => ['nullable', 'string', 'max:16'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'], // ⛔ করের হার শতাংশ — মাইনাস বা ১০০-র বেশি নয় (চূড়ান্ত নিরীক্ষা, ২৪ ডিসেম্বর ২০২৬)
            'is_active' => ['nullable', 'boolean'],
        ]) + ['gain_account_id' => null, 'loss_account_id' => null, 'impairment_account_id' => null]
            // ⓘ টিক তুলে নিলে ঘরটা আসেই না — তাই হাতে, নইলে বন্ধ করা শ্রেণি কখনো বন্ধ হত না
            + ['is_active' => $request->boolean('is_active')];
    }
}
