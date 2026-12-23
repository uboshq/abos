<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Services\OutletBoard;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৩ — দোকানের CRM ([[OutletBoard]]): crm.outlet.view + customer.view; তিন সেটিং বদলাতে crm.outlet.manage।
 * ⓘ তিন ভাগ এক পাতায় (`view` = quiet | dues | gaps), প্রতিটা পাতা-ভাগ করা, মাথায় তিনটার মোট।
 */
class OutletController extends Controller implements HasMiddleware
{
    public const VIEWS = ['quiet', 'dues', 'gaps'];

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly OutletBoard $board,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.outlet.view'), new Middleware('can:customer.view'),
            new Middleware('can:crm.outlet.manage', only: ['settings'])];
    }

    public function index(Request $request): View
    {
        $board = $this->board->board();
        $view = in_array($request->query('view'), self::VIEWS, true) ? PhoneInput::text($request, 'view') : 'quiet';
        $list = collect($board[$view]);

        $per = PerPage::of();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $slice = $list->forPage($page, $per)->values();
        $names = Customer::query()->inViewedBranch()->whereIn('customers.id', $slice->pluck('customer_id')->all() ?: [0])->get()->keyBy('id');
        $rows = new LengthAwarePaginator($slice, $list->count(), $per, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('crm::outlet.index', [
            'menu' => $this->menu->forUser($request->user()),
            'on' => $board['on'],
            'view' => $view,
            // ⭐ ABOS-এর তালিকার ছাঁচ (ba3, 20 Dec 2026) — বোর্ড মুহূর্তে গোনা (OutletBoard), তাই প্যানেল গোনা ছাড়া; ঘর পুরোনো `view` চাবিই
            'filters' => \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::one('view', __('crm::outlet.title'),
                collect(self::VIEWS)->mapWithKeys(fn (string $v) => [$v => __('crm::outlet.views.'.$v, ['n' => $this->board->setting('crm.outlet.quiet_days')])])->all(), $view)], $request),
            'rows' => $rows,
            'names' => $names,
            'categories' => $board['categories'],
            'areas' => $board['areas'],
            'totals' => [
                'quiet' => count($board['quiet']),
                'dues' => count($board['dues']),
                'dues_amount' => array_reduce($board['dues'], fn (string $sum, array $r) => bcadd($sum, (string) $r['amount'], 4), '0'),
                'gaps' => count($board['gaps']),
            ],
            'knobs' => array_combine(array_keys(OutletBoard::SETTINGS), array_map(fn (string $k) => $this->board->setting($k), array_keys(OutletBoard::SETTINGS))),
            'canManage' => $request->user()->can('crm.outlet.manage'),
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (OutletBoard::SETTINGS as $key => [, $low, $high]) {
            $rules[str_replace('.', '_', $key)] = ['required', 'integer', 'between:'.$low.','.$high];
        }
        $data = $request->validate($rules);
        $values = [];
        foreach (array_keys(OutletBoard::SETTINGS) as $key) {
            $values[$key] = (int) $data[str_replace('.', '_', $key)];
        }
        $this->board->save($values);

        return back()->with('saved', __('crm::outlet.saved'));
    }
}
