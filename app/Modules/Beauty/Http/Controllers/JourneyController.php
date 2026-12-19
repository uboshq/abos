<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\ListFilter\Panel;
use App\Core\Services\DataScope;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\UserDataScope;
use App\Modules\Beauty\Journey\SpaJourney;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Support\BranchWall;
use App\Modules\Beauty\Support\Lists\JourneyListFilters;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ বিউটি — স্পা-দিনের যাত্রাপথ ([[SpaJourney]]; পরিকল্পনা §13-94):
 *   - অতিথির "আজকের পথ" — ছাপার/পর্দার এক পাতা: কখন, কোন রুমে, কে করবেন;
 *   - ডেস্কের "এখন কোথায়" — শাখার আজকের প্রতিটা যাত্রা, চলতি ধাপ আর পরেরটা।
 * ⓘ কেবল পড়া; শাখা নাগালের ভেতরের, বুকিং দেখার চাবিতে।
 */
final class JourneyController extends Controller implements HasMiddleware
{
    public const KEY = 'beauty.appointment.view';

    public function __construct(private readonly MenuBuilder $menu, private readonly SpaJourney $journey) {}

    public static function middleware(): array
    {
        return [new Middleware('can:'.self::KEY)];
    }

    public function show(Request $request, Appointment $appointment): View
    {
        BranchWall::guard($request->user(), (int) $appointment->branch_id);
        $steps = $this->journey->steps($appointment);
        abort_if($steps === [], 404);

        return view('beauty::journey.show', [
            'menu' => $this->menu->forUser($request->user()),
            'appointment' => $appointment, 'steps' => $steps,
            'guest' => $appointment->customer_id ? Customer::query()->find($appointment->customer_id)?->name() : null,
            'branch' => Branch::query()->find($appointment->branch_id)?->name(),
        ]);
    }

    public function desk(Request $request, DataScope $scope): View
    {
        $reach = $scope->idsFor($request->user(), UserDataScope::BRANCH);
        $options = Branch::query()->where('company_id', CompanyContext::id())
            ->when($reach !== null, fn ($q) => $q->whereIn('id', $reach))->orderBy('name_en')->get();
        abort_if($options->isEmpty(), 404);
        $data = $request->validate(['branch' => ['nullable', 'integer', Rule::in($options->pluck('id')->all())]]);
        $here = (int) CompanyContext::branchId();
        $branch = (int) ($data['branch'] ?? ($options->contains('id', $here) ? $here : $options->first()->id));

        $all = $this->journey->today($branch);
        $guests = Customer::query()->whereIn('id', collect($all)->pluck('appointment.customer_id')->filter()->unique()->all() ?: [0])->get()->keyBy('id');
        // ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026) — শাখা প্যানেলে, অবস্থা আর খোঁজা সারিতে ([[JourneyListFilters]])
        $branchNames = $options->mapWithKeys(fn ($b) => [(int) $b->id => $b->name()])->all();
        $filters = JourneyListFilters::set($branchNames, $branch);
        $counts = ['now' => count(array_filter($all, fn ($j) => $j['current'] !== null)),
            'waiting' => count(array_filter($all, fn ($j) => $j['current'] === null && $j['next'] !== null))];
        $all = JourneyListFilters::keep($all, $request, $guests);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $per = 50;
        $rows = new LengthAwarePaginator(array_map(fn ($j) => (object) $j, array_slice($all, ($page - 1) * $per, $per)), count($all), $per, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        return view('beauty::journey.desk', [
            'menu' => $this->menu->forUser($request->user()),
            'branches' => $branchNames, 'branch' => $branch,
            'rows' => $rows, 'guests' => $guests, 'counts' => $counts,
            'filters' => Panel::plain($filters, $request), 'q' => trim((string) $request->query('q', '')),
        ]);
    }
}
