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

        $orders = RestOrder::query()->with(['invoice', 'table', 'waiter'])->where('branch_id', RestaurantBranch::current() ?? 0)
            ->whereIn('status', [RestOrder::BILLED, RestOrder::PAID])->whereDate('billed_at', $day->toDateString())
            ->orderBy('billed_at')->get();

        $rows = [];
        $sum = ['billed' => '0', 'paid' => '0', 'waiting' => 0, 'by_way' => [], 'by_waiter' => []];
        foreach ($orders as $o) {
            $invoice = $o->invoice;
            $total = (string) ($invoice?->total ?? '0');
            $paid = $invoice !== null && $o->status === RestOrder::PAID ? $invoice->paidByReceiptVouchers() : '0';
            $receipts = $invoice !== null && $o->status === RestOrder::PAID ? $invoice->receiptVouchers()->get(['id', 'document_no', 'amount', 'instrument']) : collect();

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

        return view('restaurant::payments.index', [
            'menu' => $this->menu->forUser($request->user()),
            'day' => $day,
            'rows' => $rows,
            'sum' => $sum,
        ]);
    }
}
