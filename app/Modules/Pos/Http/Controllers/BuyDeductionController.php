<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Modules\Sales\Models\TradeInDeduction;
use App\Modules\Sales\Services\TradeInDeductions;
use App\Modules\Sales\Support\BuyBackChecks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ পুরনো কেনার বাদের ছক — রিটেইল › সেটিং (নমুনা v2 s4, অমিল ৭৭; CO, ১৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ দোকান নিজে সাজায়, শুরুতে খালি: যাচাইয়ের কোন উত্তরে (বা ব্যাটারি কত %-এর নিচে) কত টাকা বাদ। দর কষে সার্ভার
 *   ([[TradeInDeductions::quote()]])। ⓘ নিয়ম মোছা নয়, বন্ধ — পুরনো কাগজে সেদিনের বাদ নিজেই লেখা থাকে।
 */
final class BuyDeductionController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly TradeInDeductions $rules) {}

    public static function middleware(): array
    {
        return [new Middleware('can:pos.settings.manage')];
    }

    public function index(Request $request): View
    {
        $questions = [];
        foreach (BuyBackChecks::QUESTIONS as $key => $answers) {
            $questions[$key] = [
                'label' => (string) __('sales::trade_in.check.'.$key),
                // ⓘ প্রথম উত্তরটা "ঠিক" — তাতে বাদ নয়
                'answers' => collect(array_slice($answers, 1))->mapWithKeys(fn (string $a) => [$a => (string) __('sales::trade_in.answer.'.$a)])->all(),
            ];
        }

        return view('pos::buy-deductions', [
            'menu' => $this->menu->forUser($request->user()),
            'rules' => TradeInDeduction::query()->orderBy('check_key')->orderBy('battery_below')->orderBy('answer')->paginate(50)->withQueryString(),
            'questions' => $questions,
            'battery' => BuyBackChecks::BATTERY,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->rules->save($request->only(['check_key', 'answer', 'battery_below', 'amount']));

        return redirect()->route('pos.buy_deductions')->with('saved', __('pos::buyded.saved'));
    }

    public function update(Request $request, TradeInDeduction $rule): RedirectResponse
    {
        $this->rules->save(['amount' => $request->input('amount'), 'is_active' => $request->boolean('is_active')], $rule);

        return redirect()->route('pos.buy_deductions')->with('saved', __('pos::buyded.saved'));
    }
}
