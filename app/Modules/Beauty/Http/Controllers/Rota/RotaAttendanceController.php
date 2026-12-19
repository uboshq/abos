<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Rota;

use App\Core\Services\DataScope;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\UserDataScope;
use App\Modules\Beauty\Rota\RotaAttendance;
use App\Modules\Beauty\Support\BranchClock;
use App\Modules\Beauty\Support\OtherModules;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ বিউটি — রোস্টার বনাম হাজিরা ([[RotaAttendance]]; পরিকল্পনা §13-58): শাখা আর সময় (৩১ দিন পর্যন্ত, আজকের পরের নয়) বেছে
 *   প্রতিটা শিফটের পাশে HR-এর হাজিরা। হাজিরা কর্মীর ব্যক্তিগত তথ্য — তাই রোস্টার বানানোর চাবি লাগে, দেখার নয়।
 */
final class RotaAttendanceController extends Controller implements HasMiddleware
{
    public const KEY = 'beauty.rota.manage';

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:'.self::KEY)];
    }

    public function __invoke(Request $request, RotaAttendance $attendance, DataScope $scope): View
    {
        // ⓘ HR বন্ধ থাকলে পাতাই নেই — হাজিরা কেবল HR-এর (CO ১৯ ডিসেম্বর)
        abort_unless(OtherModules::on('hr'), 404);
        $reach = $scope->idsFor($request->user(), UserDataScope::BRANCH);
        $options = Branch::query()->where('company_id', CompanyContext::id())
            ->when($reach !== null, fn ($q) => $q->whereIn('id', $reach))->orderBy('name_en')->get();
        abort_if($options->isEmpty(), 404);
        $data = $request->validate([
            'branch' => ['nullable', 'integer', Rule::in($options->pluck('id')->all())],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'outcome' => ['nullable', Rule::in(RotaAttendance::OUTCOMES)],
        ]);
        $here = (int) CompanyContext::branchId();
        $branch = (int) ($data['branch'] ?? ($options->contains('id', $here) ? $here : $options->first()->id));
        $tz = BranchClock::zone($branch);
        $today = BranchClock::today($branch);
        $to = filled($data['to'] ?? null) ? CarbonImmutable::createFromFormat('Y-m-d', (string) $data['to'], $tz)->startOfDay() : $today;
        $to = $to->greaterThan($today) ? $today : $to;
        $from = filled($data['from'] ?? null) ? CarbonImmutable::createFromFormat('Y-m-d', (string) $data['from'], $tz)->startOfDay() : $to->startOfWeek();
        if ($from->greaterThan($to)) {
            $from = $to;
        }
        if ($from->lessThan($to->subDays(30))) {
            $from = $to->subDays(30);
        }

        $all = $attendance->between($branch, $from, $to);
        $counts = array_count_values(array_column($all, 'outcome'));
        $rows = array_values(array_filter($all, fn ($r) => ($data['outcome'] ?? null) === null || $r['outcome'] === $data['outcome']));
        $per = PerPage::of();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $paged = new LengthAwarePaginator(array_map(fn ($r) => (object) $r, array_slice($rows, ($page - 1) * $per, $per)), count($rows), $per, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        return view('beauty::rota.attendance', [
            'menu' => $this->menu->forUser($request->user()),
            'branches' => $options->mapWithKeys(fn ($b) => [(int) $b->id => $b->name()])->all(),
            'branch' => $branch, 'from' => $from, 'to' => $to, 'today' => $today, 'outcome' => $data['outcome'] ?? null,
            'rows' => $paged, 'counts' => $counts, 'lateMinutes' => array_sum(array_column($all, 'late_minutes')),
            'filters' => \App\Modules\Beauty\Support\BeautyListFilters::attendance($request, $options->mapWithKeys(fn ($b) => [(int) $b->id => $b->name()])->all(), $branch, $from->toDateString(), $to->toDateString()),
        ]);
    }
}
