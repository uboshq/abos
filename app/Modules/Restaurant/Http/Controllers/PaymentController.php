<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\ListFilter\Facets;
use App\Core\ListFilter\FilterSet;
use App\Core\ListFilter\Panel;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Services\RestaurantBranch;
use App\Modules\Restaurant\Services\RestaurantTakings;
use App\Modules\Restaurant\Support\RestaurantLists;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ⭐ রেস্টুরেন্ট › পেমেন্ট — দিনের অর্ডারের বিল, কত নেওয়া হলো, কোন পথে, কোনটা এখনো কাউন্টারে (মালিক, ১৭ ডিসেম্বর ২০২৬)।
 *
 * ⓘ টাকা নেওয়া হয় কাউন্টারেই ([[RestaurantOrders::bill()]]) — এই পাতা কেবল পড়ে: বিলের মোট (ভ্যাট/ছাড়সহ, কাউন্টারের বিল থেকে),
 *   রসিদে আসা টাকা ([[SalesInvoice::paidByReceiptVouchers()]]) আর রসিদের পথ (নগদ/কার্ড/MFS…)। ⛔ এখানে কোনো টাকার লেখা নেই।
 */
final class PaymentController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly RestaurantTakings $takings) {}

    public static function middleware(): array
    {
        return [new Middleware('can:restaurant.view')];
    }

    public function index(Request $request): View
    {
        $day = $request->filled('date') ? rescue(fn () => Carbon::parse(PhoneInput::moment($request->query('date')) ?? 'now'), today(), false) : today();

        $q = trim(PhoneInput::text($request, 'q', ''));
        // ⭐ ABOS-এর তালিকার ছাঁচ — দিনের ঘর (আগের `date` চাবি) আর অবস্থা ধরে গোনা ছাঁকনি ([[Panel::of()]])
        $set = new FilterSet([
            Facets::day('date', __('restaurant::payments.day'), $day->toDateString()),
            RestaurantLists::choice('status', __('restaurant::payments.status'), [RestOrder::BILLED => __('restaurant::orders.status_billed'), RestOrder::PAID => __('restaurant::orders.status_paid')], 'status', 'violet'),
        ]);
        $base = fn () => RestOrder::query()->where('branch_id', RestaurantBranch::current() ?? 0)
            ->whereIn('status', [RestOrder::BILLED, RestOrder::PAID])->whereDate('billed_at', $day->toDateString())
            ->when($q !== '', fn ($w) => $w->where('order_no', 'like', '%'.$q.'%'));
        $query = $base()->with(['invoice', 'table', 'waiter']);
        $set->apply($query, $request);
        $sort = RestaurantLists::sort($query, $request, ['time' => fn ($w) => $w->orderBy('billed_at'), 'recent' => fn ($w) => $w->orderByDesc('billed_at')]);
        $orders = $query->get();

        // each receipt counts only its share on the bill, all receipts in two queries ([[RestaurantTakings]])
        ['rows' => $rows, 'sum' => $sum] = $this->takings->of($orders);

        // ⓘ যোগফল গোটা ছাঁকা দিনের; তালিকা পাতা ধরে
        $page = new LengthAwarePaginator(array_slice($rows, (Paginator::resolveCurrentPage() - 1) * PerPage::of(), PerPage::of()),
            count($rows), PerPage::of(), null, ['path' => $request->url(), 'query' => $request->query()]);

        return view('restaurant::payments.index', [
            'menu' => $this->menu->forUser($request->user()),
            'day' => $day,
            'rows' => $page,
            'sort' => $sort,
            'filters' => Panel::of($set, $base, $request),
            'sum' => $sum,
        ]);
    }
}
