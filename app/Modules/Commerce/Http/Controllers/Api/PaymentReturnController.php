<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers\Api;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Services\OnlinePayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * গেটওয়ে থেকে ফেরা আর IPN — D3 (19 Dec 2026)।
 *
 * ⓘ `api`-র দরজায় (CSRF আর সেশন নেই): গেটওয়ে বা ক্রেতার ব্রাউজার অন্য সাইট থেকে POST করে। কোম্পানি আসে আমাদের নিজের
 *    `tran_id` থেকে, সব কোম্পানি খুঁজে, তারপর প্রসঙ্গ বসে।
 * ⛔ এখানে কিছুই বিশ্বাস করা হয় না — [[OnlinePayments::complete()]] গেটওয়ের সার্ভারে মিলিয়ে, সই/হ্যাশ মেলায়, একবারই বসায়।
 */
final class PaymentReturnController extends Controller
{
    public function __construct(private readonly OnlinePayments $payments) {}

    /** ⓘ ক্রেতার ব্রাউজার ফেরে (সফল, ব্যর্থ, বাতিল — সবাই এখানে) — মিলিয়ে পেমেন্ট লিংকের পাতায় */
    public function back(Request $request, string $tran): RedirectResponse
    {
        $payment = $this->find($tran);
        $this->payments->complete($payment, $request->all());

        $token = (string) OnlineOrder::query()->whereKey($payment->online_order_id)->value('pay_token');

        return redirect()->route('commerce.pay.show', $token);
    }

    /** ⓘ গেটওয়ের সার্ভার নিজে জানায় (SSLCommerz IPN) — ক্রেতা ফিরুক বা না ফিরুক */
    public function ipn(Request $request): Response
    {
        $tran = PhoneInput::posted($request, 'tran_id');
        $payment = $this->find($tran);
        $this->payments->complete($payment, $request->all());

        return response('OK', 200);
    }

    private function find(string $tran): OnlinePayment
    {
        abort_unless(preg_match('/^C[0-9]{6}[A-Z0-9]{13,14}$/', $tran) === 1, 404);

        $payment = OnlinePayment::acrossAllCompanies()->where('tran_id', $tran)->first();
        abort_if($payment === null, 404);

        CompanyContext::set((int) $payment->company_id);

        $module = app(ModuleRegistry::class)->get('commerce');
        abort_if($module === null || ! app(MenuSwitches::class)->moduleIsOn(app(SettingsService::class), $module), 404);

        return $payment;
    }
}
