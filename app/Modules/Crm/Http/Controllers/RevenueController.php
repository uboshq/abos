<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Contracts\DealLines;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Services\RevenueSchedules;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৭ — সুযোগের সারির আয়ের কিস্তি ([[RevenueSchedules]]): crm.revenue.view দেখা, crm.revenue.manage বসানো।
 */
class RevenueController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly RevenueSchedules $schedules,
        private readonly DealLines $deals,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.revenue.view'), new Middleware('can:crm.revenue.manage', only: ['plan', 'clear'])];
    }

    public function index(Request $request): View
    {
        $raw = PhoneInput::text($request, 'from', '');
        $from = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $raw) === 1
            ? CarbonImmutable::createFromFormat('Y-m-d', $raw.'-01')->startOfDay() : CarbonImmutable::now()->startOfMonth();
        $outlook = $this->schedules->outlook($request->user(), $from);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $per = PerPage::of();
        $list = collect($outlook['deals']);

        return view('crm::revenue.index', [
            'menu' => $this->menu->forUser($request->user()),
            'from' => $from,
            'months' => $outlook['months'],
            'total' => $outlook['total'],
            // ⓘ সব পাতার চুক্তির সময়ের-ভেতরের কিস্তি — তালিকার সর্বমোট (পাতা ভাগের আগের গোটা তালিকা থেকে)
            'grand' => ['in_window' => $list->reduce(fn (string $c, array $d): string => bcadd($c, (string) $d['total'], 2), '0')],
            'rows' => new LengthAwarePaginator($list->forPage($page, $per)->values(), $list->count(), $per, $page,
                ['path' => $request->url(), 'query' => $request->query()]),
        ]);
    }

    public function find(Request $request): RedirectResponse
    {
        $data = $request->validate(['document_no' => ['required', 'string', 'max:40']]);
        $id = $this->deals->idOf($request->user(), $data['document_no']);
        if ($id === null) {
            throw ValidationException::withMessages(['document_no' => __('crm::revenue.no_such_deal')]);
        }

        return redirect()->route('crm.revenue.show', $id);
    }

    public function show(Request $request, int $deal): View
    {
        return view('crm::revenue.show', [
            'menu' => $this->menu->forUser($request->user()),
            'deal' => $this->schedules->deal($request->user(), $deal),
            'plans' => $this->schedules->ofDeal($deal),
            'canPlan' => $request->user()->can('crm.revenue.manage'),
        ]);
    }

    public function plan(Request $request, int $deal): RedirectResponse
    {
        $data = $request->validate([
            'line_id' => ['required', 'integer'],
            'start' => ['required', 'date_format:Y-m'],
            'months' => ['required', 'integer', 'between:1,'.RevenueSchedules::MOST_MONTHS],
        ]);
        try {
            $n = $this->schedules->plan($request->user(), $deal, (int) $data['line_id'],
                CarbonImmutable::createFromFormat('Y-m-d', $data['start'].'-01')->startOfDay(), (int) $data['months']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['months' => $e->getMessage()]);
        }

        return back()->with('saved', __('crm::revenue.planned', ['n' => $n]));
    }

    public function clear(Request $request, int $deal, int $line): RedirectResponse
    {
        try {
            $this->schedules->clear($request->user(), $deal, $line);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['months' => $e->getMessage()]);
        }

        return back()->with('saved', __('crm::revenue.cleared'));
    }
}
