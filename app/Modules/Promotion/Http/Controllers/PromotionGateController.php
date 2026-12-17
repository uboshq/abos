<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Services\CustomerGates;
use App\Modules\Promotion\Support\ConditionKind;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/** ⭐ ক্রেতা-দরজা বসানো/সরানো — জন্মদিন, রেফারেল, স্ট্যাম্প ([[CustomerGates]]); চাবি `promotion.update`, কেবল খসড়ায় */
final class PromotionGateController extends Controller implements HasMiddleware
{
    private const KINDS = ['birthday', 'referral', 'stamps'];

    public function __construct(private readonly CustomerGates $gates) {}

    public static function middleware(): array
    {
        return [new Middleware('can:promotion.update')];
    }

    public function store(Request $request, Promotion $promotion): RedirectResponse
    {
        $data = $request->validate([
            'gate' => ['required', 'in:'.implode(',', self::KINDS)],
            'gate_value' => ['required', 'integer', 'min:0', 'max:99999'],
        ]);
        $this->gates->set($promotion, ConditionKind::from($data['gate']), (int) $data['gate_value']);

        return back()->with('saved', __('promotion::gates.saved'));
    }

    public function destroy(Request $request, Promotion $promotion): RedirectResponse
    {
        $data = $request->validate(['gate' => ['required', 'in:'.implode(',', self::KINDS)]]);
        $this->gates->clear($promotion, ConditionKind::from($data['gate']));

        return back()->with('saved', __('promotion::gates.cleared'));
    }
}
