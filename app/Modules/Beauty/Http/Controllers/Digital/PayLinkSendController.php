<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Digital;

use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Services\Digital\PayLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Beauty digital D3 - staff send a pay link (deposit or the balance) to the booking's customer by SMS.
 * The amount defaults to what is still owed and never goes above it.
 */
final class PayLinkSendController extends Controller
{
    public function __invoke(Request $request, int $appointment, PayLinks $links): RedirectResponse
    {
        $row = Appointment::query()->findOrFail($appointment);
        $owed = $links->balanceOf($row);
        $data = $request->validate([
            'purpose' => ['required', Rule::in(PayLink::PURPOSES)],
            'amount' => ['nullable', 'numeric', 'gt:0', 'lte:'.$owed],
        ]);
        $phone = $row->customer_id !== null ? (string) DB::table('customers')->where('company_id', $row->company_id)->where('id', $row->customer_id)->value('phone') : '';

        if ($phone === '') {
            return back()->withErrors(['amount' => __('beauty::pay.refuse.no_phone')]);
        }

        $url = $links->send($row, $data['purpose'], (string) ($data['amount'] ?? $owed), $phone, (int) $request->user()?->id);

        return back()->with('status', __('beauty::pay.sent'))->with('beauty_pay_link', $url);
    }
}
