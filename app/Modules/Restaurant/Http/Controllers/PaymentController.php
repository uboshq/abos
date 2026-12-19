<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Modules\Restaurant\Services\RestaurantBranch;
use App\Modules\Restaurant\Models\RestOrder;
use Illuminate\Http\Request;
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
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:restaurant.view')];
    }

    public function index(Request $request): View
    {
        $day = $request->filled('date') ? rescue(fn () => Carbon::parse((string) $request->query('date')), today(), false) : today();

        $q = trim((string) $request->query('q', ''));
        // ⭐ ABOS-এর তালিকার ছাঁচ — দিনের ঘর (আগের `date` চাবি) আর অবস্থা ধরে গোনা ছাঁকনি ([[Panel::of()]])
        $set = new \App\Core\ListFilter\FilterSet([
            \App\Core\ListFilter\Facets::day('date', __('restaurant::payments.day'), $day->toDateString()),
            \App\Modules\Restaurant\Support\RestaurantLists::choice('status', __('restaurant::payments.status'), [RestOrder::BILLED => __('restaurant::orders.status_billed'), RestOrder::PAID => __('restaurant::orders.status_paid')], 'status', 'violet'),
        ]);
        $base = fn () => RestOrder::query()->where('branch_id', RestaurantBranch::current() ?? 0)
            ->whereIn('status', [RestOrder::BILLED, RestOrder::PAID])->whereDate('billed_at', $day->toDateString())
            ->when($q !== '', fn ($w) => $w->where('order_no', 'like', '%'.$q.'%'));
        $query = $base()->with(['invoice', 'table', 'waiter']);
        $set->apply($query, $request);
        $sort = \App\Modules\Restaurant\Support\RestaurantLists::sort($query, $request, ['time' => fn ($w) => $w->orderBy('billed_at'), 'recent' => fn ($w) => $w->orderByDesc('billed_at')]);
        $orders = $query->get();

        $rows = [];
        $sum = ['billed' => '0', 'paid' => '0', 'waiting' => 0, 'by_way' => [], 'by_waiter' => []];
        foreach ($orders as $o) {
            $invoice = $o->invoice;
            $total = (string) ($invoice?->total ?? '0');
            $paid = $invoice !== null && $o->status === RestOrder::PAID ? $invoice->paidByReceiptVouchers() : '0';
            $receipts = $invoice !== null && $o->status === RestOrder::PAID ? $invoice->receiptVouchers()->get(['id', 'public_id', 'document_no', 'amount', 'instrument']) : collect();

            $sum['billed'] = bcadd($sum['billed'], $total, 4);
            $sum['paid'] = bcadd($sum['paid'], $paid, 4);
            $sum['waiting'] += $o->status === RestOrder::BILLED ? 1 : 0;
            foreach ($receipts as $r) {
                $way = (string) ($r->instrument ?: 'cash');
                $sum['by_way'][$way] = bcadd($sum['by_way'][$way] ?? '0', (string) $r->amount, 4);
            }
            $waiter = (string) ($o->waiter?->name ?? '—');
            $sum['by_waiter'][$waiter] = bcadd($sum['by_waiter'][$waiter] ?? '0', $total, 4);

            $rows[] = ['order' => $o, 'total' => $total, 'paid' => $paid, 'due' => bcsub($total, $paid, 4), 'receipts' => $receipts];
        }

        // ⓘ যোগফল গোটা ছাঁকা দিনের; তালিকা পাতা ধরে
        $page = new \Illuminate\Pagination\LengthAwarePaginator(array_slice($rows, (\Illuminate\Pagination\Paginator::resolveCurrentPage() - 1) * \App\Core\Support\PerPage::of(), \App\Core\Support\PerPage::of()),
            count($rows), \App\Core\Support\PerPage::of(), null, ['path' => $request->url(), 'query' => $request->query()]);

        return view('restaurant::payments.index', [
            'menu' => $this->menu->forUser($request->user()),
            'day' => $day,
            'rows' => $page,
            'sort' => $sort,
            'filters' => \App\Core\ListFilter\Panel::of($set, $base, $request),
            'sum' => $sum,
        ]);
    }
}
