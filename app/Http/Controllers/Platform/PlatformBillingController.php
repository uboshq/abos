<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Billing\BillNotifier;
use App\Core\Platform\Billing\PlatformBilling;
use App\Core\Platform\Models\PlatformInvoice;
use App\Core\Platform\Models\PlatformPayment;
use App\Core\Support\PerPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** ⭐ প্ল্যাটফর্ম › বিল ও আদায় — তালিকা, একটা বিল, টাকা পাওয়া, বাতিল, খবর আবার পাঠানো, এই মাসের বিল এখনই (১৫ ডিসেম্বর ২০২৬) */
final class PlatformBillingController extends PlatformController
{
    public function index(Request $request): View
    {
        $this->authorizePlatform('view');

        $status = (string) $request->query('status', '');
        $q = PlatformInvoice::query()->with('company')->latest('issued_on')->latest('id');
        if ($status === 'overdue') {
            $q->whereIn('status', [PlatformInvoice::OPEN, PlatformInvoice::PARTLY])->whereDate('due_on', '<', today());
        } elseif (in_array($status, [PlatformInvoice::OPEN, PlatformInvoice::PARTLY, PlatformInvoice::PAID, PlatformInvoice::VOID], true)) {
            $q->where('status', $status);
        }
        if ($term = trim((string) $request->query('q', ''))) {
            $q->where(fn ($w) => $w->where('number', 'like', "%{$term}%")->orWhereHas('company', fn ($c) => $c->where('name_en', 'like', "%{$term}%")->orWhere('name_bn', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%")));
        }

        $open = PlatformInvoice::query()->whereIn('status', [PlatformInvoice::OPEN, PlatformInvoice::PARTLY]);

        return $this->page('billing', [
            'invoices' => $q->paginate(PerPage::of())->withQueryString(),
            'status' => $status,
            'due' => (string) (clone $open)->selectRaw('COALESCE(SUM(total - paid), 0) as d')->value('d'),
            'overdueCount' => (clone $open)->whereDate('due_on', '<', today())->count(),
            'thisMonth' => (string) PlatformInvoice::query()->where('period', today()->format('Y-m'))->where('status', '!=', PlatformInvoice::VOID)->sum('total'),
        ]);
    }

    public function show(PlatformInvoice $invoice): View
    {
        $this->authorizePlatform('view');

        return $this->page('invoice', [
            'invoice' => $invoice->load(['company', 'plan', 'payments.recorder', 'notices' => fn ($q) => $q->latest('id')]),
        ]);
    }

    public function run(Request $request, PlatformBilling $billing, BillNotifier $notifier): RedirectResponse
    {
        $this->authorizePlatform('plans');

        $made = $billing->issueAll(today(), $request->user());
        foreach ($made as $invoice) {
            $notifier->send($invoice, 'issued');
        }

        return back()->with('saved', __('platform.bill.run_done', ['n' => count($made)]));
    }

    public function pay(Request $request, PlatformInvoice $invoice, PlatformBilling $billing): RedirectResponse
    {
        $this->authorizePlatform('plans');

        $data = $request->validate([
            'amount' => ['required', 'decimal:0,2', 'min:0'],
            'vds' => ['nullable', 'decimal:0,2', 'min:0'],
            'method' => ['required', Rule::in(PlatformPayment::METHODS)],
            'reference' => ['nullable', 'string', 'max:120'],
            'received_on' => ['required', 'date', 'before_or_equal:today'],
        ]);
        $billing->pay($invoice, (string) $data['amount'], $data['method'], $data['reference'] ?? null, Carbon::parse($data['received_on']), $request->user(), (string) ($data['vds'] ?? '0'));

        return back()->with('saved', __('platform.bill.paid_saved'));
    }

    /** ⭐ ছাপার বিল — মূসক-৬.৩ ধাঁচে (বিক্রেতার BIN, ক্রেতার BIN, মূসক আলাদা) */
    public function print(PlatformInvoice $invoice): \Illuminate\View\View
    {
        $this->authorizePlatform('view');

        return view('platform.print-bill', ['invoice' => $invoice->load(['company', 'plan', 'payments'])]);
    }

    /** ⭐ টাকা পাওয়ার রসিদ */
    public function receipt(\App\Core\Platform\Models\PlatformPayment $payment): \Illuminate\View\View
    {
        $this->authorizePlatform('view');

        return view('platform.print-receipt', ['payment' => $payment->load(['invoice.company', 'recorder'])]);
    }

    public function void(Request $request, PlatformInvoice $invoice, PlatformBilling $billing): RedirectResponse
    {
        $this->authorizePlatform('plans');

        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $billing->void($invoice, $data['reason'], $request->user());

        return back()->with('saved', __('platform.bill.voided'));
    }

    public function notify(Request $request, PlatformInvoice $invoice, BillNotifier $notifier): RedirectResponse
    {
        $this->authorizePlatform('plans');

        $kind = $invoice->overdue() ? 'overdue' : 'issued';
        $n = $notifier->send($invoice, $kind, again: true);

        return back()->with('saved', __('platform.bill.notified', ['n' => $n]));
    }
}
