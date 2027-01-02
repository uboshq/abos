<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Backbar;

use App\Core\ListFilter\Standard;
use App\Core\Services\DataScope;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\UserDataScope;
use App\Modules\Beauty\Backbar\BeautyBackbarStore;
use App\Modules\Beauty\Models\ServiceRecipe;
use App\Modules\Beauty\Support\BranchWall;
use App\Modules\Beauty\Support\OtherModules;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Inventory\Services\StockTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ বিউটি — ব্যাকবারে মাল তোলা (মালিকের চূড়ান্ত পরিকল্পনা §13-66; CO ১৯ ডিসেম্বর ২০২৬):
 *   সেবার রেসিপির প্রতিটা মাল — শাখার প্রধান গুদামে কত, ব্যাকবারে কত, কম পড়ছে কিনা; সংখ্যা লিখলে প্রধান থেকে ব্যাকবারে
 *   Inventory-র নিজের স্থানান্তর (খসড়া) বসে, রওনা আর বুঝে নেওয়া Inventory-র পাতায় তার নিজের চাবিতে।
 * ⓘ Inventory-র কোড কেবল ডাকা হয় ([[StockTransferService::create()]], [[StockService::floorQty()]]) — বদলানো নয়;
 *   Inventory বন্ধ থাকলে পাতা নেই।
 */
final class BackbarRestockController extends Controller
{
    public const KEY = 'beauty.backbar.restock';

    public function __construct(private readonly MenuBuilder $menu, private readonly DataScope $scope) {}

    public function index(Request $request, StockService $stock): View
    {
        abort_unless(OtherModules::on('inventory'), 404);
        $branches = $this->branches($request);
        $data = $request->validate(['branch' => ['nullable', 'integer', Rule::in(array_keys($branches))]]);
        $here = (int) CompanyContext::branchId();
        $branch = (int) ($data['branch'] ?? (isset($branches[$here]) ? $here : array_key_first($branches)));
        [$main, $backbar] = $this->pair($branch);

        $need = ServiceRecipe::query()->selectRaw('product_id, MAX(qty) as per_service')->groupBy('product_id')->pluck('per_service', 'product_id');
        $products = Product::query()->whereIn('id', $need->keys()->all() ?: [0])
            ->tap(Standard::on(dates: 'created_at', find: ['code', 'name_en', 'name_bn']));
        $sort = \App\Modules\Beauty\Support\BeautyLists::sort($products, $request, ['name' => fn ($q) => $q->orderBy('name_en'), 'recent' => fn ($q) => $q->orderByDesc('id')]);
        $rows = $products->paginate(PerPage::of())->withQueryString();
        $rows->getCollection()->transform(function (Product $p) use ($stock, $main, $backbar, $need) {
            $p->setAttribute('main_qty', $main ? $stock->floorQty($p, $main) : '0');
            $p->setAttribute('backbar_qty', $backbar ? $stock->floorQty($p, $backbar) : '0');
            $p->setAttribute('per_service', (string) ($need[$p->id] ?? '0'));
            $p->setAttribute('short', bccomp((string) $p->getAttribute('backbar_qty'), (string) $p->getAttribute('per_service'), 4) < 0);

            return $p;
        });

        return view('beauty::backbar.restock', [
            'menu' => $this->menu->forUser($request->user()),
            'branches' => $branches, 'branch' => $branch, 'main' => $main, 'backbar' => $backbar, 'rows' => $rows, 'sort' => $sort,
            'filters' => \App\Modules\Beauty\Support\BeautyListFilters::backbar($request, $branches, $branch),
        ]);
    }

    public function store(Request $request, StockTransferService $transfers): RedirectResponse
    {
        abort_unless(OtherModules::on('inventory'), 404);
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'qty' => ['required', 'array'],
            'qty.*' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        ]);
        $branch = (int) $data['branch_id'];
        BranchWall::guard($request->user(), $branch);
        [$main, $backbar] = $this->pair($branch);
        abort_if($main === null || $backbar === null, 404);

        $recipe = ServiceRecipe::query()->distinct()->pluck('product_id')->map(fn ($v) => (int) $v)->all();
        $lines = [];
        foreach ((array) $data['qty'] as $productId => $qty) {
            if ($qty === null || $qty === '' || bccomp((string) $qty, '0', 4) <= 0) {
                continue;
            }
            abort_unless(in_array((int) $productId, $recipe, true), 404);
            $lines[] = ['product_id' => (int) $productId, 'qty' => (string) $qty];
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['qty' => __('beauty::backbar.nothing')]);
        }
        $transfer = $transfers->create(['from_warehouse_id' => $main->id, 'to_warehouse_id' => $backbar->id, 'branch_id' => $branch,
            'narration' => __('beauty::backbar.narration')], $lines);

        return redirect()->route('inventory.transfer.show', $transfer)->with('saved', __('beauty::backbar.created'));
    }

    /** @return array{0: ?Warehouse, 1: ?Warehouse} শাখার প্রধান গুদাম (ব্যাকবার বাদে) আর ব্যাকবারের গুদাম */
    private function pair(int $branchId): array
    {
        $base = fn () => Warehouse::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereNull('deleted_at');
        $backbarId = BeautyBackbarStore::backbarWarehouseId($branchId);
        $backbar = $backbarId === null ? null : $base()->whereKey($backbarId)->first();
        $main = $base()->where('branch_id', $branchId)->when($backbar, fn ($q) => $q->whereKeyNot($backbar->id))
            ->orderByDesc('is_default')->orderBy('id')->first();

        return [$main, $backbar];
    }

    /** @return array<int, string> নাগালের শাখা — না থাকলে 404 */
    private function branches(Request $request): array
    {
        $reach = $this->scope->idsFor($request->user(), UserDataScope::BRANCH);
        $options = Branch::query()->where('company_id', CompanyContext::id())
            ->when($reach !== null, fn ($q) => $q->whereIn('id', $reach))->orderBy('name_en')->get();
        abort_if($options->isEmpty(), 404);

        return $options->mapWithKeys(fn ($b) => [(int) $b->id => $b->name()])->all();
    }
}
