<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Modules\SalesIntel\Services\DepotBoard;
use App\Modules\SalesIntel\Services\TargetPace;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ ডিপো ও SR-এর মাসের চিত্র — নমুনা v6-এর পর্দা ২৮ (১০ ডিসেম্বর ২০২৬; হিসাব [[DepotBoard]]-এ)।
 * ⓘ ট্যাব: এ মাস (১ তারিখ থেকে আজ) · গত মাস। চাবি `sales_intel.report` — অন্য রিপোর্টের মতো।
 */
final class DepotBoardController implements HasMiddleware
{
    public const TABS = ['month', 'last'];

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly DepotBoard $board,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.report')];
    }

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? PhoneInput::text($request, 'tab') : 'month';
        [$from, $to] = DistributorSummaryController::period($tab);
        $depots = $this->board->depots($from, $to);
        $target = $this->board->monthTarget($from);

        return view('sales_intel::board.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tab' => $tab,
            'from' => $from,
            'to' => $to,
            'depots' => $depots['rows'],
            'total' => $depots['total'],
            'target' => $target,
            'achieved' => $target === null ? null : TargetPace::achievement($depots['total'], $target),
            'srs' => $this->board->topSrs($from, $to),
            'waiting' => $this->board->waiting(),
        ]);
    }
}
