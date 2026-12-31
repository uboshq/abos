<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Models\Survey;
use App\Modules\Crm\Models\SurveySetting;
use App\Modules\Crm\Services\Surveys;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * CSAT আর NPS-এর ফল, মাসে — আর জরিপের নিয়ম ([[Surveys]])।
 *
 * ⛔ crm.survey.view: ফল আর কম নম্বরের উত্তর; crm.survey.manage: নিয়ম বদল (চালু/বন্ধ, দেরি, সীমা)।
 */
final class SurveyController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly Surveys $surveys,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.survey.view'),
            new Middleware('can:crm.survey.manage', only: ['saveSettings']),
        ];
    }

    public function index(Request $request): View
    {
        $raw = PhoneInput::text($request, 'month', '');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $raw) === 1
            ? CarbonImmutable::createFromFormat('Y-m-d', $raw.'-01')->startOfDay()
            : CarbonImmutable::now()->startOfMonth();
        $companyId = (int) CompanyContext::id();
        [$from, $to] = [$month->startOfMonth(), $month->endOfMonth()];
        $set = $this->surveys->settings($companyId);
        $lowOf = fn () => Survey::query()->where('company_id', $companyId)->where('status', 'answered')
            ->whereBetween('answered_at', [$from->startOfDay(), $to->endOfDay()])
            ->where(fn ($q) => $q->where(fn ($c) => $c->where('kind', 'csat')->where('score', '<=', $set->csat_low_score))
                ->orWhere(fn ($n) => $n->where('kind', 'nps')->where('score', '<=', $set->nps_low_score)));
        $filters = Columns::set([
            Columns::is('kind', __('crm::survey.kind'), 'kind', ['csat' => 'CSAT', 'nps' => 'NPS']),
        ]);
        $low = $lowOf();
        $filters = $filters->plus(Standard::facets($lowOf(), dates: 'created_at', branch: 'branch_id'));
        $filters->apply($low, $request);

        return view('crm::survey.index', [
            'menu' => $this->menu->forUser($request->user()),
            'ym' => $month->format('Y-m'),
            'nps' => $this->surveys->nps($companyId, $from, $to),
            'csat' => $this->surveys->csat($companyId, $from, $to),
            // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — ধরন প্যানেলে (গোনাসহ), সাজানো, পাতা
            'filters' => Panel::of($filters, $lowOf, $request),
            'low' => ListSort::apply($low, $request, ['newest' => ['answered_at', 'desc'], 'oldest' => ['answered_at', 'asc']])
                ->paginate(PerPage::of())->withQueryString(),
            'settings' => $set,
            'canManage' => $request->user()->can('crm.survey.manage'),
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'csat_enabled' => ['nullable', 'boolean'],
            'csat_delay_hours' => ['required', 'integer', 'between:0,168'],
            'csat_low_score' => ['required', 'integer', 'between:1,4'],
            'nps_enabled' => ['nullable', 'boolean'],
            'nps_active_days' => ['required', 'integer', 'between:7,365'],
            'nps_per_year' => ['required', 'integer', 'between:1,4'],
            'nps_low_score' => ['required', 'integer', 'between:0,8'],
            'fatigue_days' => ['required', 'integer', 'between:1,365'],
            'expires_days' => ['required', 'integer', 'between:1,60'],
        ]);
        $data['csat_enabled'] = (bool) ($data['csat_enabled'] ?? false);
        $data['nps_enabled'] = (bool) ($data['nps_enabled'] ?? false);
        SurveySetting::query()->updateOrCreate(['company_id' => (int) CompanyContext::id()], $data);

        return back()->with('saved', __('crm::survey.saved'));
    }
}
