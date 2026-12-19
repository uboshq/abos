<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\Money;
use App\Http\Controllers\Controller;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\CounterRefund;
use App\Modules\Sales\Services\CounterRefunds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ গ্রাহকের জমা টাকা নগদে ফেরত, আর মালিকের কাছে আসা ফেরতের অনুরোধ (CO, মালিকের OK ২১ ডিসেম্বর ২০২৬; নিয়ম [[CounterRefunds]])।
 */
final class CounterRefundController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly CounterRefunds $refunds,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:sales.refund.cash_back', only: ['create', 'store']),
            new Middleware('can:sales.refund.approve', only: ['show', 'approve', 'reject']),
        ];
    }

    public function create(Request $request, Customer $customer): View
    {
        return view('sales::refund.advance', [
            'menu' => $this->menu->forUser($request->user()),
            'customer' => $customer,
            'have' => bcsub('0', $customer->outstanding(), 4),
            'approvers' => $this->refunds->approversFor($request->user()),
        ]);
    }

    public function store(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'string', 'max:20'],
            'reason' => ['required', 'string', 'max:200'],
            'approver_id' => ['nullable', 'integer'],
            'approver_pin' => ['nullable', 'string', 'regex:/^[0-9]{4,8}$/'],
        ]);

        // ⛔ পিন লেনদেনের বাইরে ([[CounterPins::verify()]])
        $approver = $this->refunds->checkedApprover($request->user(), $data['approver_id'] ?? null, $data['approver_pin'] ?? null);
        $refund = $this->refunds->advanceCash($customer, (string) $data['amount'], (string) $data['reason'], $approver);

        return redirect()->route('customer.show', $customer)->with('saved', __(
            $refund->isWaiting() ? 'sales::refund.waiting_note' : 'sales::refund.paid_note',
            ['amount' => Money::format((string) $refund->amount)],
        ));
    }

    public function show(Request $request, CounterRefund $refund): View
    {
        return view('sales::refund.show', [
            'menu' => $this->menu->forUser($request->user()),
            'refund' => $refund->load(['customer', 'asker:id,name', 'approver:id,name', 'invoice:id,document_no', 'salesReturn:id,document_no']),
            'mayDecide' => $refund->isWaiting() && $this->refunds->isOwner($request->user()) && (int) $refund->asked_by !== (int) $request->user()->id,
        ]);
    }

    public function approve(Request $request, CounterRefund $refund): RedirectResponse
    {
        $this->refunds->approve($refund, $request->user());

        return redirect()->route('sales.refund.show', $refund)->with('saved', __('sales::refund.paid_note', ['amount' => Money::format((string) $refund->amount)]));
    }

    public function reject(Request $request, CounterRefund $refund): RedirectResponse
    {
        $data = $request->validate(['why' => ['required', 'string', 'max:200']]);
        $this->refunds->reject($refund, $request->user(), (string) $data['why']);

        return redirect()->route('sales.refund.show', $refund)->with('saved', __('sales::refund.rejected_note'));
    }
}
