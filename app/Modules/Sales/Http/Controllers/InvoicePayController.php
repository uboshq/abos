<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Sales\Models\InvoicePayLink;
use App\Modules\Sales\Models\InvoiceWebPayment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\InvoicePayLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ বিলের অনলাইন পরিশোধ (২ জানুয়ারি ২০২৭) — কর্মী লিংক বানান, গ্রাহক লগইন ছাড়া দেন, গেটওয়ে জানায় ([[InvoicePayLinks]])।
 *
 * ⛔ গ্রাহকের পাতায় কেবল বিলের নম্বর আর বাকি — পণ্য, দর বা অন্য বিল নয়; লিংক যার হাতেই যাক।
 */
final class InvoicePayController extends Controller
{
    public function __construct(
        private readonly InvoicePayLinks $links,
        private readonly OnlinePaymentGateways $gateways,
    ) {}

    /** কর্মী লিংক বানান — তারপর কপি করে গ্রাহককে পাঠান */
    public function make(Request $request, SalesInvoice $invoice): RedirectResponse
    {
        $this->authorize('view', $invoice);
        [, $token] = $this->links->open($invoice, $request->user()?->id);

        return back()->with('shared_link', route('sales.bill_pay', $token))->with('saved', __('sales::online_pay.made', ['days' => InvoicePayLinks::LINK_DAYS]));
    }

    public function show(string $token): View
    {
        $link = $this->linkOf($token);

        return $this->page($link, $token, null);
    }

    public function start(Request $request, string $token): RedirectResponse
    {
        $link = $this->linkOf($token);
        $data = $request->validate(['gateway' => ['required', 'integer', 'min:1']]);
        $back = route('api.sales.bill_pay.return', InvoicePayLinks::TRAN_SLOT);

        return redirect()->away($this->links->start($link, (int) $data['gateway'], [
            'success' => $back, 'fail' => $back, 'cancel' => $back, 'ipn' => route('api.sales.bill_pay.ipn', InvoicePayLinks::TRAN_SLOT),
        ]));
    }

    /** গেটওয়ে গ্রাহককে এখানে ফেরায় — যাচাই গেটওয়ের সার্ভারে, তারপর ফলের পাতা */
    public function back(Request $request, string $tran): RedirectResponse
    {
        $payment = $this->settle($request, $tran);

        return redirect()->route('sales.bill_pay.done', $payment->tran_id);
    }

    public function ipn(Request $request, string $tran): Response
    {
        $this->settle($request, $tran);

        return response('OK');
    }

    public function done(string $tran): View
    {
        $payment = $this->paymentOf($tran);

        return $this->page(InvoicePayLink::query()->findOrFail($payment->pay_link_id), null, $payment);
    }

    private function page(InvoicePayLink $link, ?string $token, ?InvoiceWebPayment $last): View
    {
        $invoice = $this->links->invoiceOf($link);

        return view('sales::invoice.pay', [
            'company' => Company::query()->findOrFail($link->company_id),
            'invoice' => $invoice,
            'payable' => $this->links->payable($invoice),
            'token' => $token,
            'last' => $last,
            'choices' => $token !== null && $this->links->offeredFor($invoice) ? $this->gateways->choices() : [],
        ]);
    }

    private function settle(Request $request, string $tran): InvoiceWebPayment
    {
        $payment = $this->paymentOf($tran);

        try {
            return $this->links->complete($payment, $request->all());
        } catch (ValidationException) {
            // ⓘ গেটওয়ের হিসাব সরানো হয়েছে — চেষ্টাটা যেমন ছিল তেমনই থাকে
            return $payment;
        }
    }

    /** দরজা কোম্পানি বসিয়েছে; সারি এখানে আবার, তার ভিতরে — দুই স্তর */
    private function linkOf(string $token): InvoicePayLink
    {
        $link = $this->links->forToken($token);
        abort_if($link === null || $link->company_id !== CompanyContext::id(), 404);

        return $link;
    }

    private function paymentOf(string $tran): InvoiceWebPayment
    {
        $payment = $this->links->forTran($tran);
        abort_if($payment === null || $payment->company_id !== CompanyContext::id(), 404);

        return $payment;
    }
}
