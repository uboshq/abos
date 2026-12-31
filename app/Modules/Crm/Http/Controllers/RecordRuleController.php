<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\DataScope;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\UserDataScope;
use App\Modules\Crm\Models\RecordRule;
use App\Modules\Crm\Services\RecordRuleBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/** ⭐ CRM তৃতীয় ফাঁক ১৯ — রেকর্ডের নিয়ম বসানো, চালু-বন্ধ, মোছা (crm.rules.manage; [[RecordRuleBook]]) */
class RecordRuleController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly RecordRuleBook $book,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.rules.manage')];
    }

    public function index(Request $request): View
    {
        $base = RecordRule::query()->where('company_id', CompanyContext::id())->inViewedBranch();
        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — খোঁজা (বার্তা), কীসের নিয়ম আর চালু/বন্ধ প্যানেলে (গোনাসহ), সাজানো
        $list = fn () => (clone $base)->when(trim(PhoneInput::text($request, 'q')) !== '', fn ($q) => $q->where('message', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%'));
        $filters = Columns::set([
            Columns::is('object', __('crm::rules.object'), 'object',
                collect(RecordRuleBook::FIELDS)->keys()->mapWithKeys(fn ($o) => [$o => __('crm::rules.objects.'.$o)])->all()),
            Columns::is('active', __('crm::rules.state'), 'is_active', ['1' => __('crm::page.state.on'), '0' => __('crm::page.state.off')]),
        ]);
        $query = $list()->with('branch');
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', branch: 'branch_id', by: 'created_by'));
        $filters->apply($query, $request);

        return view('crm::rules.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, $list, $request),
            'rows' => ListSort::apply($query, $request, ['code' => [['object', 'asc'], ['field', 'asc'], ['id', 'asc']], 'newest' => ['id', 'desc'], 'oldest' => ['id', 'asc']])
                ->paginate(PerPage::of())->withQueryString(),
            'totals' => ['all' => (clone $base)->count(), 'on' => (clone $base)->where('is_active', true)->count()],
            'branches' => Branch::query()->where('company_id', CompanyContext::id())->ordered()->get()->mapWithKeys(fn (Branch $b) => [$b->id => $b->name()])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'object' => ['required', 'string', 'in:'.implode(',', array_keys(RecordRuleBook::FIELDS))],
            'field' => ['required', 'string', 'max:40'],
            'rule' => ['required', 'string', 'in:'.implode(',', array_keys(RecordRuleBook::RULES))],
            'value' => ['nullable', 'string', 'max:200'],
            'when_field' => ['nullable', 'string', 'max:40'],
            'when_value' => ['nullable', 'string', 'max:100'],
            'message' => ['required', 'string', 'max:200'],
            'branch_id' => ['nullable', 'integer'],
        ]);
        abort_if(filled($data['branch_id'] ?? null) && ! Branch::query()->where('company_id', CompanyContext::id())->whereKey($data['branch_id'])->exists(), 404);
        /* ⛔ নিজের নাগালের শাখায় তবেই; সব-শাখার নিয়ম কেবল যাঁর সব শাখায় হাত */
        $this->mayTouch($request, filled($data['branch_id'] ?? null) ? (int) $data['branch_id'] : null);
        try {
            $this->book->save($request->user(), $data);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['rule' => $e->getMessage()]);
        }

        return back()->with('saved', __('crm::rules.saved'));
    }

    public function toggle(Request $request, int $rule): RedirectResponse
    {
        DB::transaction(function () use ($request, $rule): void {
            $row = RecordRule::acrossBranches()->where('company_id', CompanyContext::id())->inViewedBranch()->lockForUpdate()->findOrFail($rule);
            $this->mayTouch($request, $row->branch_id !== null ? (int) $row->branch_id : null);
            $row->forceFill(['is_active' => ! $row->is_active])->save();
        });

        return back()->with('saved', __('crm::rules.saved'));
    }

    public function destroy(Request $request, int $rule): RedirectResponse
    {
        $row = RecordRule::query()->where('company_id', CompanyContext::id())->inViewedBranch()->findOrFail($rule);
        $this->mayTouch($request, $row->branch_id !== null ? (int) $row->branch_id : null);
        $row->delete();

        return back()->with('saved', __('crm::rules.removed'));
    }

    /** শাখার নাগাল — নাগালের বাইরের শাখা, বা সব-শাখার নিয়ম সীমিত নাগালে, ৪০৪ */
    private function mayTouch(Request $request, ?int $branchId): void
    {
        $reach = app(DataScope::class)->idsFor($request->user(), UserDataScope::BRANCH);
        if ($reach === null) {
            return;
        }
        abort_if($branchId === null || ! in_array($branchId, array_map('intval', $reach), true), 404);
    }
}
