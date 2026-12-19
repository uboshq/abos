<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Digital;

use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\WebOrder;
use App\Modules\Beauty\Models\WebPayment;
use App\Modules\Beauty\Services\Digital\PayLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Beauty digital D3 - the public pay page of a link (deposit or balance) and the gateway's return / IPN.
 *
 * Every route sits behind the token door ([[\App\Http\Middleware\TokenDoor]]: the link's random token, or our try's tran_id;
 * company open, branch on, Beauty on, licence). The browser's word is never the proof: [[PayLinks::complete()]].
 */
final class PayPageController extends Controller
{
    public function __construct(
        private readonly PayLinks $links,
        private readonly OnlinePaymentGateways $gateways,
    ) {}

    public function show(string $token): View
    {
        $link = $this->linkOf($token);

        return view('beauty::digital.pay', [...$this->context($link), 'link' => $link, 'token' => $token,
            'choices' => $link->isOpen() ? $this->gateways->choices() : [], 'last' => null]);
    }

    public function start(Request $request, string $token): RedirectResponse|Response
    {
        $link = $this->linkOf($token);
        $data = $request->validate(['gateway' => ['required', 'integer', 'min:1']]);

        $redirect = $this->links->start($link, (int) $data['gateway'], [
            'success' => route('api.beauty.pay.return', PayLinks::TRAN_SLOT),
            'fail' => route('api.beauty.pay.return', PayLinks::TRAN_SLOT),
            'cancel' => route('api.beauty.pay.return', PayLinks::TRAN_SLOT),
            'ipn' => route('api.beauty.pay.ipn', PayLinks::TRAN_SLOT),
        ]);

        return redirect()->away($redirect);
    }

    /** The gateway sends the buyer back here (GET or POST, no session) - verified at the gateway, then the result page */
    public function back(Request $request, string $tran): RedirectResponse
    {
        $payment = $this->paymentOf($tran);
        $this->settle($payment, $request->all());

        return redirect()->route('beauty.public.pay.done', $payment->tran_id);
    }

    /** The gateway's server tells us (IPN) - the same check, booked once */
    public function ipn(Request $request, string $tran): Response
    {
        $payment = $this->paymentOf($tran);
        $this->settle($payment, $request->all());

        return response('OK', 200);
    }

    /** The result of one try (its number is the key; shows only the state and the amount) */
    public function done(string $tran): View
    {
        $payment = $this->paymentOf($tran);
        $link = PayLink::query()->findOrFail($payment->pay_link_id);

        return view('beauty::digital.pay', [...$this->context($link), 'link' => $link, 'token' => null, 'choices' => [], 'last' => $payment]);
    }

    /** the token door ([[BeautyPayLinkDoor]]) opened the company; the row is found again here, inside it (two layers) */
    private function linkOf(string $token): PayLink
    {
        $link = $this->links->forToken($token);
        abort_if($link === null || (int) $link->company_id !== CompanyContext::id(), 404);

        return $link;
    }

    /** the token door ([[BeautyPaymentTryDoor]]) opened the company; the row is found again here, inside it */
    private function paymentOf(string $tran): WebPayment
    {
        $payment = $this->links->forTran($tran);
        abort_if($payment === null || (int) $payment->company_id !== CompanyContext::id(), 404);

        return $payment;
    }

    /** @param array<string, mixed> $input */
    private function settle(WebPayment $payment, array $input): void
    {
        try {
            $this->links->complete($payment, $input);
        } catch (ValidationException) {
            // the gateway account went away: the try stays as it was, staff see it
        }
    }

    /** @return array<string, mixed> */
    private function context(PayLink $link): array
    {
        $profile = BranchProfile::query()->where('branch_id', $link->branch_id)->first();
        $brand = $profile !== null ? Brand::query()->find($profile->brand_id) : null;
        // the page wears its brand; a branch with no brand has no public pages
        abort_if($brand === null, 404);

        // D5 - a link for a web order (no booking): the order's label, net, VAT and total
        if ($link->appointment_id === null) {
            return [
                'appointment' => null,
                'order' => WebOrder::query()->findOrFail($link->web_order_id),
                'branch' => Branch::query()->findOrFail($link->branch_id),
                'brand' => $brand,
                'profile' => $profile,
                'lines' => collect(),
                'names' => collect(),
                'tz' => $profile?->timezone ?: 'Asia/Dhaka',
            ];
        }

        $appointment = Appointment::query()->findOrFail($link->appointment_id);
        $lines = AppointmentLine::query()->where('appointment_id', $appointment->id)->orderBy('starts_at')->get();

        return [
            'appointment' => $appointment,
            'order' => null,
            'branch' => Branch::query()->findOrFail($link->branch_id),
            'brand' => $brand,
            'profile' => $profile,
            'lines' => $lines,
            'names' => Service::query()->whereIn('id', $lines->pluck('service_id'))->get()->keyBy('id'),
            'tz' => $profile?->timezone ?: 'Asia/Dhaka',
        ];
    }
}
