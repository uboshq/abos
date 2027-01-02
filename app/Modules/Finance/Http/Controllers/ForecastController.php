<?php

declare(strict_types=1);

namespace App\Modules\Finance\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Finance\Services\CashForecast;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/** নগদের পূর্বাভাস — মানচিত্র §৮। হিসাব [[CashForecast]]-এ। */
class ForecastController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly CashForecast $forecast,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:finance.forecast.view', only: ['cash', 'scenarios'])];
    }

    public function cash(Request $request): View
    {
        return view('finance::forecast.cash', [
            'menu' => $this->menu->forUser($request->user()),
            'forecast' => $this->forecast->build(),
        ]);
    }

    /** ⭐ তিন দৃশ্যপট, ১৩ সপ্তাহ — অনুমানগুলো পাতার ঠিকানায়, কোথাও জমা থাকে না ([[CashForecast::scenarios()]]) */
    public function scenarios(Request $request): View
    {
        $money = ['nullable', 'numeric', 'regex:/^\d{1,13}(\.\d{1,2})?$/'];
        $percent = ['nullable', 'numeric', 'regex:/^\d{1,3}(\.\d{1,2})?$/', 'max:100'];
        $data = $request->validate([
            'monthly_costs' => $money, 'monthly_sales' => $money,
            'on_time' => ['array'], 'on_time.*' => $percent,
            'overdue' => ['array'], 'overdue.*' => $percent,
            'late' => ['array'], 'late.*' => ['nullable', 'integer', 'min:0', 'max:90'],
            'cost' => ['array'], 'cost.*' => ['nullable', 'numeric', 'regex:/^-?\d{1,3}(\.\d{1,2})?$/', 'min:-100', 'max:500'],
        ]);
        $assumptions = [];

        foreach (CashForecast::SCENARIOS as $name => $start) {
            $assumptions[$name] = [
                'on_time' => (string) ($data['on_time'][$name] ?? $start['on_time']),
                'overdue' => (string) ($data['overdue'][$name] ?? $start['overdue']),
                'late' => (int) ($data['late'][$name] ?? $start['late']),
                'cost' => (string) ($data['cost'][$name] ?? $start['cost']),
            ];
        }

        $costs = (string) ($data['monthly_costs'] ?? $this->forecast->usualMonthlyCosts());
        $sales = (string) ($data['monthly_sales'] ?? '0');

        return view('finance::forecast.scenarios', [
            'menu' => $this->menu->forUser($request->user()),
            'assumptions' => $assumptions,
            'costs' => $costs,
            'sales' => $sales,
            'result' => $this->forecast->scenarios($assumptions, $costs, $sales),
        ]);
    }
}
