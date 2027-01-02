<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\Facets;
use App\Core\ListFilter\FindBox;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\IncentivePayout;
use App\Modules\SalesIntel\Models\IncentiveRule;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\IncentiveRun;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ইনসেনটিভের নিয়ম আর হিসাব (নমুনা v3 পর্দা ১১, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ ট্যাব: চালু (আজ সময়ের ভিতরে) · শেষ (সময় পেরিয়েছে বা বন্ধ) · হিসাব (মাস বেছে চালানো, আর ফল)।
 * ⓘ কার্টনের নিয়মে কার্টনের পিস পণ্যের সবচেয়ে বড় প্যাক থেকে আগে থেকে বসানো (EntryController-এর একই উৎস), বদলানো যায়।
 * ⛔ সূত্র একটাই ([[IncentiveCalculator]]), হিসাব কেবল অনুমোদিত এন্ট্রি থেকে ([[IncentiveRun]])।
 */
final class IncentiveController implements HasMiddleware
{
    public const TABS = ['active', 'ended', 'calc'];

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.incentive.manage', only: ['create', 'store', 'edit', 'update', 'calculate'])];
    }

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? PhoneInput::text($request, 'tab') : 'active';
        $today = Carbon::today()->toDateString();
        $month = $this->month($request);

        $active = fn ($q) => $q->where('is_active', true)->where('ends_on', '>=', $today);
        $rules = IncentiveRule::query()->with('product')
            ->when($tab === 'active', $active)
            ->when($tab === 'ended', fn ($q) => $q->where(fn ($w) => $w->where('is_active', false)->orWhere('ends_on', '<', $today)))
            ->orderByDesc('starts_on')->orderBy('name');
        $paid = IncentivePayout::query()->with('rule')
            ->where('period_from', $month->toDateString())->where('period_to', $month->copy()->endOfMonth()->toDateString());

        // ⭐ ছাঁকনি — নিয়মের ট্যাবে ধরন আর হিসাবের ভিত্তি, হিসাবের ট্যাবে মাস (আগের চাবি `month`) আর কে পাবে
        $names = fn (string $key, array $values): array => array_combine($values, array_map(fn (string $v): string => (string) __('sales_intel::incentive.'.$key.'.'.$v), $values));
        $filters = Columns::set($tab === 'calc' ? [
            Facets::month('month', (string) __('sales_intel::incentive.col_period'), $month->format('Y-m')),
            Columns::is('payee', (string) __('sales_intel::incentive.col_payee'), 'payee_type', $names('payee', IncentiveRule::PAYEES)),
        ] : [
            Columns::is('type', (string) __('sales_intel::incentive.col_type'), 'type', $names('type', IncentiveRule::TYPES)),
            Columns::is('base', (string) __('sales_intel::incentive.col_base'), 'base', $names('base', IncentiveRule::BASES)),
        ]);
        $whole = $tab === 'calc' ? clone $paid : clone $rules;
        // ⛔ দুই ট্যাব দুই টেবিল — নিয়মের ঘর (পণ্য, চালু/বন্ধ) হিসাবের সারিতে নেই; একসাথে লিখলে হিসাবের ট্যাব ৫০০ দিত (৩১ ডিসেম্বর ২০২৬)
        $filters = $filters->plus($tab === 'calc'
            ? Standard::facets(clone $paid, of: ['rule_id'], by: 'calculated_by')
            : Standard::facets(clone $rules, dates: 'starts_on', active: 'is_active', of: ['product_id'], by: 'created_by'));
        $filters->apply($tab === 'calc' ? $paid : $rules, $request);

        $payoutTotal = $tab === 'calc' ? (string) (clone $paid)->sum('paid') : '0';
        $payouts = $tab !== 'calc' ? null : $paid->orderByDesc('paid')->tap(fn ($q) => FindBox::offer($q, ['rule']))->paginate(PerPage::of())->withQueryString();

        return view('sales_intel::incentive.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tab' => $tab,
            'month' => $month,
            'rules' => $tab === 'calc' ? null : $rules->tap(fn ($q) => FindBox::offer($q, ['name', 'product']))->paginate(PerPage::of())->withQueryString(),
            'counts' => [
                'active' => IncentiveRule::query()->tap($active)->count(),
                'ended' => IncentiveRule::query()->where(fn ($w) => $w->where('is_active', false)->orWhere('ends_on', '<', $today))->count(),
            ],
            'payouts' => $payouts,
            'payoutTotal' => $payoutTotal,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'names' => $payouts === null ? [] : $this->payeeNames(collect($payouts->items())),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new IncentiveRule([
            'type' => 'per_pieces', 'base' => 'secondary', 'payees' => ['sr'], 'is_active' => true,
            'starts_on' => now()->startOfMonth(), 'ends_on' => now()->endOfMonth(),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $rule = new IncentiveRule;
        $rule->fill($this->validated($request))->save();

        return redirect()->route('sales_intel.incentives.index')->with('saved', __('sales_intel::message.saved', ['name' => $rule->name]));
    }

    public function edit(Request $request, IncentiveRule $rule): View
    {
        return $this->form($request, $rule);
    }

    public function update(Request $request, IncentiveRule $rule): RedirectResponse
    {
        $rule->fill($this->validated($request))->save();

        return redirect()->route('sales_intel.incentives.index')->with('saved', __('sales_intel::message.saved', ['name' => $rule->name]));
    }

    /** একটা মাসের হিসাব — সেই মাসে চালু সব নিয়ম; আবার চালালে একই সারি বদলায় */
    public function calculate(Request $request, IncentiveRun $run): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $month = $this->month($request);
        $end = $month->copy()->endOfMonth();

        $rules = IncentiveRule::query()->where('is_active', true)
            ->where('starts_on', '<=', $end->toDateString())->where('ends_on', '>=', $month->toDateString())->get();

        $made = 0;
        $skipped = [];
        foreach ($rules as $rule) {
            // ⓘ নিয়মের সময় আর মাসের যেটুকু মেলে, কেবল সেটুকু
            $from = $rule->starts_on->greaterThan($month) ? $rule->starts_on : $month;
            $to = $rule->ends_on->lessThan($end) ? $rule->ends_on : $end;
            $made += count($run->calculate($rule, $from->copy(), $to->copy()->startOfDay(), $user));
            $skipped = [...$skipped, ...$run->skipped];
        }

        return redirect()->route('sales_intel.incentives.index', ['tab' => 'calc', 'month' => $month->format('Y-m')])
            ->with('saved', __('sales_intel::incentive.calculated', ['rules' => $rules->count(), 'rows' => $made]))
            ->with('warning', $skipped === [] ? null : implode(' · ', array_unique($skipped)));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $company = CompanyContext::id();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(IncentiveRule::TYPES)],
            'base' => ['required', Rule::in(IncentiveRule::BASES)],
            'payees' => ['required', 'array', 'min:1'],
            'payees.*' => [Rule::in(IncentiveRule::PAYEES)],
            'product_id' => ['nullable', 'required_if:type,per_carton', 'integer', Rule::exists('inv_products', 'id')->where('company_id', $company)],
            // ⓘ কার্টনে খালি রাখলে পণ্যের সবচেয়ে বড় প্যাক থেকে নেওয়া হয় (নিচে)
            'group_size' => ['nullable', 'required_if:type,per_pieces', 'numeric', 'gt:0', 'max:9999999'],
            'rate' => ['nullable', 'required_unless:type,target_steps', 'numeric', 'min:0', 'max:99999999999'],
            'steps' => ['nullable', 'required_if:type,target_steps', 'array', 'max:10'],
            'steps.*.at' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'steps.*.amount' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
            'cap' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $steps = collect($data['steps'] ?? [])->filter(fn ($s) => ($s['at'] ?? '') !== '' && ($s['amount'] ?? '') !== '')
            ->map(fn ($s) => [Money::of($s['at']), Money::of($s['amount'])])
            ->sort(fn ($a, $b) => bccomp($a[0], $b[0], Money::SCALE))->values()->all();

        if ($data['type'] === 'per_carton' && trim((string) ($data['group_size'] ?? '')) === '') {
            $data['group_size'] = DB::table('inv_product_units')->where('company_id', $company)->where('is_active', true)
                ->where('product_id', (int) $data['product_id'])->max('factor');
            if ($data['group_size'] === null || bccomp((string) $data['group_size'], '0', Money::SCALE) <= 0) {
                throw ValidationException::withMessages(['group_size' => __('sales_intel::incentive.no_carton')]);
            }
        }

        if ($data['type'] === 'target_steps') {
            if ($steps === []) {
                throw ValidationException::withMessages(['steps' => __('sales_intel::incentive.steps_needed')]);
            }
            // ⛔ উঁচু ধাপে টাকা কম নয় — নাহলে বেশি অর্জনে কম ইনসেনটিভ হত
            foreach ($steps as $i => $step) {
                if ($i > 0 && bccomp($step[1], $steps[$i - 1][1], Money::SCALE) < 0) {
                    throw ValidationException::withMessages(['steps' => __('sales_intel::incentive.steps_must_rise')]);
                }
            }
        }

        return [
            'name' => $data['name'], 'type' => $data['type'], 'base' => $data['base'],
            'payees' => array_values(array_intersect(IncentiveRule::PAYEES, $data['payees'])),
            'product_id' => $data['product_id'] ?? null,
            'group_size' => $data['type'] === 'target_steps' ? null : Money::of($data['group_size']),
            'rate' => $data['type'] === 'target_steps' ? null : Money::of($data['rate']),
            'steps' => $data['type'] === 'target_steps' ? $steps : null,
            'cap' => ($data['cap'] ?? '') === '' ? null : Money::of($data['cap']),
            'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'],
            'is_active' => $request->boolean('is_active'),
        ];
    }

    private function form(Request $request, IncentiveRule $rule): View
    {
        $products = Product::query()->where('is_active', true)->orderBy('name_en')->limit(500)->get(['id', 'name_en', 'name_bn', 'code']);

        return view('sales_intel::incentive.form', [
            'menu' => $this->menu->forUser($request->user()),
            'rule' => $rule,
            'products' => $products->mapWithKeys(fn ($p) => [$p->id => trim(($p->code ? $p->code.' · ' : '').($p->name_bn ?: $p->name_en))])->all(),
            // ⓘ প্রতি পণ্যের সবচেয়ে বড় প্যাক (কার্টন) — কার্টনের নিয়মে আগে থেকে বসাতে
            'cartons' => DB::table('inv_product_units')->where('company_id', CompanyContext::id())->where('is_active', true)
                ->whereIn('product_id', $products->pluck('id'))->selectRaw('product_id, MAX(factor) AS size')->groupBy('product_id')
                ->pluck('size', 'product_id')->map(fn ($s) => rtrim(rtrim((string) $s, '0'), '.'))->all(),
        ]);
    }

    private function month(Request $request): Carbon
    {
        $raw = PhoneInput::text($request, 'month', PhoneInput::posted($request, 'month', now()->format('Y-m')));

        // ⓘ রিপোর্টের অঙ্ক থেকে এলে পুরো তারিখ (YYYY-MM-DD) — মাসটুকুই নেওয়া
        $raw = preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1 ? substr($raw, 0, 7) : $raw;

        return preg_match('/^\d{4}-\d{2}$/', $raw) === 1 ? Carbon::createFromFormat('Y-m-d', $raw.'-01')->startOfDay() : now()->startOfMonth();
    }

    /**
     * @param  Collection<int, IncentivePayout>  $rows
     * @return array<string, string> "ধরন:id" → নাম
     */
    private function payeeNames(Collection $rows): array
    {
        $out = [];
        $members = TeamMember::query()->whereIn('id', $rows->whereIn('payee_type', ['sr', 'am'])->pluck('payee_id'))->pluck('name', 'id');
        $distributors = Distributor::query()->whereIn('id', $rows->where('payee_type', 'distributor')->pluck('payee_id'))->pluck('name', 'id');
        foreach ($rows as $r) {
            $out[$r->payee_type.':'.$r->payee_id] = (string) ($r->payee_type === 'distributor' ? ($distributors[$r->payee_id] ?? '—') : ($members[$r->payee_id] ?? '—'));
        }

        return $out;
    }
}
