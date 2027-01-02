<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\FindBox;
use App\Core\ListFilter\Standard;
use App\Core\Services\DataScope;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Crm\Models\SharingRule;
use App\Modules\Crm\Models\Territory;
use App\Modules\Crm\Services\SharingRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৮ — শেয়ারিং নিয়ম ([[SharingRules]]; চাবি crm.sharing.manage — অনুমতির সূক্ষ্মতা, তাই আলাদা চাবি)।
 * ⛔ শাখা কেবল নিজের নাগালের — নাগালের বাইরের শাখায় নিয়ম বসানো যায় না।
 */
class SharingController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly SharingRules $sharing,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.sharing.manage')];
    }

    public function index(Request $request): View
    {
        // ⭐ ABOS-এর তালিকার ছাঁচ (ba3, 20 Dec 2026) — চালু/বন্ধ আর দেখা/বদল প্যানেলে (গোনাসহ), সাজানো, পাতা
        $list = fn () => SharingRule::query()->inViewedBranch();
        $filters = \App\Core\ListFilter\Columns::set([
            \App\Core\ListFilter\Columns::is('active', __('crm::sharing.state'), 'is_active', ['1' => __('crm::page.state.on'), '0' => __('crm::page.state.off')]),
            \App\Core\ListFilter\Columns::is('access', __('crm::sharing.access'), 'access', ['view' => __('crm::sharing.access_view'), 'edit' => __('crm::sharing.access_edit')]),
        ]);
        $query = $list()->with(['fromTeam', 'toTeam']);
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', branch: 'branch_id', by: 'created_by'));
        $filters->apply($query, $request);
        $rules = \App\Core\ListFilter\ListSort::apply($query, $request, ['oldest' => ['id', 'asc'], 'newest' => ['id', 'desc']])
            ->tap(fn ($q) => FindBox::offer($q, ['fromTeam', 'toTeam']))->paginate(PerPage::of())->withQueryString();

        return view('crm::sharing.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => \App\Core\ListFilter\Panel::of($filters, $list, $request),
            'rules' => $rules,
            'totals' => [
                'rules' => SharingRule::query()->inViewedBranch()->count(),
                'active' => SharingRule::query()->inViewedBranch()->where('is_active', true)->count(),
                'edit' => SharingRule::query()->inViewedBranch()->where('is_active', true)->where('access', 'edit')->count(),
            ],
            'teams' => Territory::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'branches' => $this->branches($request),
            'branchNames' => Branch::query()->pluck('name_en', 'id')->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) CompanyContext::id();
        $data = $request->validate([
            'branch_id' => [CompanyContext::branchId() === null ? 'required' : 'nullable', 'integer'],
            'from_territory_id' => ['required', 'integer', Rule::exists('crm_territories', 'id')->where('company_id', $companyId)],
            'to_territory_id' => ['required', 'integer', 'different:from_territory_id', Rule::exists('crm_territories', 'id')->where('company_id', $companyId)],
            'access' => ['required', Rule::in(SharingRule::ACCESS)],
        ]);
        $branchId = CompanyContext::branchId() ?? (int) $data['branch_id'];
        if (! array_key_exists($branchId, $this->branches($request, true))) {
            throw ValidationException::withMessages(['branch_id' => __('crm::sharing.branch_not_allowed')]);
        }
        try {
            $this->sharing->save($companyId, $branchId, (int) $data['from_territory_id'], (int) $data['to_territory_id'],
                (string) $data['access'], (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['to_territory_id' => $e->getMessage()]);
        }

        return back()->with('saved', __('crm::sharing.saved'));
    }

    public function toggle(int $rule): RedirectResponse
    {
        $this->sharing->toggle(SharingRule::query()->inViewedBranch()->findOrFail($rule));

        return back()->with('saved', __('crm::sharing.saved'));
    }

    /** @return array<int, string> নিজের নাগালের শাখা (হেডারে একটা বাছা থাকলে কেবল সেটা) */
    private function branches(Request $request, bool $always = false): array
    {
        if (! $always && CompanyContext::branchId() !== null) {
            return [];
        }
        $reach = app(DataScope::class)->viewBranchIds($request->user());

        return Branch::query()->when($reach !== null, fn ($q) => $q->whereIn('id', $reach ?: [0]))->orderBy('name_en')->get()
            ->mapWithKeys(fn ($b) => [(int) $b->id => $b->name()])->all();
    }
}
