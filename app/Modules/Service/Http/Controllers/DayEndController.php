<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Service\Services\DayEnd;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ৮৯ — কাউন্টারের দিনশেষের পাতা ([[DayEnd]]); শুধু পড়া, অনুমতি service.report.view, হেডারের শাখা মানে।
 */
final class DayEndController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.report.view')];
    }

    public function __invoke(Request $request, DayEnd $dayEnd): View
    {
        $request->validate(['day' => ['nullable', 'date', 'before_or_equal:today']]);
        $day = $request->filled('day') ? Carbon::parse(PhoneInput::moment($request->query('day')) ?? 'now') : Carbon::today();

        return view('service::report.day', ['menu' => $this->menu->forUser($request->user()), 'eod' => $dayEnd->for($day)]);
    }
}
