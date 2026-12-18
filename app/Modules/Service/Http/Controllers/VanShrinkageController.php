<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\DocumentStatus;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountLine;
use App\Modules\Service\Models\Technician;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ২০৯ — ভ্যানের ঘাটতি টেকনিশিয়ান ধরে (Salesforce Field Service-এর "van stock shrinkage"): সময়কালে মজুদে
 *   অনুমোদিত ([[StockCount]] পাকা) ভ্যানের গণনায় কম পড়া আর বেশি পাওয়া — সংখ্যা আর খরচের দামে (গণনার সারির `unit_cost`)।
 *   ⓘ কেবল দেখা; পার্থক্য খাতায় বসেছে মজুদের অনুমোদনেই। হেডারের শাখা মানে (টেকনিশিয়ানের শাখা)।
 */
final class VanShrinkageController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.technician.manage')];
    }

    public function __invoke(Request $request): View
    {
        $to = $this->day($request->query('to')) ?? Carbon::today();
        $from = $this->day($request->query('from')) ?? $to->copy()->subDays(89);
        if ($from->gt($to) || $from->diffInDays($to) > 366) {
            $from = $to->copy()->subDays(89);
        }
        $techs = Technician::query()->inViewedBranch()->whereNotNull('van_warehouse_id')->with('user')->get()->keyBy('van_warehouse_id');
        $counts = $techs->isEmpty() ? collect() : StockCount::query()->whereIn('warehouse_id', $techs->keys()->all())->where('status', DocumentStatus::CONFIRMED)
            ->whereBetween('count_date', [$from->toDateString(), $to->toDateString()])->get(['id', 'warehouse_id']);
        $lines = $counts->isEmpty() ? collect() : StockCountLine::query()->whereIn('stock_count_id', $counts->pluck('id')->all())
            ->get(['stock_count_id', 'difference', 'unit_cost']);
        $byCount = $counts->pluck('warehouse_id', 'id');
        $rows = $techs->map(function (Technician $t) use ($lines, $byCount, $counts): array {
            $mine = $lines->filter(fn ($l) => (int) ($byCount[$l->stock_count_id] ?? 0) === (int) $t->van_warehouse_id);
            $short = '0';
            $over = '0';
            foreach ($mine as $l) {
                $value = bcmul((string) $l->difference, (string) ($l->unit_cost ?? '0'), 4);
                if (bccomp($value, '0', 4) < 0) {
                    $short = bcsub($short, $value, 4);
                } else {
                    $over = bcadd($over, $value, 4);
                }
            }

            return ['tech' => $t, 'counts' => $counts->where('warehouse_id', $t->van_warehouse_id)->count(), 'short' => $short, 'over' => $over, 'net' => bcsub($over, $short, 4)];
        })->sort(fn (array $a, array $b) => bccomp($b['short'], $a['short'], 4))->values();

        return view('service::van-shrinkage', ['menu' => $this->menu->forUser($request->user()), 'rows' => $rows, 'from' => $from, 'to' => $to]);
    }

    private function day(mixed $v): ?Carbon
    {
        if (! is_string($v) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) !== 1) {
            return null;
        }
        try {
            return Carbon::parse($v)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
