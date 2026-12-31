<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Commission;

use App\Core\Concerns\GrandTotals;
use App\Core\Engines\Commission\CommissionEngine;
use App\Core\Engines\Commission\CommissionRefused;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\DataScope;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\Commission\CommissionPlan;
use App\Modules\Beauty\Models\Commission\PayTerm;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Support\BeautyListFilters;
use App\Modules\Beauty\Support\BeautyLists;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ বিউটি কমিশন — পর্দা ([[CommissionEngine]] ছাড়া কিছু লেখে না):
 *   মাসের সারাংশ (কর্মী ধরে), মাস বন্ধ, অনুমোদন; কর্মীর বিবরণী (কাজের তালিকা, ছাপা — সইয়ের ঘরসহ) আর ফ্রিল্যান্সারের নিষ্পত্তি;
 *   পরিকল্পনা আর কর্মীর হার। ⓘ view_own: কর্মী কেবল নিজের সারি (bw_professionals.user_id), ফোনেও।
 */
final class CommissionController extends Controller implements HasMiddleware
{
    use GrandTotals;

    public function __construct(private readonly MenuBuilder $menu, private readonly CommissionEngine $engine) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:beauty.commission.approve', only: ['close', 'approve', 'settle', 'collectRent', 'plans', 'storePlan', 'updatePlan', 'storeTerms']),
        ];
    }

    public function index(Request $request): View
    {
        $all = $this->seesAll($request);
        $period = $this->period($request);
        $own = $all ? null : $this->ownIds($request);
        $branches = Branch::query()->whereIn('id', app(DataScope::class)->viewBranchIds($request->user())
            ?? Branch::query()->pluck('id')->all())->orderBy('name_en')->get()->mapWithKeys(fn ($b) => [(int) $b->id => $b->name()])->all();
        $set = BeautyListFilters::commission($period, $branches);
        // ⓘ সংখ্যা গোনে কমিশনের সারি ধরে (মানুষ ধরে নয়) — দলবাঁধা কোয়েরিতে COUNT ভুল বলে
        $base = fn () => CommissionLine::query()->where('period', $period)->when($own !== null, fn ($q) => $q->whereIn('professional_id', $own));
        $rows = $base();
        $set->apply($rows, $request);
        $rows->groupBy('professional_id')
            ->selectRaw("professional_id,
                COALESCE(SUM(CASE WHEN source IN ('service', 'product') THEN amount ELSE 0 END), 0) as sales,
                COALESCE(SUM(CASE WHEN source IN ('tier', 'target', 'rebook') THEN amount ELSE 0 END), 0) as bonus,
                COALESCE(SUM(CASE WHEN source = 'tip' THEN amount ELSE 0 END), 0) as tips,
                COALESCE(SUM(CASE WHEN source = 'freelance' THEN amount ELSE 0 END), 0) as freelance,
                COALESCE(SUM(CASE WHEN source = 'rent' THEN amount ELSE 0 END), 0) as rent,
                COALESCE(SUM(amount), 0) as total,
                SUM(CASE WHEN state = 'open' THEN 1 ELSE 0 END) as open_lines")
            ->orderBy('professional_id');
        $grand = $this->grandTotals($rows, ['sales' => 't.sales', 'bonus' => 't.bonus', 'tips' => 't.tips', 'freelance' => 't.freelance', 'rent' => 't.rent', 'total' => 't.total']);
        $page = $rows->paginate(PerPage::of())->withQueryString();
        $people = Professional::query()->whereIn('id', $page->getCollection()->pluck('professional_id'))->get(['id', 'display_name', 'engagement'])->keyBy('id');

        // ⓘ মাসের লক্ষ্য কতটা হলো — মাস বন্ধের একই মাপে ([[CommissionEngine::target()]])
        $targets = $page->getCollection()->mapWithKeys(fn ($r): array => [(int) $r->professional_id => $this->engine->target((int) $r->professional_id, $period)])->all();

        return view('beauty::commission.index', ['menu' => $this->menu->forUser($request->user()), 'period' => $period, 'rows' => $page,
            'filters' => Panel::of($set, $base, $request),
            'grand' => $grand, 'people' => $people, 'all' => $all, 'targets' => $targets]);
    }

    public function statement(Request $request, Professional $professional): View
    {
        abort_unless($this->seesAll($request) || in_array((int) $professional->id, $this->ownIds($request), true), 403);
        $period = $this->period($request);
        $set = BeautyListFilters::statement($period);
        $base = fn () => CommissionLine::query()->where('professional_id', $professional->id)->where('period', $period);
        $lines = $base();
        $set->apply($lines, $request);
        $lines->orderBy('id');
        $grand = $this->grandTotals($lines, ['base' => 't.base', 'amount' => 't.amount']);
        $freelance = $professional->engagement === 'freelance';
        $renter = $professional->engagement === 'chair_rental';
        // ⓘ খাতায় তোলা ভাড়া − আদায় (সব মাস মিলিয়ে) — ধনাত্মক মানে বাকি
        $rentDue = $renter ? bcmul('-1', (string) (CommissionLine::query()->where('professional_id', $professional->id)->where('source', 'rent')->whereNotNull('accrual_ref')
            ->selectRaw('COALESCE(SUM(amount), 0) as a')->value('a') ?? '0'), 4) : null;
        $due = $freelance ? CommissionLine::query()->where('professional_id', $professional->id)->where('source', 'freelance')->whereNull('payroll_ref')
            ->selectRaw('COALESCE(SUM(amount), 0) as a')->value('a') : null;
        $data = ['menu' => $this->menu->forUser($request->user()), 'professional' => $professional, 'period' => $period, 'grand' => $grand,
            'own' => $this->engine->own((int) $professional->id, $period), 'freelance' => $freelance, 'due' => $due !== null ? bcadd((string) $due, '0', 4) : null,
            'renter' => $renter, 'rentDue' => $rentDue,
            'accounts' => ($freelance || $renter) && $request->user()?->can('beauty.commission.approve') ? app(VoucherService::class)->moneyAccounts() : collect()];
        if ($request->boolean('print')) {
            return view('beauty::commission.print', $data + ['lines' => $lines->get()]);
        }

        return view('beauty::commission.statement', $data + ['lines' => $lines->paginate(PerPage::of())->withQueryString(),
            'filters' => Panel::of($set, $base, $request)]);
    }

    public function close(Request $request): RedirectResponse
    {
        $period = $this->period($request);
        $made = $this->engine(fn () => $this->engine->closePeriod($period));

        return redirect()->route('beauty.commission.index', ['period' => $period])->with('saved', __('beauty::commission.m.closed', ['n' => $made]));
    }

    public function approve(Request $request): RedirectResponse
    {
        $period = $this->period($request);
        $pro = $request->integer('professional_id') ?: null;
        $n = $this->engine(fn () => $this->engine->approve($period, $pro, $request->user()?->id));

        return redirect()->route('beauty.commission.index', ['period' => $period])->with('saved', __('beauty::commission.m.approved', ['n' => $n]));
    }

    public function settle(Request $request, Professional $professional): RedirectResponse
    {
        $data = $request->validate(['money_account_id' => ['required', 'integer']]);
        $paid = $this->engine(fn () => $this->engine->settleFreelance((int) $professional->id, CarbonImmutable::now(), (int) $data['money_account_id'], $request->user()?->id));

        return redirect()->route('beauty.commission.statement', ['professional' => $professional->id, 'period' => $this->period($request)])
            ->with('saved', __('beauty::commission.m.settled', ['net' => Money::format($paid['net']), 'wht' => Money::format($paid['wht'])]));
    }

    /** চেয়ার-ভাড়াটের কাছ থেকে ভাড়া আদায় ([[CommissionEngine::collectRent()]]) */
    public function collectRent(Request $request, Professional $professional): RedirectResponse
    {
        $data = $request->validate(['money_account_id' => ['required', 'integer'], 'amount' => ['required', 'numeric', 'gt:0', 'max:999999999']]);
        $got = $this->engine(fn () => $this->engine->collectRent((int) $professional->id, (string) $data['amount'], (int) $data['money_account_id'], $request->user()?->id));

        return redirect()->route('beauty.commission.statement', ['professional' => $professional->id, 'period' => $this->period($request)])
            ->with('saved', __('beauty::commission.m.rent_collected', ['amount' => Money::format($got['amount']), 'due' => Money::format($got['due_after'])]));
    }

    public function plans(Request $request): View
    {
        $set = BeautyListFilters::rates();
        $q = trim(PhoneInput::text($request, 'q', ''));
        $base = fn () => Professional::query()->where('active', true)->when($q !== '', fn ($w) => $w->where('display_name', 'like', '%'.$q.'%'));
        $people = $base();
        $set = $set->plus(Standard::facets($base(), dates: 'created_at', active: 'active'));
        $set->apply($people, $request);
        $sort = BeautyLists::sort($people, $request, ['name' => fn ($w) => $w->orderBy('display_name'), 'recent' => fn ($w) => $w->orderByDesc('id')]);

        return view('beauty::commission.plans', ['menu' => $this->menu->forUser($request->user()), 'sort' => $sort,
            'plans' => CommissionPlan::query()->orderBy('name')->get(), 'filters' => Panel::of($set, $base, $request),
            'people' => $people->paginate(PerPage::of(), ['id', 'public_id', 'display_name', 'engagement'])->withQueryString(),
            'terms' => PayTerm::query()->get()->keyBy('professional_id')]);
    }

    public function storePlan(Request $request): RedirectResponse
    {
        CommissionPlan::query()->create(['name' => $request->validate(['name' => ['required', 'string', 'max:120']])['name'], 'rules' => $this->rules($request), 'active' => true]);

        return redirect()->route('beauty.commission.plans')->with('saved', __('beauty::commission.m.plan_saved'));
    }

    public function updatePlan(Request $request, CommissionPlan $plan): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'active' => ['nullable', 'boolean']]);
        // ⓘ সেবা ধরে নিয়ম (per_service) এই ফর্মে নেই — আগেরটা থাকে
        $rules = $this->rules($request) + array_intersect_key((array) $plan->rules, ['per_service' => 1]);
        $plan->update(['name' => $data['name'], 'rules' => $rules, 'active' => (bool) ($data['active'] ?? false)]);

        return redirect()->route('beauty.commission.plans')->with('saved', __('beauty::commission.m.plan_saved'));
    }

    public function storeTerms(Request $request): RedirectResponse
    {
        $money = ['nullable', 'regex:/^\d{1,14}(\.\d{1,4})?$/'];
        $data = $request->validate([
            'professional_id' => ['required', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', CompanyContext::id())],
            'plan_id' => ['nullable', 'integer', Rule::exists('bw_commission_plans', 'id')->where('company_id', CompanyContext::id())],
            'rent_amount' => $money,
            'freelance_percent' => ['nullable', 'regex:/^\d{1,3}(\.\d{1,4})?$/', 'lte:100'],
            'service_percent' => ['nullable', 'regex:/^\d{1,3}(\.\d{1,4})?$/', 'lte:100'],
        ]);
        DB::transaction(function () use ($data): void {
            $term = PayTerm::query()->lockForUpdate()->firstOrNew(['professional_id' => (int) $data['professional_id']]);
            $own = (array) ($term->rules ?? []);
            if (filled($data['service_percent'] ?? null)) {
                $own['service'] = ['type' => 'percent', 'value' => (string) $data['service_percent']];
            } else {
                unset($own['service']);
            }
            $term->fill(['plan_id' => $data['plan_id'] ?? null, 'rent_amount' => $data['rent_amount'] ?? null,
                'freelance_percent' => $data['freelance_percent'] ?? null, 'rules' => $own === [] ? null : $own])->save();
        });

        return redirect()->route('beauty.commission.plans')->with('saved', __('beauty::commission.m.terms_saved'));
    }

    /** পরিকল্পনার ফর্ম থেকে নিয়ম — সেবা/পণ্য (শতাংশ বা প্রতি কাজে), ধাপ ("from:percent" প্রতি লাইনে), লক্ষ্য, আবার-বুকিং, মালের খরচ। */
    private function rules(Request $request): array
    {
        $money = ['nullable', 'regex:/^\d{1,14}(\.\d{1,4})?$/'];
        $d = $request->validate([
            'service_type' => ['required', Rule::in(['percent', 'fixed'])], 'service_value' => $money,
            'product_type' => ['required', Rule::in(['percent', 'fixed'])], 'product_value' => $money,
            'tiers' => ['nullable', 'string', 'max:500'],
            'target_amount' => $money, 'target_bonus' => $money, 'rebook_bonus' => $money,
            'material_on' => ['nullable', 'boolean'], 'material_mode' => ['required', Rule::in(['recipe', 'fixed'])], 'material_value' => $money,
            'prepaid_sessions' => ['nullable', Rule::in(['price', 'zero'])],
        ]);
        foreach (['service', 'product'] as $k) {
            if ($d[$k.'_type'] === 'percent' && filled($d[$k.'_value'] ?? null) && bccomp((string) $d[$k.'_value'], '100', 4) > 0) {
                throw ValidationException::withMessages([$k.'_value' => __('beauty::commission.v.percent_over')]);
            }
        }
        $tiers = [];
        foreach (preg_split('/[\r\n]+/', (string) ($d['tiers'] ?? '')) ?: [] as $line) {
            if (preg_match('/^\s*(\d{1,14}(?:\.\d{1,4})?)\s*[:=]\s*(\d{1,3}(?:\.\d{1,4})?)\s*$/', $line, $m) === 1) {
                $tiers[] = ['from' => $m[1], 'percent' => $m[2]];
            }
        }

        return array_filter([
            'service' => filled($d['service_value'] ?? null) ? ['type' => $d['service_type'], 'value' => (string) $d['service_value']] : null,
            'product' => filled($d['product_value'] ?? null) ? ['type' => $d['product_type'], 'value' => (string) $d['product_value']] : null,
            'tiers' => $tiers ?: null,
            'target' => filled($d['target_amount'] ?? null) && filled($d['target_bonus'] ?? null) ? ['amount' => (string) $d['target_amount'], 'bonus' => (string) $d['target_bonus']] : null,
            'rebook_bonus' => filled($d['rebook_bonus'] ?? null) ? (string) $d['rebook_bonus'] : null,
            'material' => ! empty($d['material_on']) ? ['on' => true, 'mode' => $d['material_mode'], 'value' => (string) ($d['material_value'] ?? '0')] : null,
            // a free or prepaid session pays at the service's value unless the plan says zero (Abos CO, 19 Dec 2026)
            'prepaid_sessions' => ($d['prepaid_sessions'] ?? 'price') === 'zero' ? 'zero' : null,
        ], fn ($v) => $v !== null);
    }

    private function seesAll(Request $request): bool
    {
        $user = $request->user();
        abort_if($user === null, 403);
        // one's own rows need view_own; anyone without it must hold the full key
        if (! $user->can('beauty.commission.view_own')) {
            $this->authorize('beauty.commission.view');
        }

        return $user->can('beauty.commission.view');
    }

    /** @return list<int> এই ব্যবহারকারীর নিজের কর্মী-সারি */
    private function ownIds(Request $request): array
    {
        return Professional::query()->where('user_id', $request->user()?->id)->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    private function period(Request $request): string
    {
        $p = PhoneInput::posted($request, 'period', CarbonImmutable::today()->format('Y-m'));

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p) === 1 ? $p : CarbonImmutable::today()->format('Y-m');
    }

    /** কমিশন ইঞ্জিনের "না" — কারণের কোড বিউটির ভাষায় */
    private function engine(callable $call): mixed
    {
        try {
            return $call();
        } catch (CommissionRefused $e) {
            throw ValidationException::withMessages(['period' => __('beauty::commission.v.'.$e->reason, $e->params)]);
        }
    }
}
