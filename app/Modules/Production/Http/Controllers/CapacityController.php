<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\FilterSet;
use App\Core\ListFilter\Panel;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\DateFormat;
use App\Core\Support\PlainNumber;
use App\Http\Controllers\Controller;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Models\WorkCenterClosure;
use App\Modules\Production\Services\CapacityPlan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ ধারণক্ষমতার ক্যালেন্ডার — সপ্তাহ বা মাসের ঘর, কাজের জায়গা × দিন; ভরা দিন লাল ([[CapacityPlan]]; প্রোডাকশন স্যুট
 *   দ্বিতীয় ভাগ, কাজ ৩, ২৩ ডিসেম্বর ২০২৬)। নিচে খোলা আদেশগুলো কবে শেষ হতে পারে, আর বন্ধের দিনের তালিকা।
 * ⓘ দেখা `production.view`; বন্ধের দিন বসানো/মোছা কাজের জায়গা সাজানোর চাবিতে (`production.bom.manage`)।
 */
class CapacityController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu, private readonly CapacityPlan $plan) {}

    public function index(Request $request): View
    {
        $view = $request->query('view') === 'month' ? 'month' : 'week';
        $from = $this->from($request->query('from'), $view);
        $days = [];
        $last = $view === 'month' ? $from->endOfMonth()->startOfDay() : $from->addDays(6);
        for ($d = $from; $d->lessThanOrEqualTo($last); $d = $d->addDay()) {
            $days[] = $d;
        }

        $built = $this->plan->build();
        // ⛔ ভরাট সব শাখার (মেশিন কোম্পানির), কিন্তু আদেশের নম্বর কেবল দর্শকের নিজের দেয়ালের ভিতরের — অন্যটা "অন্য শাখা"
        $visible = ProductionOrder::query()->whereKey(array_keys($built['orders']))->pluck('document_no', 'id');

        /*
         * ⭐ ছাঁকনি — কাজের জায়গার ধরন (মেশিন · লাইন · হাতের কাজ), সব তালিকার একই প্যানেলে (EveryProductionListHasItsFilterBarAndActionMenuTest);
         *   ছকের সারি কেবল বাছা ধরনের কেন্দ্র। ⓘ ভরাট (কোন আদেশ কবে) সব কেন্দ্র ধরেই হয় — ছাঁকনি কেবল দেখানো।
         */
        $set = new FilterSet([
            (new ChoiceFacet('kind', __('production::field.wc_kind'), collect(WorkCenter::KINDS)
                ->reject(fn (string $k) => $k === WorkCenter::OUTSIDE)
                ->mapWithKeys(fn (string $k) => [$k => ['label' => __('production::field.wc_kind_'.$k), 'apply' => fn (Builder $q) => $q->where('kind', $k)]])
                ->all()))->look('violet', '◈'),
        ]);
        $base = fn () => WorkCenter::query()->where('kind', '!=', WorkCenter::OUTSIDE);
        $shown = $base();
        $set->apply($shown, $request);
        $shownIds = $shown->pluck('id')->map(fn ($id) => (int) $id)->flip()->all();

        return view('production::capacity.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($set, $base, $request),
            'view' => $view,
            'from' => $from,
            'days' => $days,
            'prev' => $view === 'month' ? $from->subMonth()->startOfMonth() : $from->subDays(7),
            'next' => $view === 'month' ? $from->addMonth()->startOfMonth() : $from->addDays(7),
            'rows' => array_filter($this->plan->grid($days), fn ($row, $id) => isset($shownIds[(int) $id]), ARRAY_FILTER_USE_BOTH),
            'orders' => array_values(array_filter($built['orders'], fn (array $r) => $visible->has((int) $r['order']->id))),
            'visibleNos' => $visible->values()->flip()->all(),
            'closures' => WorkCenterClosure::query()->with('workCenter')->where('closed_on', '>=', CarbonImmutable::today()->toDateString())
                ->orderBy('closed_on')->limit(100)->get(),
            'centers' => WorkCenter::query()->active()->where('kind', '!=', WorkCenter::OUTSIDE)->orderBy('code')->get(),
        ]);
    }

    /**
     * ⭐ সময়সূচি (Gantt) — প্রতিটা খোলা আদেশ এক সারি, ধাপগুলো কাজের জায়গার রঙে দিনের ঘরে (দুই বা চার সপ্তাহ); দণ্ড আসে
     *   ধারণক্ষমতার একই সামনে-ভরাট থেকে ([[CapacityPlan::build()]]), তাই ক্যালেন্ডার আর সময়সূচি কখনো আলাদা কথা বলে না
     *   (SAP-এর planning board, D365-এর Gantt, Odoo-র planning view)।
     * ⛔ সারি কেবল দর্শকের শাখার দেয়ালের ভিতরের আদেশ; ভরাটে সব শাখা ধরা।
     */
    public function schedule(Request $request): View
    {
        $weeks = in_array((int) $request->query('weeks'), [2, 4], true) ? (int) $request->query('weeks') : 2;
        $from = $this->from($request->query('from'), 'week');
        $days = [];
        for ($i = 0; $i < $weeks * 7; $i++) {
            $days[] = $from->addDays($i);
        }

        $built = $this->plan->build();
        $visible = ProductionOrder::query()->whereKey(array_keys($built['orders']))->pluck('id')->flip();
        $rows = array_values(array_filter($built['orders'], fn (array $r) => $visible->has((int) $r['order']->id)));
        usort($rows, fn (array $a, array $b) => [$a['start'], (int) $a['order']->id] <=> [$b['start'], (int) $b['order']->id]);
        $codes = collect($rows)->flatMap(fn (array $r) => array_column($r['steps'], 'code'))->unique()->values()->all();

        return view('production::capacity.schedule', [
            'menu' => $this->menu->forUser($request->user()),
            'weeks' => $weeks,
            'from' => $from,
            'days' => $days,
            'prev' => $from->subDays($weeks * 7),
            'next' => $from->addDays($weeks * 7),
            'rows' => $rows,
            'codes' => $codes,
        ]);
    }

    /** ⭐ নতুন আদেশ কবে শেষ হতে পারে — আদেশের ফর্ম জিজ্ঞেস করে (কিছু লেখে না) */
    public function estimate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'bom_id' => ['required', 'integer', Rule::exists('prd_boms', 'id')->where('company_id', CompanyContext::id())->whereNull('deleted_at')],
            'qty' => ['required', 'numeric', PlainNumber::RULE, 'gt:0', 'max:999999999'],
            'on' => ['nullable', 'date'],
        ]);

        $bom = Bom::query()->findOrFail((int) $data['bom_id']);
        $result = $this->plan->estimate($bom, (string) $data['qty'], $data['on'] ?? null);

        return response()->json([
            'finish' => $result['finish'],
            'label' => match (true) {
                $result['no_steps'] => __('production::message.cap_no_steps'),
                $result['finish'] === null => __('production::message.cap_not_in_year'),
                default => __('production::message.cap_finish_on', ['date' => DateFormat::format($result['finish'])]),
            },
            'steps' => $result['steps'],
        ]);
    }

    public function close(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'closed_on' => ['required', 'date', 'after_or_equal:today'],
            'work_center_id' => ['nullable', 'integer', Rule::exists('prd_work_centers', 'id')->where('company_id', CompanyContext::id())->whereNull('deleted_at')],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        WorkCenterClosure::query()->firstOrCreate(
            ['company_id' => CompanyContext::id(), 'work_center_id' => $data['work_center_id'] ?? null, 'closed_on' => $data['closed_on']],
            ['note' => $data['note'] ?? null, 'created_by' => auth()->id()],
        );

        return redirect()->route('production.capacity.index', $request->only('view', 'from'))->with('saved', __('production::message.cap_closed_saved'));
    }

    public function reopen(Request $request, WorkCenterClosure $closure): RedirectResponse
    {
        $closure->delete();

        return redirect()->route('production.capacity.index', $request->only('view', 'from'))->with('saved', __('production::message.cap_closed_removed'));
    }

    private function from(mixed $raw, string $view): CarbonImmutable
    {
        try {
            $day = is_string($raw) && $raw !== '' ? CarbonImmutable::parse($raw)->startOfDay() : CarbonImmutable::today();
        } catch (\Throwable) {
            $day = CarbonImmutable::today();
        }

        return $view === 'month' ? $day->startOfMonth() : $day;
    }
}
