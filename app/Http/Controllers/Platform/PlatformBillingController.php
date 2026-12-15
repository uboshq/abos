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

        // ⭐ এক-লাইনের বার (১৬ ডিসেম্বর ২০২৬) — "মেয়াদোত্তীর্ণ" কলাম নয়, তাই নিজের প্রশ্ন
        $term = self::term($request);
        $live = [PlatformInvoice::OPEN, PlatformInvoice::PARTLY];
        [$q, $filters] = $this->listBar($request,
            fn () => PlatformInvoice::query()->with('company')->when($term, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")
                ->orWhereHas('company', fn ($c) => $c->where('name_en', 'like', "%{$t}%")->orWhere('name_bn', 'like', "%{$t}%")->orWhere('code', 'like', "%{$t}%")))),
            [
                $this->choice('status', __('platform.bill.status'), [
                    'overdue' => [__('platform.bill.status_overdue'), fn ($q) => $q->whereIn('status', $live)->whereDate('due_on', '<', today())],
                    'open' => [__('platform.bill.status_open'), fn ($q) => $q->where('status', PlatformInvoice::OPEN)],
                    'partly' => [__('platform.bill.status_partly'), fn ($q) => $q->where('status', PlatformInvoice::PARTLY)],
                    'paid' => [__('platform.bill.status_paid'), fn ($q) => $q->where('status', PlatformInvoice::PAID)],
                    'void' => [__('platform.bill.status_void'), fn ($q) => $q->where('status', PlatformInvoice::VOID)],
                ]),
                \App\Core\ListFilter\Columns::is('period', __('platform.bill.period'), 'period',
                    PlatformInvoice::query()->distinct()->orderByDesc('period')->limit(24)->pluck('period')->mapWithKeys(fn ($p) => [$p => $p])->all()),
                \App\Core\ListFilter\Columns::between(__('platform.bill.due_on'), 'due_on', false),
            ],
            ['newest' => ['issued_on', 'desc'], 'oldest' => ['issued_on', 'asc'], 'due_soon' => ['due_on', 'asc'], 'amount_high' => ['total', 'desc'], 'amount_low' => ['total', 'asc']],
        );

        $open = PlatformInvoice::query()->whereIn('status', [PlatformInvoice::OPEN, PlatformInvoice::PARTLY]);

        return $this->page('billing', [
            // ⭐ ছাঁকনির সব বিলের মোট (কেবল এই পাতার নয়) — বাতিল বাদ ([[AMoneyListEndsInATotalTest]])
            'grand' => (fn ($g) => ['total' => (string) $g->t, 'paid' => (string) $g->p, 'due' => bcsub((string) $g->t, (string) $g->p, 2)])(
                (clone $q)->reorder()->where('status', '!=', PlatformInvoice::VOID)->selectRaw('COALESCE(SUM(total),0) as t, COALESCE(SUM(paid),0) as p')->first()),
            'invoices' => $q->paginate(PerPage::of())->withQueryString(),
            'filters' => $filters,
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
