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
use App\Modules\Crm\Models\WinBackReminder;
use App\Modules\Crm\Models\WinBackRule;
use App\Modules\Crm\Services\WinBack;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** ⭐ CRM পঞ্চম ফাঁক ৩৯ — হারানো ডিল ফেরানোর নিয়ম ([[WinBack]]; চাবি crm.winback.manage) */
class WinBackController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly WinBack $winBack,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.winback.manage')];
    }

    public function index(Request $request): View
    {
        $since = CarbonImmutable::now()->subDays(30);
        // ⭐ ABOS-এর তালিকার ছাঁচ (ba3, 20 Dec 2026) — চালু/বন্ধ প্যানেলে (গোনাসহ), সাজানো, পাতা; আবার-কেনার নিয়মের মতো
        $list = fn () => WinBackRule::query()->inViewedBranch();
        $filters = \App\Core\ListFilter\Columns::set([
            \App\Core\ListFilter\Columns::is('active', __('crm::winback.state'), 'is_active', ['1' => __('crm::page.state.on'), '0' => __('crm::page.state.off')]),
        ]);
        $query = $list();
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', branch: 'branch_id', by: 'created_by'));
        $filters->apply($query, $request);

        return view('crm::winback.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => \App\Core\ListFilter\Panel::of($filters, $list, $request),
            'rules' => \App\Core\ListFilter\ListSort::apply($query, $request, ['oldest' => ['id', 'asc'], 'newest' => ['id', 'desc']])
                ->tap(fn ($q) => FindBox::offer($q, ['reason']))->paginate(PerPage::of())->withQueryString(),
            'totals' => [
                'rules' => WinBackRule::query()->inViewedBranch()->count(),
                'active' => WinBackRule::query()->inViewedBranch()->where('is_active', true)->count(),
                'tasks' => WinBackReminder::query()->inViewedBranch()->where('created_at', '>=', $since)->count(),
            ],
            'branches' => CompanyContext::branchId() === null ? $this->branches($request) : [],
            'branchNames' => Branch::query()->pluck('name_en', 'id')->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => [CompanyContext::branchId() === null ? 'required' : 'nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:120'],
            'days' => ['required', 'integer', 'between:1,'.WinBack::MOST_DAYS],
        ]);
        $branchId = CompanyContext::branchId() ?? (int) $data['branch_id'];
        if (! array_key_exists($branchId, $this->branches($request))) {
            throw ValidationException::withMessages(['branch_id' => __('crm::winback.branch_not_allowed')]);
        }
        $this->winBack->save((int) CompanyContext::id(), $branchId, $data['reason'] ?? null, (int) $data['days'], (int) $request->user()->id);

        return back()->with('saved', __('crm::winback.saved'));
    }

    public function toggle(int $rule): RedirectResponse
    {
        $this->winBack->toggle(WinBackRule::query()->inViewedBranch()->findOrFail($rule));

        return back()->with('saved', __('crm::winback.saved'));
    }

    /** @return array<int, string> নিজের নাগালের শাখা */
    private function branches(Request $request): array
    {
        $reach = app(DataScope::class)->viewBranchIds($request->user());

        return Branch::query()->when($reach !== null, fn ($q) => $q->whereIn('id', $reach ?: [0]))->orderBy('name_en')->get()
            ->mapWithKeys(fn ($b) => [(int) $b->id => $b->name()])->all();
    }
}
