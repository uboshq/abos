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
use App\Modules\Beauty\Linen\LinenBook;
use App\Modules\Beauty\Models\Linen\LinenItem;
use App\Modules\Beauty\Models\Linen\LinenMove;
use App\Modules\Beauty\Models\Linen\LinenStock;
use App\Modules\Beauty\Support\BranchClock;
use App\Modules\Beauty\Support\BranchWall;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ বিউটি — তোয়ালে আর লন্ড্রি (মালিকের চূড়ান্ত পরিকল্পনা §13-70; CO ১৯ ডিসেম্বর ২০২৬):
 *   শাখার প্রতিটা জিনিস — পরিষ্কার/ময়লা/লন্ড্রিতে, আজ কতটা গেল-এল, পরিষ্কার কম-পক্ষের নিচে নামলে সতর্কতা;
 *   চলাচল লেখা ([[LinenBook::move()]]), ম্যানেজার জিনিস আর কম-পক্ষ ঠিক করেন।
 * ⓘ শাখা নাগালের ভেতরের ([[DataScope::idsFor()]]), লেখার আগে [[BranchWall::guard()]]।
 */
final class LinenController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu, private readonly DataScope $scope) {}

    public function index(Request $request): View
    {
        $branches = $this->branches($request);
        $data = $request->validate(['branch' => ['nullable', 'integer', Rule::in(array_keys($branches))]]);
        $here = (int) CompanyContext::branchId();
        $branch = (int) ($data['branch'] ?? (isset($branches[$here]) ? $here : array_key_first($branches)));
        $day = BranchClock::today($branch)->toDateString();

        $items = LinenItem::query()->orderBy('name')->get();
        $stocks = LinenStock::query()->where('branch_id', $branch)->get()->keyBy('item_id');
        $today = LinenMove::query()->where('branch_id', $branch)->whereDate('day', $day)
            ->selectRaw('item_id, kind, SUM(qty) as qty')->groupBy('item_id', 'kind')->get()
            ->groupBy('item_id')->map(fn ($g) => $g->pluck('qty', 'kind')->map(fn ($v) => (int) $v)->all());
        [$from, $to] = \App\Modules\Beauty\Support\BeautyLists::range($request);
        $kinds = array_keys(LinenBook::EFFECT);
        $moves = LinenMove::query()->with('item')->where('branch_id', $branch)
            ->when(in_array((string) $request->query('kind'), $kinds, true) && ! $request->filled('item'), fn ($q) => $q->where('kind', (string) $request->query('kind')))
            ->when($from, fn ($q) => $q->where('day', '>=', $from))->when($to, fn ($q) => $q->where('day', '<=', $to));
        $sort = \App\Modules\Beauty\Support\BeautyLists::sort($moves, $request, [
            'recent' => fn ($q) => $q->orderByDesc('id'),
            'oldest' => fn ($q) => $q->orderBy('id'),
        ]);
        $rows = $moves->paginate(PerPage::of())->withQueryString();

        return view('beauty::shop-floor.linen', [
            'menu' => $this->menu->forUser($request->user()),
            'branches' => $branches, 'branch' => $branch, 'day' => BranchClock::today($branch),
            'items' => $items, 'stocks' => $stocks, 'today' => $today, 'rows' => $rows, 'sort' => $sort,
            'filters' => \App\Modules\Beauty\Support\BeautyListFilters::linen($request, $branches, $branch, $kinds),
            'low' => $items->filter(fn ($i) => $i->active && LinenBook::low($i, $stocks->get($i->id)))->count(),
        ]);
    }

    public function move(Request $request, LinenBook $book): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'item_id' => ['required', 'integer', Rule::exists('bw_linen_items', 'id')->where('company_id', CompanyContext::id())->where('active', true)],
            'kind' => ['required', Rule::in(array_keys(LinenBook::EFFECT))],
            'qty' => ['required', 'integer', 'between:1,10000'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $branch = (int) $data['branch_id'];
        BranchWall::guard($request->user(), $branch);
        $book->move($branch, LinenItem::query()->findOrFail((int) $data['item_id']), $data['kind'], (int) $data['qty'], $request->user()->id, $data['note'] ?? null);

        return redirect()->route('beauty.linen.index', ['branch' => $branch])->with('status', __('beauty::linen.saved'));
    }

    public function storeItem(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'min_clean' => ['required', 'integer', 'between:0,10000']]);
        LinenItem::query()->create(['name' => $data['name'], 'min_clean' => (int) $data['min_clean'], 'active' => true]);

        return redirect()->route('beauty.linen.index')->with('status', __('beauty::linen.saved'));
    }

    public function updateItem(Request $request, LinenItem $item): RedirectResponse
    {
        $data = $request->validate(['min_clean' => ['required', 'integer', 'between:0,10000'], 'active' => ['nullable', 'boolean']]);
        $item->update(['min_clean' => (int) $data['min_clean'], 'active' => $request->boolean('active')]);

        return redirect()->route('beauty.linen.index')->with('status', __('beauty::linen.saved'));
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
