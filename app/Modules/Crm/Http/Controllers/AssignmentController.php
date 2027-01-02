<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\FindBox;
use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Crm\Models\AssignmentMember;
use App\Modules\Crm\Models\AssignmentRule;
use App\Modules\Crm\Services\AssignmentRules;
use App\Modules\MasterData\Models\Location;
use App\Modules\Sales\Models\Lead;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * ⭐ লিড বণ্টনের নিয়মের পর্দা ([[AssignmentRules]], পড়ে [[LeadAssignment]]): তালিকা, নতুন, বদল, সদস্য (পালার ক্রম, সীমা), চালু/বন্ধ।
 * ⓘ চাবি crm.assignment.manage। ঠিকানায় নিয়মের public_id — সংখ্যা নয়।
 * ⓘ নিয়ম কোম্পানির (শাখা নেই): কার হাতে লিড যাবে তা লিডের উৎস আর এলাকা ধরে; লিডের নিজের শাখা লিডেই থাকে।
 */
class AssignmentController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly AssignmentRules $rules,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.assignment.manage')];
    }

    public function index(Request $request): View
    {
        // ⭐ ABOS-এর তালিকার ছাঁচ (ba3, 20 Dec 2026) — চালু/বন্ধ আর বণ্টনের ধরন প্যানেলে (গোনাসহ), পাতা; ক্রম নিয়মের নিজের ক্রম
        //   (যে ক্রমে নিয়ম খাটে), তাই সাজানোর ড্রপডাউন নেই
        $list = fn () => AssignmentRule::query();
        $filters = \App\Core\ListFilter\Columns::set([
            \App\Core\ListFilter\Columns::is('active', __('crm::assignment.state'), 'is_active', ['1' => __('crm::page.state.on'), '0' => __('crm::page.state.off')]),
            \App\Core\ListFilter\Columns::is('method', __('crm::assignment.method'), 'method', $this->choices()['methods']),
        ]);
        $query = $list()->withCount('members');
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at'));
        $filters->apply($query, $request);
        $rules = $query->tap(fn ($q) => HeaderSort::offer($q, 'created_at', null))->orderBy('sort_order')->orderBy('name')->tap(fn ($q) => FindBox::offer($q, ['name']))->paginate(PerPage::of())->withQueryString();

        return view('crm::assignment.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => \App\Core\ListFilter\Panel::of($filters, $list, $request),
            'rules' => $rules,
            'totals' => [
                'rules' => AssignmentRule::query()->count(),
                'active' => AssignmentRule::query()->where('is_active', true)->count(),
                'members' => AssignmentMember::query()->whereIn('rule_id', AssignmentRule::query()->select('id'))->count(),
            ],
            ...$this->choices(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        try {
            $rule = $this->rules->save((int) CompanyContext::id(), $this->ruleData($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['name' => $e->getMessage()]);
        }

        return redirect()->route('crm.assignment.edit', $rule->public_id)->with('saved', __('crm::assignment.saved'));
    }

    public function edit(Request $request, string $rule): View
    {
        $row = $this->find($rule)->load('members.user:id,name');

        return view('crm::assignment.edit', [
            'menu' => $this->menu->forUser($request->user()),
            'rule' => $row,
            'open' => Lead::query()->whereIn('owner_user_id', $row->members->pluck('user_id')->all() ?: [0])
                ->whereIn('status', [Lead::NEW, Lead::CONTACTED, Lead::QUALIFIED])->groupBy('owner_user_id')->reorder()
                ->selectRaw('owner_user_id, COUNT(*) as n')->pluck('n', 'owner_user_id')->map(fn ($n) => (int) $n)->all(),
            ...$this->choices(),
        ]);
    }

    public function update(Request $request, string $rule): RedirectResponse
    {
        try {
            $this->rules->save((int) CompanyContext::id(), $this->ruleData($request), $this->find($rule));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['name' => $e->getMessage()]);
        }

        return back()->with('saved', __('crm::assignment.saved'));
    }

    public function members(Request $request, string $rule): RedirectResponse
    {
        $data = $request->validate([
            'members' => ['array', 'max:200'],
            'members.*.user_id' => ['required', 'integer'],
            'members.*.sort_order' => ['nullable', 'integer', 'between:0,9999'],
            'members.*.max_open' => ['nullable', 'integer', 'between:1,9999'],
            'members.*.keep' => ['nullable', 'boolean'],
            'add_user_id' => ['nullable', 'integer'],
        ]);
        $list = [];
        foreach ($data['members'] ?? [] as $m) {
            if (array_key_exists('keep', $m) && ! (bool) $m['keep']) {
                continue;
            }
            $list[] = ['user_id' => (int) $m['user_id'], 'sort_order' => (int) ($m['sort_order'] ?? 0),
                'max_open' => isset($m['max_open']) && $m['max_open'] !== '' ? (int) $m['max_open'] : null];
        }
        if (! empty($data['add_user_id']) && ! in_array((int) $data['add_user_id'], array_column($list, 'user_id'), true)) {
            $list[] = ['user_id' => (int) $data['add_user_id'], 'sort_order' => count($list), 'max_open' => null];
        }
        try {
            $this->rules->members($this->find($rule), $list);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['members' => $e->getMessage()]);
        }

        return back()->with('saved', __('crm::assignment.saved'));
    }

    public function toggle(string $rule): RedirectResponse
    {
        $this->rules->toggle($this->find($rule));

        return back()->with('saved', __('crm::assignment.saved'));
    }

    private function find(string $publicId): AssignmentRule
    {
        return AssignmentRule::query()->where('public_id', $publicId)->firstOrFail();
    }

    /** @return array{name: string, sort_order: int, source: ?string, location_id: ?int, method: string, is_active: bool} */
    private function ruleData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'between:0,9999'],
            'source' => ['nullable', Rule::in(Lead::SOURCES)],
            'location_id' => ['nullable', 'integer', Rule::exists('mdm_locations', 'id')->where('company_id', CompanyContext::id())],
            'method' => ['required', Rule::in(AssignmentRules::METHODS)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return ['name' => (string) $data['name'], 'sort_order' => (int) ($data['sort_order'] ?? 100),
            'source' => ($data['source'] ?? '') !== '' ? (string) $data['source'] : null,
            'location_id' => ! empty($data['location_id']) ? (int) $data['location_id'] : null,
            'method' => (string) $data['method'], 'is_active' => (bool) ($data['is_active'] ?? true)];
    }

    /** @return array{sources: array<string, string>, methods: array<string, string>, areas: array<int, string>, people: array<int, string>} */
    private function choices(): array
    {
        return [
            'sources' => collect(Lead::SOURCES)->mapWithKeys(fn (string $s) => [$s => __('sales::crm.source.'.$s)])->all(),
            'methods' => collect(AssignmentRules::METHODS)->mapWithKeys(fn (string $m) => [$m => __('crm::assignment.methods.'.$m)])->all(),
            'areas' => Location::query()->whereIn('level', [Location::REGION, Location::AREA, Location::TERRITORY])->orderBy('name_en')->limit(500)->get()
                ->mapWithKeys(fn ($l) => [(int) $l->id => (string) (app()->getLocale() === 'bn' && $l->name_bn ? $l->name_bn : $l->name_en)])->all(),
            'people' => User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->where('is_active', true)
                ->orderBy('name')->pluck('name', 'id')->all(),
        ];
    }
}
