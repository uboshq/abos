<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\FindBox;
use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PlainNumber;
use App\Http\Controllers\Controller;
use App\Modules\Production\Models\Downtime;
use App\Modules\Production\Models\MaintenancePlan;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Services\Maintenance;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ রক্ষণাবেক্ষণ আর OEE-র পাতা ([[Maintenance]]; প্রোডাকশন স্যুট, ২৩ ডিসেম্বর ২০২৬)।
 *   - রক্ষণাবেক্ষণ: সার্ভিসের ছক আর কোনটা পাওনা, খোলা বিকল, সাম্প্রতিক বন্ধ; বিকল লেখা আর সারানো মেঝের চাবিতে
 *     (`production.order.manage`), ছক বসানো আর সার্ভিস বসানো কাজের জায়গার চাবিতে (`production.bom.manage`)।
 *   - OEE: সময় × গতি × মান, প্রতিটা কাজের জায়গা, বাছা সময়ে — দেখা `production.view`।
 */
class MaintenanceController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu, private readonly Maintenance $maintenance) {}

    public function index(Request $request): View
    {
        // ⭐ বন্ধ থাকার খাতার ছাঁকনি; তারিখ না দিলে আগের মতো গত ৩০ দিন
        $centers = WorkCenter::query()->active()->where('kind', '!=', WorkCenter::OUTSIDE)->orderBy('code')->get();
        $filters = Columns::set([
            Columns::between(__('core.list_filter.date'), 'starts_at'),
            Columns::is('kind', (string) __('production::field.down_kind'), 'kind', collect(Downtime::KINDS)->mapWithKeys(fn (string $k) => [$k => (string) __('production::field.down_kind_'.$k)])->all()),
            Columns::is('center', (string) __('production::field.work_center'), 'work_center_id', $centers->mapWithKeys(fn (WorkCenter $c) => [$c->id => $c->code.' · '.$c->name()])->all()),
        ]);
        $recent = Downtime::query()->when(! $request->filled('from') && ! $request->filled('to'), fn ($q) => $q->where('starts_at', '>=', now()->subDays(30)));
        $whole = clone $recent;
        $filters = $filters->plus(Standard::facets(clone $whole, by: 'created_by'));
        $filters->apply($recent, $request);

        return view('production::maintenance.index', [
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'menu' => $this->menu->forUser($request->user()),
            'plans' => $this->maintenance->schedule(),
            'open' => Downtime::query()->with('workCenter')->whereNull('ends_at')->where('kind', Downtime::BREAKDOWN)->orderBy('starts_at')->get(),
            // ⓘ গত ৩০ দিনের বন্ধ থাকা পাতায় ভাগ — আগে শেষ ৫০টায় কাটা, তার আগেরগুলো কেউ দেখত না (২৪ ডিসেম্বর ২০২৬)
            'recent' => $recent->with('workCenter')->tap(fn ($q) => HeaderSort::offer($q, 'starts_at', null))->orderByDesc('starts_at')->orderByDesc('id')->tap(fn ($q) => FindBox::offer($q, ['reason', 'workCenter']))->paginate(PerPage::of())->withQueryString(),
            'centers' => $centers,
        ]);
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'work_center_id' => ['required', 'integer', Rule::exists('prd_work_centers', 'id')->where('company_id', CompanyContext::id())->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:120'],
            'every_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'every_run_hours' => ['nullable', 'numeric', PlainNumber::RULE, 'min:1', 'max:100000'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:10080'],
            'last_done_on' => ['nullable', 'date', 'before_or_equal:today'],
        ]);
        // ⛔ কখন সার্ভিস, তা না বললে ছক কোনোদিন পাওনা হয় না
        if (empty($data['every_days']) && empty($data['every_run_hours'])) {
            throw ValidationException::withMessages(['every_days' => __('production::message.mp_needs_interval')]);
        }

        MaintenancePlan::query()->create([...$data, 'company_id' => CompanyContext::id(), 'is_active' => true, 'created_by' => auth()->id()]);

        return redirect()->route('production.maintenance.index')->with('saved', __('production::message.mp_saved'));
    }

    public function togglePlan(MaintenancePlan $plan): RedirectResponse
    {
        $plan->forceFill(['is_active' => ! $plan->is_active])->save();

        return redirect()->route('production.maintenance.index')->with('saved', __('production::message.mp_saved'));
    }

    public function service(Request $request, MaintenancePlan $plan): RedirectResponse
    {
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
        ]);
        $this->maintenance->service($plan, (string) $data['starts_at'], isset($data['minutes']) ? (int) $data['minutes'] : null);

        return redirect()->route('production.maintenance.index')->with('saved', __('production::message.mp_serviced', ['name' => $plan->name]));
    }

    public function breakdown(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'work_center_id' => ['required', 'integer', Rule::exists('prd_work_centers', 'id')->where('company_id', CompanyContext::id())->whereNull('deleted_at')],
            'starts_at' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:300'],
        ]);
        $center = WorkCenter::query()->findOrFail((int) $data['work_center_id']);
        $this->maintenance->breakdown($center, (string) $data['starts_at'], (string) $data['reason']);

        return redirect()->route('production.maintenance.index')->with('notice', __('production::message.down_logged', ['center' => $center->code]));
    }

    public function repaired(Request $request, Downtime $downtime): RedirectResponse
    {
        $data = $request->validate(['ends_at' => ['required', 'date']]);
        $this->maintenance->repaired($downtime, (string) $data['ends_at']);

        return redirect()->route('production.maintenance.index')->with('saved', __('production::message.down_repaired', ['center' => $downtime->workCenter?->code]));
    }

    public function oee(Request $request): View
    {
        $to = $this->day($request->query('to'), CarbonImmutable::today());
        $from = $this->day($request->query('from'), $to->startOfMonth());
        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }
        // ⓘ এক বছরের বেশি নয় — দিনে দিনে গোনে
        if ($from->diffInDays($to) > 366) {
            $from = $to->subDays(366);
        }

        return view('production::maintenance.oee', [
            'menu' => $this->menu->forUser($request->user()),
            'from' => $from,
            'to' => $to,
            'rows' => $this->maintenance->oee($from, $to),
        ]);
    }

    private function day(mixed $value, CarbonImmutable $default): CarbonImmutable
    {
        try {
            return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->startOfDay() : $default;
        } catch (\Throwable) {
            return $default;
        }
    }
}
