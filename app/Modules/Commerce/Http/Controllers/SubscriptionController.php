<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\Subscription;
use App\Modules\Commerce\Services\Subscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ D5ঙ (24 Dec 2026) — দোকানের সাবস্ক্রিপশন: কার কোন পণ্য কত দিন পরপর, পরের তারিখ, শেষ অর্ডার, কেন বসেনি;
 *    কর্মী থামাতে/চালু করতে পারেন ([[Subscriptions]])।
 */
final class SubscriptionController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly Subscriptions $subscriptions) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.order.manage', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([Subscription::ACTIVE, Subscription::PAUSED, Subscription::CANCELLED])],
        ]);

        $rows = Subscription::query()->with(['customer', ...\App\Modules\Customer\Models\Customer::placeVia('customer'), 'storefront', 'lines.product', 'lastOrder.salesOrder'])->whereIn('storefront_id', Storefront::viewedIds())
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'paused' THEN 1 ELSE 2 END")->orderBy('next_on')
            ->tap(Standard::on(dates: 'created_at', of: ['customer_id', 'storefront_id'], find: ['customer', 'storefront', 'lines.product']))
            ->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        return view('commerce::subscription.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'filters' => $filters,
        ]);
    }

    public function act(Subscription $subscription, string $action): RedirectResponse
    {
        match ($action) {
            'pause' => $this->subscriptions->pause($subscription),
            'resume' => $this->subscriptions->resume($subscription),
            'cancel' => $this->subscriptions->cancel($subscription),
            default => abort(404),
        };

        return back()->with('saved', __('commerce::subscription.done.'.$action));
    }
}
