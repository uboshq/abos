<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StorageLocation;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\JobParts;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১৯১ — বেঞ্চের যন্ত্রাংশ তোলার তালিকা (ServiceTitan/Salesforce Field Service-এর "pick list"): মেরামত বা রোগনির্ণয়ে
 *   থাকা কাজের জন্য মজুদে ধরা ([[JobParts::held()]]) যন্ত্রাংশ — কোন গুদামের কোন তাক থেকে কত, কোন কাজের, কোন টেকনিশিয়ানের।
 *   ⓘ কেবল দেখা আর ছাপা (ব্রাউজারের ছাপা) — মজুদে কিছু লেখে না; মাল যায় কাজের বিলে আগের মতো। হেডারের শাখা মানে; ২০০টা কাজ পর্যন্ত।
 */
final class PickListController extends Controller implements HasMiddleware
{
    public const TAKE = 200;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.job.view')];
    }

    public function __invoke(Request $request): View
    {
        $tech = $request->integer('technician') ?: null;
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->with('technician.user')
            ->whereIn('status', [JobCard::DIAGNOSING, JobCard::IN_REPAIR])->whereNull('hold_since')
            ->when($tech !== null, fn ($q) => $q->where('technician_id', $tech))
            ->orderByDesc('express')->orderBy('stage_since')->limit(self::TAKE)->get()->keyBy('id');

        // ⓘ এক প্রশ্নে সব কাজের ধরা মাল (গুদাম আর তাক ধরে) — কাজ ধরে আলাদা প্রশ্ন নয়
        $held = $jobs->isEmpty() ? collect() : StockMovement::query()->withoutGlobalScopes()
            ->where('company_id', CompanyContext::id())->where('source_type', JobParts::SOURCE)->whereIn('source_id', $jobs->keys())
            ->groupBy('source_id', 'product_id', 'warehouse_id', 'storage_location_id')
            ->selectRaw('source_id, product_id, warehouse_id, storage_location_id, COALESCE(SUM(reserved_change), 0) as still')
            ->get()->filter(fn ($r): bool => bccomp((string) $r->still, '0', 4) > 0)->values();

        $products = Product::query()->whereIn('id', $held->pluck('product_id')->unique())->get()->keyBy('id');
        $warehouses = Warehouse::query()->whereIn('id', $held->pluck('warehouse_id')->unique())->get()->keyBy('id');
        $places = StorageLocation::query()->whereIn('id', $held->pluck('storage_location_id')->filter()->unique())->get()->keyBy('id');

        $rows = $held->map(fn ($r) => [
            'job' => $jobs->get((int) $r->source_id),
            'product' => $products->get((int) $r->product_id),
            'warehouse' => ($w = $warehouses->get((int) $r->warehouse_id)) === null ? '—'
                : (string) (app()->getLocale() === 'bn' && $w->name_bn ? $w->name_bn : $w->name_en),
            'place' => $r->storage_location_id === null ? '—' : ($places->get((int) $r->storage_location_id)?->code ?? '—'),
            'qty' => bcadd((string) $r->still, '0', 2),
        ])->filter(fn (array $r) => $r['job'] !== null)
            ->sortBy(fn (array $r) => $r['warehouse'].'|'.$r['place'].'|'.($r['product']?->code ?? ''))->values();

        return view('service::picklist', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'technicians' => Technician::query()->with('user')->where('is_active', true)->get()->mapWithKeys(fn (Technician $t) => [$t->id => $t->name()])->all(),
            'technician' => $tech,
        ]);
    }
}
