<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Plans;

use App\Core\Concerns\SortsLists;
use App\Core\ListFilter\Facets;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Membership;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Prepaid\BeautyPrepaidStore;
use App\Modules\Beauty\Prepaid\PlanBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ সদস্যপদ বানানোর পাতা — তালিকা, নতুন, সম্পাদনা, দেখা, কপি, চালু/বন্ধ, ইতিহাস (মালিকের আদেশ, CO ২০ ডিসেম্বর ২০২৬:
 *   "মেম্বারশিপ অ্যাড করার ব্যবস্থা")।
 *
 * ⓘ মেয়াদকাল, ফি, ভর্তি ফি (প্রথম সদস্যপদেই — [[BeautyPrepaidStore::quote()]]), ভ্যাট, নিজে নবায়ন, স্থগিতের সীমা, শাখা, অনলাইনে বেচা;
 *   সুবিধা: প্রতি মেয়াদের ফ্রি সেশন (যত খুশি সারি), সেবায় ছাড় %, পণ্যে ছাড় % ([[\App\Modules\Beauty\Services\MembershipBenefits]])।
 * ⛔ বিক্রি হওয়া সদস্যপদ নিজের সুবিধার snapshot রাখে — এখানে সম্পাদনা চলতি সদস্যের মেয়াদ বদলায় না।
 */
final class MembershipPlanController extends Controller implements HasMiddleware
{
    use PlanPages;
    use SortsLists;

    public function __construct(private readonly MenuBuilder $menu, private readonly PlanBuilder $builder) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:beauty.membership.view', only: ['index', 'show', 'history']),
            new Middleware('can:beauty.membership.manage', only: ['create', 'store', 'edit', 'update', 'copy', 'toggle']),
        ];
    }

    public function index(Request $request): View
    {
        $periods = $this->periods();
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'period' => ['nullable', Rule::in(array_keys($periods))],
            'branch_id' => ['nullable', 'integer'],
            'online' => ['nullable', Rule::in(['yes', 'no'])],
        ]);
        $term = trim(PhoneInput::text($request, 'q', ''));
        $query = MembershipPlan::query()
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name_en', 'like', '%'.$term.'%')->orWhere('name_bn', 'like', '%'.$term.'%')))
            ->when($request->query('status') === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->filled('period'), fn ($q) => $q->where('period', PhoneInput::text($request, 'period')))
            ->when($request->query('online') === 'yes', fn ($q) => $q->where('sell_online', true))
            ->when($request->query('online') === 'no', fn ($q) => $q->where('sell_online', false))
            ->when($request->filled('branch_id'), fn ($q) => $q->where(fn ($w) => $w->whereNull('branches')
                ->orWhereJsonLength('branches', 0)->orWhereJsonContains('branches', (int) $request->query('branch_id'))))
            ->withCount(['sold as sold_count' => fn ($q) => $q, 'sold as members_count' => fn ($q) => $q->where('state', 'active')]);
        $sort = $this->applySort($query, $request, $this->sorts());

        return view('beauty::plans.membership.index', [
            'menu' => $this->menu->forUser($request->user()),
            'plans' => $query->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
            // the whole filtered list's active members (every page) - the fee columns are a price list, not added up
            'grand' => ['members' => (int) (clone $query)->reorder()->get(['id'])->sum('members_count')],
            'q' => $term,
            'sort' => $sort,
            'sortOptions' => $this->sortLabels(),
            'periods' => $periods,
            'filters' => Facets::panel([
                Facets::pick('status', __('beauty::plan.status'), ['active' => __('beauty::plan.active'), 'inactive' => __('beauty::plan.inactive')]),
                Facets::pick('period', __('beauty::plan.period'), $periods),
                Facets::branch($this->branchModels(), __('beauty::plan.all_branches')),
                Facets::pick('online', __('beauty::plan.sell_online'), ['yes' => __('beauty::plan.yes'), 'no' => __('beauty::plan.no')]),
            ], $request),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new MembershipPlan(['is_active' => true, 'sell_online' => true, 'period' => 'month', 'freeze_max_days' => 0]));
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = DB::transaction(fn () => MembershipPlan::query()->create($this->fields($request)));

        return redirect()->route('beauty.membership_plan.show', $plan)->with('saved', __('beauty::plan.saved'));
    }

    public function show(Request $request, MembershipPlan $plan): View
    {
        $benefits = (array) ($plan->benefits ?? []);
        $sold = Membership::query()->where('plan_id', $plan->id);

        return view('beauty::plans.membership.show', [
            'menu' => $this->menu->forUser($request->user()),
            'plan' => $plan,
            'benefits' => $benefits,
            'free' => $this->freeRows($benefits),
            // ⓘ বিনা মূল্যের সেবা — ছোট তালিকা, ছাঁকনির ঘর নেই; প্যানেল ছাঁচের জন্য (টুলবারের কলাম, ছাপা)
            'filters' => \App\Core\ListFilter\Facets::panel([], $request),
            'serviceNames' => Service::query()->whereKey(array_keys((array) ($benefits['free'] ?? [])))->pluck('name_en', 'id')->all(),
            'periods' => $this->periods(),
            'sold' => (clone $sold)->count(),
            'active' => (clone $sold)->where('state', 'active')->count(),
            'branches' => $this->branchOptions(),
            'taxes' => $this->taxOptions(),
        ]);
    }

    public function edit(Request $request, MembershipPlan $plan): View
    {
        return $this->form($request, $plan);
    }

    public function update(Request $request, MembershipPlan $plan): RedirectResponse
    {
        // ⛔ চলতি সদস্যেরা নিজের snapshot-এ চলেন — এখানে কেবল পরিকল্পনা (নতুন বিক্রি আর নবায়ন) বদলায়
        DB::transaction(fn () => $plan->update($this->fields($request, $plan)));

        return redirect()->route('beauty.membership_plan.show', $plan)->with('saved', __('beauty::plan.saved'));
    }

    public function copy(MembershipPlan $plan): RedirectResponse
    {
        $copy = $plan->replicate(['public_id']);
        $copy->name_en = (string) $this->copyName($plan->name_en);
        $copy->name_bn = $this->copyName($plan->name_bn);
        $copy->is_active = false;
        $copy->save();

        return redirect()->route('beauty.membership_plan.edit', $copy)->with('saved', __('beauty::plan.copied'));
    }

    public function toggle(MembershipPlan $plan): RedirectResponse
    {
        $plan->forceFill(['is_active' => ! $plan->is_active])->save();

        return back()->with('saved', __($plan->is_active ? 'beauty::plan.turned_on' : 'beauty::plan.turned_off'));
    }

    public function history(Request $request, MembershipPlan $plan): View
    {
        return view('beauty::plans.history', [
            'menu' => $this->menu->forUser($request->user()),
            'record' => $plan,
            'title' => __('beauty::plan.membership_history', ['name' => $plan->name_en]),
            'back' => route('beauty.membership_plan.show', $plan),
            'trail' => $this->trail($plan, $request),
            'kind' => 'membership',
            ...$this->trailFilters($request),
        ]);
    }

    private function form(Request $request, MembershipPlan $plan): View
    {
        $benefits = (array) ($plan->benefits ?? []);
        $rows = old('free', $this->freeRows($benefits));

        return view('beauty::plans.membership.form', [
            'menu' => $this->menu->forUser($request->user()),
            'plan' => $plan,
            'benefits' => $benefits,
            'rows' => array_values(array_map(fn ($r) => ['type' => PlanBuilder::SERVICE, 'id' => (string) ($r['id'] ?? ''), 'qty' => (string) ($r['qty'] ?? '1'), 'value' => ''],
                is_array($rows) && $rows !== [] ? $rows : [['id' => '', 'qty' => '1']])),
            'services' => $this->serviceOptions(),
            'periods' => $this->periods(),
            'branches' => $this->branchOptions(),
            'taxes' => $this->taxOptions(),
        ]);
    }

    /** @return array<string, mixed> */
    private function fields(Request $request, ?MembershipPlan $plan = null): array
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'period' => ['required', Rule::in(array_keys(BeautyPrepaidStore::PERIOD_MONTHS))],
            'price' => ['required'],
            'joining_fee' => ['nullable'],
            'vat_rate_id' => ['nullable', 'integer', Rule::in(array_keys($this->taxOptions()))],
            'auto_renew' => ['nullable', 'boolean'],
            'priority_booking' => ['nullable', 'boolean'],
            'freeze_max_days' => ['nullable', 'integer', 'between:0,365'],
            'sell_online' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:2000'],
            'discount_percent' => ['nullable'],
            'product_discount_percent' => ['nullable'],
            'free' => ['nullable', 'array', 'max:'.PlanBuilder::MAX_ROWS],
        ]);
        $free = [];
        foreach ($this->builder->items($request->input('free', []), 'free', productsToo: false, valued: false) as $it) {
            $free[(string) $it['id']] = (int) $it['qty'];
        }
        $benefits = array_filter([
            'discount_percent' => $this->percent($data['discount_percent'] ?? null, 'discount_percent'),
            'product_discount_percent' => $this->percent($data['product_discount_percent'] ?? null, 'product_discount_percent'),
            'free' => $free === [] ? null : $free,
        ], fn ($v) => $v !== null);

        return [
            'name_en' => trim($data['name_en']), 'name_bn' => filled($data['name_bn'] ?? null) ? trim((string) $data['name_bn']) : null,
            'period' => $data['period'],
            'price' => $this->money($data['price'], 'price', true),
            'joining_fee' => $this->money($data['joining_fee'] ?? null, 'joining_fee'),
            'vat_rate_id' => $data['vat_rate_id'] ?? null,
            'auto_renew' => $request->boolean('auto_renew'),
            'priority_booking' => $request->boolean('priority_booking'),
            'freeze_max_days' => (int) ($data['freeze_max_days'] ?? 0),
            'branches' => $this->chosenBranches($request),
            'sell_online' => $request->boolean('sell_online'),
            'is_active' => $plan === null ? true : $request->boolean('is_active'),
            'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
            'benefits' => $benefits === [] ? null : $benefits,
        ];
    }

    /**
     * @param  array<string, mixed>  $benefits
     * @return list<array{id: int, qty: int}>
     */
    private function freeRows(array $benefits): array
    {
        $out = [];
        foreach ((array) ($benefits['free'] ?? []) as $id => $qty) {
            $out[] = ['id' => (int) $id, 'qty' => (int) $qty];
        }

        return $out;
    }

    /** @return array<string, string> */
    private function periods(): array
    {
        return collect(array_keys(BeautyPrepaidStore::PERIOD_MONTHS))->mapWithKeys(fn ($p) => [$p => __('beauty::plan.periods.'.$p)])->all();
    }

    /** @return array<string, \Closure> */
    private function sorts(): array
    {
        return [
            'name' => fn ($q) => $q->orderByDesc('is_active')->orderBy('name_en')->orderBy('id'),
            'price' => fn ($q) => $q->orderByDesc('price')->orderBy('id'),
            'latest' => fn ($q) => $q->orderByDesc('id'),
            'members' => fn ($q) => $q->orderByDesc('members_count')->orderBy('id'),
        ];
    }

    /** @return array<string, string> */
    private function sortLabels(): array
    {
        return ['name' => __('beauty::plan.sort.name'), 'price' => __('beauty::plan.sort.fee'), 'latest' => __('beauty::plan.sort.latest'), 'members' => __('beauty::plan.sort.members')];
    }
}
