<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\QuoteRequest;
use App\Modules\Commerce\Services\QuoteRequests;
use App\Modules\Sales\Models\SalesQuotation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ E2 (1 Jan 2028) — দোকান থেকে চাওয়া দরের তালিকা; দর বদলানো, সই, পাঠানো আর আদেশে রূপান্তর বিক্রয়ের উদ্ধৃতির পর্দায়।
 */
final class QuoteController extends Controller implements HasMiddleware
{
    use GrandTotals;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:commerce.view')];
    }

    public function index(Request $request): View
    {
        $list = QuoteRequest::query()->inViewedBranch()
            ->tap(Standard::on(of: ['customer_id', 'storefront_id'], find: ['note', 'customer', 'storefront', 'quotation']));

        /*
         * ⭐ সর্বমোট — প্রতিটা চাওয়ার সর্বশেষ সংস্করণের উদ্ধৃতির মোট, সারির মতোই ([[QuoteRequests::latest()]]; ba1 লাল, CO 20 Dec 2026)।
         * ⓘ উদ্ধৃতি বিক্রয়ের কাগজ, শাখার দেয়াল ছাড়া পড়া — চাওয়ার তালিকা নিজেই দেখা শাখার, সারিও তাই পড়ে।
         */
        \App\Core\ListFilter\ListDates::narrow($list, $request, 'commerce_quote_requests.created_at');
        $grand = $this->grandTotals((clone $list)->select('commerce_quote_requests.id')->addSelect(['q_total' => SalesQuotation::acrossBranches()->select('total')
            ->where(fn ($q) => $q->whereColumn('sal_quotations.id', 'commerce_quote_requests.sales_quotation_id')
                ->orWhereColumn('sal_quotations.root_quotation_id', 'commerce_quote_requests.sales_quotation_id'))
            ->orderByDesc('revision_no')->limit(1)]), ['total' => 'COALESCE(t.q_total, 0)']);

        return view('commerce::quote.index', [
            'menu' => $this->menu->forUser($request->user()),
            'grand' => $grand,
            // ⓘ উদ্ধৃতির সর্বশেষ সংস্করণ (revise হলে নতুনটা)
            'rows' => $list->with(['storefront', 'customer', ...\App\Modules\Customer\Models\Customer::placeVia('customer')])->latest('id')->paginate(\App\Core\Support\PerPage::of())
                ->through(fn (QuoteRequest $r) => $r->setRelation('quotation', app(QuoteRequests::class)->latest($r))),
            'canOpen' => $request->user()?->can('sales.quotation.view') ?? false,
        ]);
    }
}
