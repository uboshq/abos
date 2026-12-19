<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Services\CrossSell;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৫ — ক্রস-সেলের ফাঁকা ঘর ([[CrossSell]]): crm.crosssell.view + customer.view; কাজ বসাতে crm.activity.manage।
 * ⓘ একটা শ্রেণি বাছলে কেবল যাঁরা সেটা কেনেন না অথচ প্রস্তাব আছে — জোরালোটা আগে।
 */
class CrossSellController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly CrossSell $crossSell,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.crosssell.view'), new Middleware('can:customer.view'),
            new Middleware('can:crm.activity.manage', only: ['task'])];
    }

    public function index(Request $request): View
    {
        $map = $this->crossSell->map();
        $category = (int) $request->query('category', 0);
        $category = isset($map['categories'][$category]) ? $category : null;

        $list = collect($map['customers'])
            ->map(fn (array $c, int $id) => ['id' => $id, ...$c, 'ideas' => $category === null ? $c['ideas']
                : array_values(array_filter($c['ideas'], fn ($i) => $i['category_id'] === $category))])
            ->filter(fn (array $c) => $c['ideas'] !== [])
            ->sort(fn ($a, $b) => $b['ideas'][0]['pct'] <=> $a['ideas'][0]['pct'] ?: bccomp($b['total'], $a['total'], 4))
            ->values();

        $per = PerPage::of();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $slice = $list->forPage($page, $per)->values();
        $names = Customer::query()->inViewedBranch()->whereIn('customers.id', $slice->pluck('id')->all() ?: [0])->get()->keyBy('id');
        $rows = new LengthAwarePaginator($slice, $list->count(), $per, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('crm::crosssell.index', [
            'menu' => $this->menu->forUser($request->user()),
            'on' => $map['on'],
            'categories' => $map['categories'],
            'category' => $category,
            'rows' => $rows,
            // ⓘ কেনার সর্বমোট — সব পাতার গ্রাহকের (পাতা ভাগের আগের গোটা তালিকা থেকে)
            'grand' => ['bought' => $list->reduce(fn (string $c, array $r): string => bcadd($c, (string) $r['total'], 2), '0')],
            'names' => $names,
            'totals' => ['customers' => count($map['customers']), 'with_ideas' => $list->count(), 'ideas' => $list->sum(fn ($c) => count($c['ideas']))],
            'canTask' => $request->user()->can('crm.activity.manage'),
        ]);
    }

    public function task(Request $request): RedirectResponse
    {
        $data = $request->validate(['customer_id' => ['required', 'integer'], 'category_id' => ['required', 'integer']]);
        try {
            $this->crossSell->followUp((int) $data['customer_id'], (int) $data['category_id'], (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['category_id' => $e->getMessage()]);
        }

        return back()->with('saved', __('crm::crosssell.task_made'));
    }
}
