<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Services\HappyHours;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/** ⭐ হ্যাপি আওয়ার বসানো/সরানো ([[HappyHours]]); চাবি `promotion.update` — ধাপ আর সুযোগ-সারির মতোই */
final class PromotionHoursController extends Controller implements HasMiddleware
{
    public function __construct(private readonly HappyHours $hours) {}

    public static function middleware(): array
    {
        return [new Middleware('can:promotion.update')];
    }

    public function store(Request $request, Promotion $promotion): RedirectResponse
    {
        $data = $request->validate([
            'from_time' => ['required', 'date_format:H:i'],
            'to_time' => ['required', 'date_format:H:i'],
            'weekdays' => ['nullable', 'array'],
            'weekdays.*' => ['integer', 'between:1,7'],
        ]);
        $this->hours->set($promotion, $data['from_time'], $data['to_time'], array_map('intval', $data['weekdays'] ?? []));

        return back()->with('saved', __('promotion::hours.saved'));
    }

    public function destroy(Promotion $promotion): RedirectResponse
    {
        $this->hours->clear($promotion);

        return back()->with('saved', __('promotion::hours.cleared'));
    }
}
