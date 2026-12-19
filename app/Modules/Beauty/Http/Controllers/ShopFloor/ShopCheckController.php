<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\ShopFloor;

use App\Core\Services\DataScope;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\UserDataScope;
use App\Modules\Beauty\Models\ShopFloor\ShopCheck;
use App\Modules\Beauty\Models\ShopFloor\ShopChecklist;
use App\Modules\Beauty\Support\BranchClock;
use App\Modules\Beauty\Support\BranchWall;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ বিউটি — দোকান খোলা/বন্ধ/পরিচ্ছন্নতার চেকলিস্ট (মালিকের চূড়ান্ত পরিকল্পনা §13-90; CO ১৯ ডিসেম্বর ২০২৬)।
 *   - আজকের পাতা: শাখার আজকের প্রতিটা চালু চেকলিস্ট — বাকি থাকলে ঘর-ভরা ফর্ম, হয়ে গেলে কে কখন কয়টা;
 *   - ছাঁচ: ম্যানেজার প্রশ্নের তালিকা বানান/বন্ধ করেন (কোম্পানির, সব শাখায় এক);
 *   - দিন শাখার সময়-অঞ্চলে ([[BranchClock::today()]]); এক শাখায় এক চেকলিস্ট দিনে একবারই (bwshk_once_uq)।
 * ⓘ শাখা কেবল নাগালের ভেতরের ([[DataScope::idsFor()]]), লেখার আগে [[BranchWall::guard()]]।
 */
final class ShopCheckController extends Controller
{
    public const DO = 'beauty.checklist.do';

    public const MANAGE = 'beauty.checklist.manage';

    public function __construct(private readonly MenuBuilder $menu, private readonly DataScope $scope) {}

    public function today(Request $request): View
    {
        $branches = $this->branches($request);
        $data = $request->validate(['branch' => ['nullable', 'integer', Rule::in(array_keys($branches))]]);
        $here = (int) CompanyContext::branchId();
        $branch = (int) ($data['branch'] ?? (isset($branches[$here]) ? $here : array_key_first($branches)));
        $day = BranchClock::today($branch);

        $order = array_flip(['open', 'hygiene', 'close']);
        $lists = ShopChecklist::query()->where('active', true)->orderBy('name')->get()->sortBy(fn ($l) => $order[$l->kind] ?? 9)->values();
        $done = ShopCheck::query()->with('doer')->where('branch_id', $branch)->whereDate('day', $day->toDateString())->get()->keyBy('checklist_id');
        $reach = array_keys($branches);
        [$from, $to] = \App\Modules\Beauty\Support\BeautyLists::range($request);
        $history = ShopCheck::query()->with(['checklist', 'doer'])->whereIn('branch_id', $reach)
            ->when($request->integer('checklist') > 0, fn ($q) => $q->where('checklist_id', $request->integer('checklist')))
            ->when($from, fn ($q) => $q->where('day', '>=', $from))->when($to, fn ($q) => $q->where('day', '<=', $to));
        $sort = \App\Modules\Beauty\Support\BeautyLists::sort($history, $request, [
            'recent' => fn ($q) => $q->orderByDesc('day')->orderByDesc('id'),
            'oldest' => fn ($q) => $q->orderBy('day')->orderBy('id'),
        ]);
        $rows = $history->paginate(PerPage::of())->withQueryString();

        return view('beauty::shop-floor.checks', [
            'menu' => $this->menu->forUser($request->user()),
            'branches' => $branches, 'branch' => $branch, 'day' => $day,
            'lists' => $lists, 'done' => $done, 'rows' => $rows, 'sort' => $sort,
            'filters' => \App\Modules\Beauty\Support\BeautyListFilters::checks($request, $branches, $branch, ShopChecklist::query()->orderBy('name')->pluck('name', 'id')->all()),
        ]);
    }

    public function store(Request $request, ShopChecklist $checklist): RedirectResponse
    {
        abort_unless($checklist->active, 404);
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'done' => ['array'], 'done.*' => ['in:1'],
            'note' => ['array'], 'note.*' => ['nullable', 'string', 'max:200'],
        ]);
        $branch = (int) $data['branch_id'];
        BranchWall::guard($request->user(), $branch);
        $day = BranchClock::today($branch)->toDateString();

        $answers = [];
        foreach (array_values((array) $checklist->items) as $i => $item) {
            $answers[] = ['item' => (string) $item, 'done' => isset($data['done'][$i]), 'note' => (string) ($data['note'][$i] ?? '')];
        }
        $back = redirect()->route('beauty.shop_check.today', ['branch' => $branch]);
        $already = ShopCheck::query()->where('branch_id', $branch)->where('checklist_id', $checklist->id)->whereDate('day', $day)->exists();
        if ($already) {
            return $back->with('error', __('beauty::shopfloor.already'));
        }
        try {
            ShopCheck::query()->create(['branch_id' => $branch, 'checklist_id' => $checklist->id, 'day' => $day, 'answers' => $answers,
                'item_count' => count($answers), 'done_count' => count(array_filter($answers, fn ($a) => $a['done'])), 'done_by' => $request->user()->id]);
        } catch (UniqueConstraintViolationException) {
            // ⓘ দুজন একসাথে জমা দিলে — আগেরটাই থাকে (bwshk_once_uq)
            return $back->with('error', __('beauty::shopfloor.already'));
        }

        return $back->with('status', __('beauty::shopfloor.saved'));
    }

    public function lists(Request $request): View
    {
        $query = ShopChecklist::query()
            ->when(in_array((string) $request->query('kind'), ShopChecklist::KINDS, true), fn ($q) => $q->where('kind', (string) $request->query('kind')))
            ->when(in_array((string) $request->query('active'), ['0', '1'], true), fn ($q) => $q->where('active', $request->query('active') === '1'));
        $sort = \App\Modules\Beauty\Support\BeautyLists::sort($query, $request, [
            'name' => fn ($q) => $q->orderBy('kind')->orderBy('name'),
            'recent' => fn ($q) => $q->orderByDesc('id'),
        ]);
        $rows = $query->paginate(PerPage::of())->withQueryString();

        return view('beauty::shop-floor.lists', ['menu' => $this->menu->forUser($request->user()), 'rows' => $rows, 'sort' => $sort,
            'filters' => \App\Modules\Beauty\Support\BeautyListFilters::checklists($request)]);
    }

    public function storeList(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(ShopChecklist::KINDS)],
            'name' => ['required', 'string', 'max:120'],
            'items' => ['required', 'string', 'max:4000'],
        ]);
        $items = array_values(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 200), preg_split('/\R/u', $data['items']) ?: [])));
        if ($items === []) {
            return back()->withErrors(['items' => __('beauty::shopfloor.no_items')])->withInput();
        }
        ShopChecklist::query()->create(['kind' => $data['kind'], 'name' => $data['name'], 'items' => array_slice($items, 0, 40), 'active' => true]);

        return redirect()->route('beauty.shop_check.lists')->with('status', __('beauty::shopfloor.saved'));
    }

    public function toggleList(ShopChecklist $checklist): RedirectResponse
    {
        $checklist->update(['active' => ! $checklist->active]);

        return redirect()->route('beauty.shop_check.lists')->with('status', __('beauty::shopfloor.saved'));
    }

    /** @return array<int, string> নাগালের শাখা — না থাকলে 404 */
    private function branches(Request $request): array
    {
        $reach = $this->scope->idsFor($request->user(), UserDataScope::BRANCH);
        $options = Branch::query()->where('company_id', CompanyContext::id())
            ->when($reach !== null, fn ($q) => $q->whereIn('id', $reach))->orderBy('name_en')->get();
        abort_if($options->isEmpty(), 404);

        return $options->mapWithKeys(fn ($b) => [(int) $b->id => $b->name()])->all();
    }
}
