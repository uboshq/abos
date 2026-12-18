<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Modules\MasterData\Models\EmiPlan;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Services\EmiPlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ EMI প্ল্যান — ব্যাংকের কার্ড-পদ্ধতি × মেয়াদ × দোকানের চার্জ (মালিক, ১৭ ডিসেম্বর ২০২৬: "শীঘ্রই লেখা যেগুলো, করে ফেলো")।
 *
 * ⓘ নিয়ম আর খাতা আগেই তৈরি ([[EmiPlanService]], [[CounterEmiService]]); এই পাতা কেবল প্ল্যান বসায়, চার্জ বদলায়, চালু/বন্ধ করে।
 * ⓘ প্ল্যান মুছে না — পুরনো বিলে প্ল্যানের নকল থাকে, তবু বন্ধ করাই আন্তর্জাতিক রীতি (খাতার সূত্র ভাঙে না)।
 */
final class EmiPlanController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly EmiPlanService $plans) {}

    public static function middleware(): array
    {
        return [new Middleware('can:pos.settings.manage')];
    }

    public function index(Request $request): View
    {
        $methods = PaymentMethod::query()->active()->with('account')->orderBy('code')->get()
            ->filter(fn (PaymentMethod $m): bool => EmiPlanService::takesEmi($m))->values();

        return view('pos::emi-plans', [
            'menu' => $this->menu->forUser($request->user()),
            'plans' => EmiPlan::query()->with('paymentMethod')->orderBy('payment_method_id')->orderBy('months')->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
            'methods' => $methods,
            'months' => EmiPlan::MONTHS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->plans->save($request->only(['payment_method_id', 'months', 'merchant_rate', 'min_amount']) + ['is_active' => true]);

        return redirect()->route('pos.emi_plans')->with('saved', __('pos::emi.saved'));
    }

    public function update(Request $request, EmiPlan $plan): RedirectResponse
    {
        $data = [
            'payment_method_id' => $plan->payment_method_id,
            'months' => $plan->months,
            'merchant_rate' => $request->input('merchant_rate', $plan->merchant_rate),
            'min_amount' => $request->input('min_amount', $plan->min_amount),
            'is_active' => $request->boolean('is_active'),
        ];
        $this->plans->save($data, $plan);

        return redirect()->route('pos.emi_plans')->with('saved', __('pos::emi.saved'));
    }
}
