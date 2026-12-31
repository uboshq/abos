<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Services\OnlinePayments;
use App\Modules\MasterData\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * অনলাইন পেমেন্ট গেটওয়ে বসানো — D3 (19 Dec 2026)। চাবি `commerce.shop.manage`।
 *
 * ⛔ চাবি একবার লেখা হয়, আর কখনো দেখানো হয় না; ফাঁকা রেখে সংরক্ষণ করলে আগেরটাই থাকে।
 * ⛔ প্রতিটা গেটওয়ে একটা কার্ড বা MFS পদ্ধতির সাথে, যার settlement-এর খাত বলা আছে — টাকা ঐ পদ্ধতির clearing খাতে বসে
 *    ([[CardClearing]]), তাই মিলানো আর সই কাউন্টারের কার্ডের মতোই।
 */
final class GatewayController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:commerce.shop.manage')];
    }

    public function index(Request $request): View
    {
        return view('commerce::gateway.index', [
            'menu' => $this->menu->forUser($request->user()),
            'gateways' => PaymentGateway::query()->with('paymentMethod')->orderBy('gateway')->get()->keyBy('gateway'),
            'methods' => $this->methods()->mapWithKeys(fn (PaymentMethod $m) => [$m->id => $m->code.' · '.$m->name()])->all(),
            'fields' => PaymentGateway::FIELDS,
        ]);
    }

    public function save(Request $request, string $gateway): RedirectResponse
    {
        abort_unless(in_array($gateway, OnlinePayments::DRIVERS, true), 404);

        $existing = PaymentGateway::query()->where('gateway', $gateway)->first();
        $rules = [
            'payment_method_id' => ['required', 'integer', Rule::in($this->methods()->pluck('id')->all())],
            'sandbox' => ['nullable', 'boolean'],
            'emi' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];

        foreach (PaymentGateway::FIELDS[$gateway] as $field) {
            // ⓘ নতুন হলে সব চাবি লাগে; পরে ফাঁকা মানে "আগেরটাই"
            $rules['credentials.'.$field] = [$existing === null ? 'required' : 'nullable', 'string', 'max:4000'];
        }

        $data = $request->validate($rules);
        $credentials = $existing?->credentials ?? [];

        foreach (PaymentGateway::FIELDS[$gateway] as $field) {
            $value = trim((string) ($data['credentials'][$field] ?? ''));

            if ($value !== '') {
                $credentials[$field] = $value;
            }
        }

        PaymentGateway::query()->updateOrCreate(['company_id' => CompanyContext::id(), 'gateway' => $gateway], [
            'payment_method_id' => (int) $data['payment_method_id'],
            'credentials' => $credentials,
            'sandbox' => $request->boolean('sandbox'),
            'emi' => $gateway === 'sslcommerz' && $request->boolean('emi'),
            'is_active' => $request->boolean('is_active'),
            'created_by' => $existing?->created_by ?? $request->user()?->id,
        ]);

        return back()->with('saved', __('commerce::payment.saved'));
    }

    /** ⭐ সংযোগ পরীক্ষা — সংরক্ষিত চাবিতে গেটওয়েকে জিজ্ঞেস; টাকা বা অর্ডার ছাড়া, কিছুই বদলায় না */
    public function check(OnlinePayments $payments, string $gateway): RedirectResponse
    {
        abort_unless(in_array($gateway, OnlinePayments::DRIVERS, true), 404);
        $account = PaymentGateway::query()->where('gateway', $gateway)->firstOrFail();

        return back()->with('connection', ['of' => $gateway] + $payments->driver($gateway)->check($account)->toArray());
    }

    /** @return \Illuminate\Support\Collection<int, PaymentMethod> */
    private function methods(): \Illuminate\Support\Collection
    {
        return PaymentMethod::query()->whereIn('kind', PaymentMethod::SETTLES_LATER)->whereNotNull('account_id')
            ->where('is_active', true)->orderBy('code')->get();
    }
}
