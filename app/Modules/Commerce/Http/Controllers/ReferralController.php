<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\Referral;
use App\Modules\Commerce\Models\Storefront;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ D5ছ (25 Dec 2026) — রেফারাল: কে কাকে আনলেন, প্রথম অর্ডার, পুরস্কার বা কেন বাদ ([[Referrals]])। কেবল দেখা।
 */
final class ReferralController extends Controller implements HasMiddleware
{
    use GrandTotals;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:commerce.view')];
    }

    public function index(Request $request): View
    {
        $filters = $request->validate(['status' => ['nullable', Rule::in([Referral::PENDING, Referral::REWARDED, Referral::VOID])]]);

        $list = Referral::query()->whereIn('storefront_id', Storefront::viewedIds())
                ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->tap(Standard::on(picks: ['status' => [__('core.list_filter.status'), 'status', 'commerce::referral.status.']], of: ['customer_id'], money: 'amount', find: ['referrer', 'customer', 'order.salesOrder']));

        // ⭐ সর্বমোট — ছাঁকা তালিকার পুরস্কার, বাতিল বাদ ([[GrandTotals]]; ba1 লাল, CO 20 Dec 2026)
        $grand = $this->grandTotals(clone $list, ['amount' => "CASE WHEN t.status <> '".Referral::VOID."' THEN COALESCE(t.amount, 0) ELSE 0 END"]);

        return view('commerce::referral.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => $filters,
            'grand' => $grand,
            'rows' => $list->with(['referrer', 'customer', ...\App\Modules\Customer\Models\Customer::placeVia('customer'), 'order.salesOrder'])
                ->tap(fn ($w) => \App\Core\ListFilter\ListDates::narrow($w, $request))->latest('id')->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
        ]);
    }
}
