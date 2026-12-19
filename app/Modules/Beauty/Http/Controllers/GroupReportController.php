<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Reports\BeautyGroupReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** ⭐ বিউটি — গ্রুপের এক পাতা ([[BeautyGroupReport]]); চাবি রুটে (beauty.report.view), কোম্পানি ধরে চাবি সেবার ভেতরে */
final class GroupReportController extends Controller
{
    private const MAX_DAYS = 366;

    public function __invoke(Request $request, MenuBuilder $menu, BeautyGroupReport $group): View
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $tz = (string) config('app.timezone');
        $to = filled($data['to'] ?? null) ? CarbonImmutable::createFromFormat('Y-m-d', (string) $data['to'], $tz)->endOfDay() : CarbonImmutable::now($tz)->endOfDay();
        $from = filled($data['from'] ?? null) ? CarbonImmutable::createFromFormat('Y-m-d', (string) $data['from'], $tz)->startOfDay() : $to->startOfMonth();
        if ($from->greaterThan($to) || $from->diffInDays($to) > self::MAX_DAYS) {
            $from = $to->startOfMonth();
        }

        return view('beauty::report.group', ['menu' => $menu->forUser($request->user()), 'from' => $from, 'to' => $to,
            'filters' => \App\Modules\Beauty\Support\BeautyListFilters::group($request, $from->toDateString(), $to->toDateString())] + $group->build($request->user(), $from, $to));
    }
}
