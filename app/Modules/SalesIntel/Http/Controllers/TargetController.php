<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\ListFilter\Facets;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\BudgetLine;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\TargetPlan;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\TargetPace;
use App\Modules\SalesIntel\Services\TargetPlans;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * লক্ষ্য ও বাজেট (নমুনা v3 পর্দা ১০, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ তিন ট্যাব: মাস (লক্ষ্য বনাম এ পর্যন্ত, অর্জন %, দিনের গতিতে মাস শেষে) · বছরের বাজেট (এলাকা × পণ্য × মাস) · সংস্করণ।
 * ⓘ "এ পর্যন্ত" = কেবল অনুমোদিত এন্ট্রির নিট টাকা — লিফটিং প্রাইমারি থেকে ডিস্ট্রিবিউটর ধরে, সেকেন্ডারি SR ধরে।
 * ⓘ পেরোনো দিন: চলতি মাসে আজকের তারিখ, পেরোনো মাসে মাসের দিন, আসছে মাসে গতি নেই।
 * ⛔ লেখা কেবল খসড়া বা সংশোধনে-ফেরত সংস্করণে ([[TargetPlans]]); অনুমোদিত সংস্করণ বদলাতে নতুন সংস্করণ।
 */
final class TargetController implements HasMiddleware
{
    public const TABS = ['month', 'budget', 'versions'];

    public function __construct(private readonly MenuBuilder $menu, private readonly TargetPlans $plans) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.target.manage', only: ['newVersion', 'edit', 'save', 'submit', 'import'])];
    }

    public function index(Request $request): View
    {
        [$year, $month] = $this->period($request);
        $tab = in_array($request->query('tab'), self::TABS, true) ? PhoneInput::text($request, 'tab') : 'month';
        $plan = $request->filled('v')
            ? TargetPlan::query()->where('year', $year)->where('version', (int) $request->query('v'))->first()
            : $this->plans->latest($year);

        $all = collect($plan === null ? [] : $this->monthRows($plan, $year, $month));
        $kinds = $all->pluck('kind')->unique()->mapWithKeys(fn ($k) => [(string) $k => (string) __('sales_intel::target.kind.'.$k)])->all();
        // ⭐ ছাঁকনি — বছর আর মাস আগের চাবিতেই; মাসের ট্যাবে ধরনও
        $kind = PhoneInput::text($request, 'kind');
        if ($tab === 'month' && isset($kinds[$kind])) {
            $all = $all->where('kind', $kind)->values();
        }
        $months = collect(range(1, 12))->mapWithKeys(fn (int $m) => [$m => Carbon::create($year, $m, 1)->locale(app()->getLocale())->translatedFormat('F')])->all();

        $per = PerPage::of();
        $current = LengthAwarePaginator::resolveCurrentPage();
        $budgets = BudgetLine::query()->where('plan_id', $plan->id ?? 0)->where('month', $month);

        return view('sales_intel::target.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tab' => $tab, 'year' => $year, 'month' => $month, 'plan' => $plan,
            // ⓘ মাসের সারি হিসাব করে বানানো (লক্ষ্য + অনুমোদিত বিক্রি), তাই এখানেই পাতা ভাগ; সর্বমোট পুরো মাসের, কেবল এই পাতার নয়
            'rows' => (new LengthAwarePaginator($all->forPage($current, $per)->values(), $all->count(), $per, $current, ['path' => $request->url()]))->withQueryString(),
            'grand' => ['target' => Money::sumOf($all, fn ($r) => $r['target']), 'done' => Money::sumOf($all, fn ($r) => $r['done']),
                'pace' => Money::sumOf($all, fn ($r) => $r['pace'] ?? '0')],
            'budgets' => (clone $budgets)->with(['geoUnit', 'product'])->orderBy('id')->paginate($per)->withQueryString(),
            'budgetTotal' => Money::of((string) (clone $budgets)->sum('amount')),
            'filters' => Facets::panel([
                Facets::number('year', (string) __('sales_intel::target.filter_year'), 2020, 2100, '', (string) $year),
                Facets::one('month', (string) __('sales_intel::target.filter_month'), $months, (string) $month),
                $tab === 'month' && $kinds !== [] ? Facets::pick('kind', (string) __('sales_intel::target.col_kind'), $kinds) : null,
            ], $request),
            'versions' => TargetPlan::query()->where('year', $year)->with('decider:id,name')->orderByDesc('version')->get(),
            'canDecide' => $plan !== null && $plan->status === 'submitted' && $this->user($request)->can('sales_intel.target.approve')
                && (int) $plan->getAttribute('updated_by') !== (int) $this->user($request)->id,
        ]);
    }

    public function newVersion(Request $request): RedirectResponse
    {
        $year = (int) $request->validate(['year' => ['required', 'integer', 'between:2020,2100']])['year'];
        $plan = $this->plans->newVersion($year, $this->user($request), $request->input('note'));

        return redirect()->route('sales_intel.targets.edit', ['plan' => $plan, 'month' => now()->year === $year ? now()->month : 1])
            ->with('saved', __('sales_intel::target.version_made', ['v' => $plan->version]));
    }

    public function edit(Request $request, TargetPlan $plan): View
    {
        $month = max(1, min(12, (int) $request->query('month', now()->month)));

        return view('sales_intel::target.form', [
            'menu' => $this->menu->forUser($request->user()),
            'plan' => $plan, 'month' => $month,
            'targets' => $plan->targets()->where('month', $month)->orderBy('kind')->orderBy('id')->get(),
            'budgets' => $plan->budgets()->where('month', $month)->orderBy('id')->get(),
            'distributors' => Distributor::query()->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($d) => [$d->id => $d->code.' · '.$d->name])->all(),
            'srs' => TeamMember::query()->where('position', 'sr')->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($m) => [$m->id => $m->code.' · '.$m->name])->all(),
            'areas' => GeoUnit::query()->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($g) => [$g->id => $g->code.' · '.$g->name_bn])->all(),
            'products' => Product::query()->where('is_active', true)->orderBy('name_en')->limit(500)->get(['id', 'name_en', 'name_bn', 'code'])
                ->mapWithKeys(fn ($p) => [$p->id => trim(($p->code ? $p->code.' · ' : '').($p->name_bn ?: $p->name_en))])->all(),
        ]);
    }

    public function save(Request $request, TargetPlan $plan): RedirectResponse
    {
        $company = CompanyContext::id();
        // ⓘ ফর্মে কয়েকটা খালি সারি থাকে (জাভাস্ক্রিপ্ট ছাড়াই নতুন সারি) — টাকা খালি সারি বাদ
        $filled = fn (mixed $rows) => array_values(array_filter(is_array($rows) ? $rows : [], fn ($r) => is_array($r) && trim((string) ($r['amount'] ?? '')) !== ''));
        $request->merge(['targets' => $filled($request->input('targets')), 'budgets' => $filled($request->input('budgets'))]);
        $data = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'targets' => ['array', 'max:500'],
            'targets.*.kind' => ['required', Rule::in(['lifting', 'secondary'])],
            'targets.*.distributor_id' => ['nullable', 'required_if:targets.*.kind,lifting', 'integer', Rule::exists('si_distributors', 'id')->where('company_id', $company)],
            'targets.*.sr_member_id' => ['nullable', 'required_if:targets.*.kind,secondary', 'integer', Rule::exists('si_team_members', 'id')->where('company_id', $company)->where('position', 'sr')],
            'targets.*.amount' => ['required', 'numeric', 'min:0', 'max:99999999999999'],
            'budgets' => ['array', 'max:2000'],
            'budgets.*.geo_unit_id' => ['required', 'integer', Rule::exists('si_geo_units', 'id')->where('company_id', $company)],
            'budgets.*.product_id' => ['nullable', 'integer', Rule::exists('inv_products', 'id')->where('company_id', $company)],
            'budgets.*.qty' => ['nullable', 'numeric', 'min:0'],
            'budgets.*.amount' => ['required', 'numeric', 'min:0', 'max:99999999999999'],
        ]);

        $this->plans->saveMonth($plan, (int) $data['month'], array_values($data['targets'] ?? []), array_values($data['budgets'] ?? []), $this->user($request));

        return redirect()->route('sales_intel.targets.edit', ['plan' => $plan, 'month' => $data['month']])->with('saved', __('sales_intel::target.saved'));
    }

    /**
     * ⤒ Excel থেকে আনা — CSV (Excel থেকে "CSV হিসেবে সংরক্ষণ"): ধরন, কোড, মাস, টাকা।
     * ⓘ ধরন lifting হলে কোড ডিস্ট্রিবিউটরের, secondary হলে SR-এর। ⛔ একটা সারি ভুল হলে কিছুই বসে না — কোন সারি, কেন, সব বলা হয়।
     */
    public function import(Request $request, TargetPlan $plan): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $lines = array_map('str_getcsv', file((string) $request->file('file')?->getRealPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
        $distributors = Distributor::query()->pluck('id', 'code');
        $srs = TeamMember::query()->where('position', 'sr')->pluck('id', 'code');

        $byMonth = [];
        $errors = [];
        foreach ($lines as $i => $cells) {
            $cells = array_map(fn ($c) => trim((string) $c, " \t\n\r\0\x0B\u{FEFF}"), $cells);
            if ($i === 0 && ! is_numeric($cells[2] ?? null)) {
                continue; // ⓘ মাথার সারি
            }
            [$kind, $code, $month, $amount] = $cells + [null, null, null, null];
            $id = $kind === 'lifting' ? ($distributors[$code] ?? null) : ($kind === 'secondary' ? ($srs[$code] ?? null) : null);
            if ($id === null || ! ctype_digit((string) $month) || (int) $month < 1 || (int) $month > 12 || ! is_numeric($amount) || bccomp((string) $amount, '0', Money::SCALE) < 0) {
                $errors[] = __('sales_intel::target.import_bad_row', ['row' => $i + 1]);

                continue;
            }
            $byMonth[(int) $month][] = ['kind' => $kind, $kind === 'lifting' ? 'distributor_id' : 'sr_member_id' => (int) $id, 'amount' => (string) $amount];
        }

        if ($errors !== [] || $byMonth === []) {
            throw ValidationException::withMessages(['file' => $errors === [] ? [__('sales_intel::target.import_empty')] : $errors]);
        }

        foreach ($byMonth as $month => $targets) {
            $keep = $plan->budgets()->where('month', $month)->get()->map(fn ($b) => $b->only(['geo_unit_id', 'product_id', 'qty', 'amount']))->all();
            $this->plans->saveMonth($plan, $month, $targets, $keep, $this->user($request));
        }

        return back()->with('saved', __('sales_intel::target.imported', ['count' => array_sum(array_map('count', $byMonth))]));
    }

    public function submit(Request $request, TargetPlan $plan): RedirectResponse
    {
        $this->plans->submit($plan, $this->user($request));

        return redirect()->route('sales_intel.targets.index', ['year' => $plan->year, 'tab' => 'versions'])->with('saved', __('sales_intel::target.submitted'));
    }

    public function decide(Request $request, TargetPlan $plan): RedirectResponse
    {
        $data = $request->validate(['outcome' => ['required', Rule::in(['approved', 'returned', 'rejected'])], 'decision_note' => ['nullable', 'string', 'max:500']]);
        $this->plans->decide($plan, $this->user($request), $data['outcome'], $data['decision_note'] ?? null);

        return redirect()->route('sales_intel.targets.index', ['year' => $plan->year, 'tab' => 'versions'])->with('saved', __('sales_intel::target.decided.'.$data['outcome']));
    }

    /**
     * মাসের সারি — লক্ষ্য, এ পর্যন্ত, অর্জন %, দিনের গতিতে মাস শেষে।
     *
     * @return list<array{kind: string, who: string, territory: string, target: string, done: string, percent: string|null, pace: string|null}>
     */
    private function monthRows(TargetPlan $plan, int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $days = $start->daysInMonth;
        $today = Carbon::today();
        $passed = $start->gt($today) ? 0 : ($start->isSameMonth($today) ? $today->day : $days);
        $until = $start->copy()->day(max(1, min($passed, $days)));

        $done = fn (string $kind, string $column) => Entry::query()->where('kind', $kind)->where('status', 'approved')
            ->whereBetween('entry_date', [$start->toDateString(), $until->toDateString()])
            ->whereNotNull($column)->selectRaw("{$column} AS who, SUM(net_amount) AS total")->groupBy($column)->pluck('total', 'who');
        $lifting = $passed > 0 ? $done('primary', 'distributor_id') : collect();
        $secondary = $passed > 0 ? $done('secondary', 'sr_member_id') : collect();

        $rows = [];
        foreach ($plan->targets()->where('month', $month)->with(['distributor.territory', 'sr.geoUnit'])->orderBy('kind')->orderBy('id')->get() as $line) {
            $soFar = Money::of($line->kind === 'lifting' ? ($lifting[$line->distributor_id] ?? '0') : ($secondary[$line->sr_member_id] ?? '0'));
            $rows[] = [
                'kind' => $line->kind,
                'who' => $line->kind === 'lifting' ? (string) $line->distributor?->name : $line->sr?->name.' (SR)',
                'territory' => (string) ($line->kind === 'lifting' ? $line->distributor?->territory?->name_bn : $line->sr?->geoUnit?->name_bn),
                'target' => (string) $line->amount,
                'done' => bcadd($soFar, '0', Money::SCALE),
                'percent' => TargetPace::achievement($soFar, (string) $line->amount),
                'pace' => $passed > 0 ? TargetPace::monthEnd($soFar, $passed, $days) : null,
            ];
        }

        return $rows;
    }

    /** @return array{0: int, 1: int} বছর, মাস — ঠিকানা থেকে, না থাকলে আজকের */
    private function period(Request $request): array
    {
        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);

        return [$year >= 2020 && $year <= 2100 ? $year : now()->year, $month >= 1 && $month <= 12 ? $month : now()->month];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
