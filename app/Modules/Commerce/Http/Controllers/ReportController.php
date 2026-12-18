<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Services\ShopReports;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ D6ঙ (28 Dec 2026) — দোকানের রিপোর্ট (সময় + দোকান) আর লাইভ ভিউ ([[ShopReports]])।
 */
final class ReportController extends Controller implements HasMiddleware
{
    public const PERIODS = ['today', '7d', '30d', '90d', 'custom'];

    public function __construct(private readonly MenuBuilder $menu, private readonly ShopReports $reports) {}

    public static function middleware(): array
    {
        return [new Middleware('can:commerce.view')];
    }

    public function index(Request $request): View
    {
        $f = $request->validate([
            'period' => ['nullable', Rule::in(self::PERIODS)],
            'from' => ['nullable', 'required_if:period,custom', 'date'],
            'to' => ['nullable', 'required_if:period,custom', 'date', 'after_or_equal:from'],
            'shop' => ['nullable', 'integer'],
        ]);
        $period = $f['period'] ?? '7d';
        $to = $period === 'custom' ? CarbonImmutable::parse($f['to']) : CarbonImmutable::today();
        $from = match ($period) {
            'today' => $to,
            '30d' => $to->subDays(29),
            '90d' => $to->subDays(89),
            'custom' => CarbonImmutable::parse($f['from']),
            default => $to->subDays(6),
        };

        if ($from->diffInDays($to) > 366) {
            $from = $to->subDays(366);
        }

        $shopId = isset($f['shop']) ? (int) $f['shop'] : null;

        return view('commerce::report.index', [
            'menu' => $this->menu->forUser($request->user()),
            'shops' => Storefront::query()->whereIn('id', $this->reports->shopIds())->orderBy('code')->pluck('code', 'id')->all(),
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'shopId' => $shopId,
            'sum' => $this->reports->summary($from, $to, $shopId),
            // ⭐ গ্যাপ ৬৩ — দিনপিছু ধাপ
            'funnel' => $this->reports->funnel($from, $to, $shopId),
            'live' => $this->reports->live($shopId),
        ]);
    }
}
