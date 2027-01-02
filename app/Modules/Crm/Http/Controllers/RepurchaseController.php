<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\FindBox;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use App\Modules\Crm\Models\RepurchaseReminder;
use App\Modules\Crm\Models\RepurchaseRule;
use App\Modules\Crm\Services\Repurchase;
use App\Modules\MasterData\Models\ProductCategory;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/** ⭐ CRM পঞ্চম ফাঁক ৩২ — আবার কেনার মনে করানোর নিয়ম ([[Repurchase]]; চাবি crm.repurchase.manage) */
class RepurchaseController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly Repurchase $repurchase,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.repurchase.manage')];
    }

    public function index(Request $request): View
    {
        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — চালু/বন্ধ প্যানেলে (গোনাসহ), সাজানো, পাতা
        $list = fn () => RepurchaseRule::query()->inViewedBranch();
        $filters = \App\Core\ListFilter\Columns::set([
            \App\Core\ListFilter\Columns::is('active', __('crm::repurchase.state'), 'is_active', ['1' => __('crm::page.state.on'), '0' => __('crm::page.state.off')]),
        ]);
        $query = $list()->with(['category', 'owner']);
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', branch: 'branch_id', by: 'created_by'));
        $filters->apply($query, $request);
        $rules = \App\Core\ListFilter\ListSort::apply($query, $request, ['oldest' => ['id', 'asc'], 'newest' => ['id', 'desc']])
            ->tap(fn ($q) => FindBox::offer($q, ['category', 'owner']))->paginate(PerPage::of())->withQueryString();
        $since = CarbonImmutable::now()->subDays(30);

        return view('crm::repurchase.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => \App\Core\ListFilter\Panel::of($filters, $list, $request),
            'rules' => $rules,
            'totals' => [
                'rules' => RepurchaseRule::query()->inViewedBranch()->count(),
                'active' => RepurchaseRule::query()->inViewedBranch()->where('is_active', true)->count(),
                'reminded' => RepurchaseReminder::query()->inViewedBranch()->where('created_at', '>=', $since)->count(),
            ],
            'categories' => ProductCategory::query()->orderBy('name_en')->get()
                ->mapWithKeys(fn ($c) => [(int) $c->id => (string) ($c->name_bn ?: $c->name_en)])->all(),
            'people' => $this->people(),
            'branches' => CompanyContext::branchId() === null
                ? Branch::query()->orderBy('name_en')->get()->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all()
                : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) CompanyContext::id();
        $data = $request->validate([
            'branch_id' => [CompanyContext::branchId() === null ? 'required' : 'nullable', 'integer',
                Rule::exists('branches', 'id')->where('company_id', $companyId)],
            'category_id' => ['required', 'integer'],
            'days' => ['required', 'integer', 'between:1,'.Repurchase::MOST_DAYS],
            'owner_user_id' => ['required', 'integer'],
        ]);
        $branchId = CompanyContext::branchId() ?? (int) $data['branch_id'];
        $reach = app(\App\Core\Services\DataScope::class)->viewBranchIds($request->user());
        if ($reach !== null && ! in_array($branchId, array_map('intval', $reach), true)) {
            /* ⛔ শাখার দেয়াল: নিজের নাগালের বাইরের শাখায় নিয়ম নয় */
            throw ValidationException::withMessages(['branch_id' => __('crm::repurchase.branch_not_allowed')]);
        }
        if (! array_key_exists((int) $data['owner_user_id'], $this->people())) {
            throw ValidationException::withMessages(['owner_user_id' => __('crm::repurchase.owner_not_allowed')]);
        }
        try {
            $this->repurchase->save($companyId, $branchId, (int) $data['category_id'],
                (int) $data['days'], (int) $data['owner_user_id'], (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['category_id' => $e->getMessage()]);
        }

        return back()->with('saved', __('crm::repurchase.saved'));
    }

    public function toggle(int $rule): RedirectResponse
    {
        $this->repurchase->toggle(RepurchaseRule::query()->inViewedBranch()->findOrFail($rule));

        return back()->with('saved', __('crm::repurchase.saved'));
    }

    /** @return array<int, string> কাজ যাঁর হাতে যেতে পারে — এই কোম্পানির চালু মানুষ, যাঁর কাজের চাবি আছে */
    private function people(): array
    {
        return User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->where('is_active', true)
            ->orderBy('name')->get()->filter(fn (User $u) => $u->can('crm.activity.view'))
            ->mapWithKeys(fn (User $u) => [(int) $u->id => (string) $u->name])->all();
    }
}
