<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Modules\Promotion\Services\PointsLiability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ⭐ পয়েন্টের দায়ের পাতা — IFRS 15 (রিওয়ার্ড পয়েন্ট P2, CO/মালিক ২০ ডিসেম্বর ২০২৬; [[PointsLiability]])।
 *
 * ⓘ দেখায়: খোলা পয়েন্ট, এক পয়েন্টের মূল্য, আশা করা খরচের হার, যতটা দায় থাকা উচিত, খাতায় কত, ফারাক; আর সময়ের ভেতরে পাওয়া/খরচ/ফুরোনো।
 * ⛔ "খাতা মেলান" বোতাম জাবেদা লেখে — তাই পয়েন্টের চাবির সাথে ভাউচার বানানোর চাবিও লাগে; সেটিং বন্ধ থাকলে সেবা কিছুই লেখে না।
 */
final class PromotionPointsLiabilityController implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly PointsLiability $liability,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:promotion.loyalty'),
            new Middleware('can:accounts.voucher.create', only: ['trueUp']),
        ];
    }

    public function show(Request $request): View
    {
        $from = $this->dayOr($request->query('from'), now()->startOfMonth()->toDateString());
        $to = $this->dayOr($request->query('to'), today()->toDateString());

        return view('promotion::points-liability', [
            'menu' => $this->menu->forUser($request->user()),
            'figures' => $this->liability->figures(Carbon::parse($from), Carbon::parse($to)),
            'from' => $from,
            'to' => $to,
            'canPost' => (bool) $request->user()?->can('accounts.voucher.create'),
        ]);
    }

    public function trueUp(Request $request): RedirectResponse
    {
        $voucher = $this->liability->trueUp();

        return redirect()->route('promotion.points.liability')->with('status', $voucher !== null
            ? __('promotion::points.liability.posted', ['no' => $voucher->document_no])
            : __('promotion::points.liability.nothing'));
    }

    private function dayOr(mixed $value, string $fallback): string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false ? $value : $fallback;
    }
}
