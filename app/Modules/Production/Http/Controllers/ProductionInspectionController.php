<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Core\Concerns\SortsLists;
use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\FilterSet;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\QualityInspection;
use App\Modules\Production\Models\ProductionOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ মান যাচাই — তৈরি মালের পরিদর্শন, উৎস উৎপাদন আদেশ (প্রোডাকশন স্যুট, মেনুর সারি; ২২ ডিসেম্বর ২০২৬)।
 * ⓘ কাগজটা মজুদের (QualityInspection), রায়ও সেখানে ([[QualityInspectionService::decide()]]); এই তালিকা কেবল কারখানার
 *   চোখে ছাঁকা — কোন আদেশের মাল আটকে আছে, কোনটার রায় হলো।
 */
class ProductionInspectionController extends Controller
{
    use SortsLists;

    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request): View
    {
        $set = new FilterSet([
            (new ChoiceFacet('status', __('production::field.status'), collect(QualityInspection::RESULTS)->mapWithKeys(fn (string $s) => [$s => [
                'label' => __('inventory::status.qc_'.$s), 'apply' => fn (Builder $q) => $q->where('status', $s),
            ]])->all()))->look('amber', '◉'),
        ]);

        $base = fn () => QualityInspection::query()
            ->where('source_type', ProductionOrder::STOCK_SOURCE)
            ->when(PhoneInput::text($request, 'q') !== '', function (Builder $q) use ($request) {
                $term = '%'.PhoneInput::text($request, 'q').'%';
                $q->where(fn (Builder $w) => $w->where('document_no', 'like', $term)
                    ->orWhereIn('source_id', ProductionOrder::query()->where('document_no', 'like', $term)->select('id')));
            });

        $query = $base()->with('product');
        $set = $set->plus(Standard::facets($base(), dates: 'inspected_on', branch: 'branch_id', of: ['warehouse_id', 'product_id'], by: 'created_by'));
        $set->apply($query, $request);
        $sort = $this->applySort($query, $request, [
            'recent' => fn ($q) => $q->orderByDesc('id'),
            'oldest' => fn ($q) => $q->orderBy('id'),
        ]);

        $rows = $query->paginate(PerPage::of())->withQueryString();
        $orders = ProductionOrder::acrossBranches()->whereIn('id', $rows->getCollection()->pluck('source_id')->filter()->unique()->all())->get()->keyBy('id');

        return view('production::qc.index', [
            'menu' => $this->menu->forUser($request->user()),
            'inspections' => $rows,
            'orders' => $orders,
            'filters' => Panel::of($set, $base, $request),
            'q' => $request->query('q'),
            'sort' => $sort,
            'sortOptions' => ['recent' => __('production::field.sort_recent'), 'oldest' => __('production::field.sort_oldest')],
        ]);
    }
}
