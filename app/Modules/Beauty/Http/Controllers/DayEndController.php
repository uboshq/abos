<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Services\DataScope;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\UserDataScope;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Reports\BeautyDayEnd;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ বিউটি — মালিকের দিন-শেষ ([[BeautyDayEnd]]), শাখা আর দিন বেছে এক পর্দায় (CO ১৯ ডিসেম্বর ২০২৬)।
 * ⓘ শাখা কেবল নাগালের ভেতরের ([[DataScope::idsFor()]]); দিন শাখার সময়-অঞ্চলে, আজকের পরের নয়।
 */
final class DayEndController extends Controller implements HasMiddleware
{
    public const KEY = 'beauty.report.day_end';

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:'.self::KEY)];
    }

    public function __invoke(Request $request, BeautyDayEnd $dayEnd, DataScope $scope): View
    {
        $reach = $scope->idsFor($request->user(), UserDataScope::BRANCH);
        $options = Branch::query()->where('company_id', CompanyContext::id())
            ->when($reach !== null, fn ($q) => $q->whereIn('id', $reach))->orderBy('name_en')->get();
        abort_if($options->isEmpty(), 404);

        $data = $request->validate([
            'branch' => ['nullable', 'integer', Rule::in($options->pluck('id')->all())],
            'day' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $here = (int) CompanyContext::branchId();
        $branch = (int) ($data['branch'] ?? ($options->contains('id', $here) ? $here : $options->first()->id));
        $tz = (string) (BranchProfile::query()->where('branch_id', $branch)->value('timezone') ?: config('app.timezone'));
        $today = CarbonImmutable::now($tz)->startOfDay();
        $day = filled($data['day'] ?? null) ? CarbonImmutable::createFromFormat('Y-m-d', (string) $data['day'], $tz)->startOfDay() : $today;
        if ($day->greaterThan($today)) {
            $day = $today;
        }

        return view('beauty::report.day-end', [
            'menu' => $this->menu->forUser($request->user()),
            'branches' => $options->mapWithKeys(fn ($b) => [(int) $b->id => $b->name()])->all(),
            'branch' => $branch, 'day' => $day, 'today' => $today,
            'd' => $dayEnd->for($branch, $day),
            'filters' => \App\Modules\Beauty\Support\BeautyListFilters::dayEnd($request, $options->mapWithKeys(fn ($b) => [(int) $b->id => $b->name()])->all(), $branch, $day->toDateString()),
        ]);
    }
}
