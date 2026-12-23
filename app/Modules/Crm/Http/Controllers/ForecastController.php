<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Contracts\SalesQuotas;
use App\Core\Services\DataScope;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Crm\Models\ForecastCall;
use App\Modules\Crm\Models\ForecastCategory;
use App\Modules\Crm\Models\ForecastFinal;
use App\Modules\Crm\Services\FieldGuard;
use App\Modules\Crm\Services\Forecasts;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\OpportunityStage;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * CRM C6 — বিক্রির পূর্বাভাসের পর্দা। নিয়ম সব [[Forecasts]]-এ; এখানে কেবল কে কী দেখেন আর ফর্ম।
 *
 * ── চাবি দুইটা ──────────────────────────────────────────────────────────
 *   crm.forecast.view    নিজের সারি দেখা, নিজের অনুমান দেওয়া
 *   crm.forecast.manage  সবার সারি, অন্যের অনুমান বদল (কারণসহ), মাস তালা, ধাপের শ্রেণি
 *
 * ⛔ কেবল-দেখার মানুষ অন্যের সারি দেখেন না (বিক্রয়কর্মী নিজেরটা — মালিকের নিয়ম, ২৬ সেপ্টেম্বর), অন্যের নামে অনুমানও দেন না।
 * ⛔ তালা দেওয়া মাসে অনুমান বদলায় না — সার্ভিসই ফেরায়, পর্দা ঘরটাও আঁকে না।
 */
class ForecastController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly Forecasts $forecasts,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.forecast.view'),
            /* ⛔ ঘরের পাহারা (চতুর্থ ফাঁক ২৬) — পূর্বাভাসের পাতা পুরোটাই টাকার অঙ্ক; অঙ্কের চাবি ছাড়া পাহারা চালু থাকলে বন্ধ, ভাগের নাম বাদে */
            new Middleware(static function (Request $request, \Closure $next) {
                abort_unless(app(FieldGuard::class)->seesValue($request->user()), 403, __('crm::fields.forecast_needs_value'));

                return $next($request);
            }, except: ['categories', 'saveCategories']),
            new Middleware('can:crm.forecast.manage', only: ['lock', 'categories', 'saveCategories']),
        ];
    }

    public function index(Request $request): View
    {
        $companyId = (int) CompanyContext::id();
        $month = $this->month($request);
        $me = (int) $request->user()->id;
        $all = $request->user()->can('crm.forecast.manage');

        $figures = $this->forecasts->month($companyId, $month);
        $calls = ForecastCall::query()->where('company_id', $companyId)->whereDate('month', $month->toDateString())
            ->where('category', 'commit')->orderBy('made_at')->orderBy('id')->get();
        $finals = ForecastFinal::query()->where('company_id', $companyId)->whereDate('month', $month->toDateString())->get()->keyBy('user_id');

        $people = collect([...array_keys($figures), ...$calls->pluck('subject_user_id')->all(), ...$finals->keys()->all()])
            ->map(fn ($id) => (int) $id)->unique()
            ->when(! $all, fn ($c) => $c->filter(fn (int $id) => $id === $me)->push($me)->unique())
            ->values();
        $names = User::query()->whereKey($people->all())->pluck('name', 'id');

        /* ⭐ ৪৫ — লক্ষ্য আর অর্জন বিক্রির খাতা থেকে, শাখার দেয়ালে ([[SalesQuotas]]); বিক্রি বন্ধ = null, ঘর দেখায় না */
        $quotas = app(SalesQuotas::class)->month($month->toDateString(),
            app(DataScope::class)->viewBranchIds($request->user()));
        if ($quotas !== null) {
            $people = $people->merge($all ? array_keys($quotas) : [])->map(fn ($id) => (int) $id)->unique()->values();
            $names = User::query()->whereKey($people->all())->pluck('name', 'id');
        }

        $rows = $people->map(function (int $id) use ($figures, $calls, $finals, $names, $quotas) {
            $mine = $calls->where('subject_user_id', $id);
            $quota = $quotas[$id]['quota'] ?? null;
            $achieved = $quotas[$id]['achieved'] ?? '0';

            return [
                'quota' => $quota,
                'achieved' => $achieved,
                'reach_pct' => $quota !== null && bccomp($quota, '0', 4) > 0 ? bcdiv(bcmul($achieved, '100', 4), $quota, 0) : null,
                'user_id' => $id,
                'name' => $names[$id] ?? '-',
                'figures' => $figures[$id] ?? ['won' => 0.0, 'commit' => 0.0, 'best_case' => 0.0, 'pipeline' => 0.0, 'weighted' => 0.0],
                'own' => $mine->filter(fn ($c) => (int) $c->made_by_user_id === $id)->last(),
                'adjusted' => $mine->filter(fn ($c) => (int) $c->made_by_user_id !== $id)->last(),
                'final' => $finals[$id] ?? null,
            ];
        })->sortBy('name')->values();

        return view('crm::forecast.index', [
            'menu' => $this->menu->forUser($request->user()),
            'month' => $month,
            'rows' => $rows,
            'locked' => $finals->isNotEmpty() || $this->forecasts->isLocked($companyId, $month),
            'canManage' => $all,
            'team' => $all ? $this->team() : collect(),
            'hasQuotas' => $quotas !== null,
        ]);
    }

    /**
     * ⭐ দ্বিতীয় ফাঁক ৮ — পণ্য ধরে পাইপলাইন আর পূর্বাভাস। কেবল-দেখার মানুষ নিজের ভাগ; manage চাবিতে সবার, বা একজন বেছে।
     */
    public function byProduct(Request $request): View
    {
        $companyId = (int) CompanyContext::id();
        $month = $this->month($request);
        $all = $request->user()->can('crm.forecast.manage');
        $person = $all ? ($request->integer('person') ?: null) : (int) $request->user()->id;

        $rows = $this->forecasts->byProduct($companyId, $month, $person);
        $names = Product::query()->whereKey(array_keys($rows))->get()->mapWithKeys(fn ($p) => [(int) $p->id => $p->name()]);
        $cols = ['won', 'commit', 'best_case', 'pipeline', 'weighted'];
        $totals = collect($cols)->mapWithKeys(fn (string $c) => [$c => round(array_sum(array_column($rows, $c)), 2)])->all();

        return view('crm::forecast.products', [
            'menu' => $this->menu->forUser($request->user()),
            'month' => $month,
            'rows' => $rows,
            'names' => $names,
            'cols' => $cols,
            'totals' => $totals,
            'canManage' => $all,
            'person' => $person,
            'team' => $all ? $this->team() : collect(),
        ]);
    }

    public function call(Request $request): RedirectResponse
    {
        $me = (int) $request->user()->id;
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'amount' => ['required', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'category' => ['required', Rule::in(['commit', 'best_case'])],
            'subject_user_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $subject = isset($data['subject_user_id']) ? (int) $data['subject_user_id'] : $me;

        /* ⛔ অন্যের নামে কেবল manage চাবিতে, আর কেবল কোম্পানির মানুষের নামে */
        if ($subject !== $me) {
            abort_unless($request->user()->can('crm.forecast.manage'), 403);
            if (! $this->team()->has($subject)) {
                throw ValidationException::withMessages(['subject_user_id' => __('crm::forecast.not_in_team')]);
            }
        }

        try {
            $this->forecasts->call((int) CompanyContext::id(), CarbonImmutable::createFromFormat('Y-m-d', $data['month'].'-01'),
                $subject, (string) $data['amount'], $me, $data['reason'] ?? null, $data['category']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$subject !== $me ? 'reason' : 'amount' => $e->getMessage()]);
        }

        return redirect()->route('crm.forecast.index', ['month' => $data['month']])->with('saved', __('crm::forecast.called'));
    }

    public function lock(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $month = CarbonImmutable::createFromFormat('Y-m-d', $data['month'].'-01')->startOfDay();

        /* ⛔ চলতি বা সামনের মাস তালা নয় — মাস শেষ হলে তবে */
        if (! $month->endOfMonth()->isPast()) {
            throw ValidationException::withMessages(['month' => __('crm::forecast.not_over')]);
        }
        $n = $this->forecasts->lock((int) CompanyContext::id(), $month);

        return redirect()->route('crm.forecast.index', ['month' => $data['month']])
            ->with('saved', $n > 0 ? __('crm::forecast.locked_now', ['n' => $n]) : __('crm::forecast.already_locked'));
    }

    public function categories(Request $request): View
    {
        return view('crm::forecast.categories', [
            'menu' => $this->menu->forUser($request->user()),
            'stages' => OpportunityStage::query()->orderBy('sort_order')->orderBy('id')->get(),
            'chosen' => ForecastCategory::query()->where('company_id', CompanyContext::id())->pluck('category', 'stage_id'),
        ]);
    }

    public function saveCategories(Request $request): RedirectResponse
    {
        $companyId = (int) CompanyContext::id();
        $data = $request->validate([
            'category' => ['array'],
            'category.*' => ['nullable', Rule::in(Forecasts::CATEGORIES)],
        ]);
        $stages = OpportunityStage::query()->pluck('id')->map(fn ($id) => (int) $id)->flip();

        foreach ((array) ($data['category'] ?? []) as $stageId => $category) {
            /* ⛔ অন্য কোম্পানির ধাপ নয় — এই কোম্পানির তালিকায় যা আছে কেবল তা */
            if (! $stages->has((int) $stageId)) {
                continue;
            }
            $category === null || $category === ''
                ? $this->forecasts->clearCategory($companyId, (int) $stageId)
                : $this->forecasts->setCategory($companyId, (int) $stageId, (string) $category);
        }

        return redirect()->route('crm.forecast.categories')->with('saved', __('crm::forecast.saved'));
    }

    private function month(Request $request): CarbonImmutable
    {
        $raw = PhoneInput::text($request, 'month', '');

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $raw) === 1
            ? CarbonImmutable::createFromFormat('Y-m-d', $raw.'-01')->startOfDay()
            : CarbonImmutable::now()->startOfMonth();
    }

    /** কোম্পানির সচল মানুষ যাঁদের পূর্বাভাস দেখার চাবি আছে */
    private function team(): Collection
    {
        return User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (User $u) => $u->can('crm.forecast.view'))
            ->mapWithKeys(fn (User $u) => [(int) $u->id => $u->name]);
    }
}
