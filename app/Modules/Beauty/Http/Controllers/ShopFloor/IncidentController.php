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
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\ShopFloor\Incident;
use App\Modules\Beauty\Support\BranchClock;
use App\Modules\Beauty\Support\BranchWall;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ বিউটি — ঘটনার খাতা (মালিকের চূড়ান্ত পরিকল্পনা §13-91; CO ১৯ ডিসেম্বর ২০২৬):
 *   দুর্ঘটনা (পোড়া, কাটা, অ্যালার্জি), গ্রাহকের অভিযোগ, জিনিসের ক্ষতি — কোন শাখায়, কখন, কে, কত গুরুতর;
 *   খোলা থাকে যতক্ষণ না ম্যানেজার কী করা হলো লিখে বন্ধ করেন।
 * ⓘ সময় শাখার ঘড়িতে লেখা, রাখা UTC-তে ([[BranchClock::zone()]]); শাখা নাগালের ভেতরের, লেখার আগে [[BranchWall::guard()]]।
 */
final class IncidentController extends Controller
{
    public const REPORT = 'beauty.incident.report';

    public const CLOSE = 'beauty.incident.close';

    public function __construct(private readonly MenuBuilder $menu, private readonly DataScope $scope) {}

    public function index(Request $request): View
    {
        $branches = $this->branches($request);
        $data = $request->validate([
            'state' => ['nullable', Rule::in(['open', 'closed'])],
            'kind' => ['nullable', Rule::in(Incident::KINDS)],
            'severity' => ['nullable', Rule::in(Incident::SEVERITIES)],
            'branch' => ['nullable', 'integer', Rule::in(array_keys($branches))],
        ]);
        [$from, $to] = \App\Modules\Beauty\Support\BeautyLists::range($request);
        $query = Incident::query()->with(['customer', 'professional', 'reporter'])->whereIn('branch_id', array_keys($branches))
            ->when($data['state'] ?? null, fn ($q, $s) => $q->where('state', $s))
            ->when($data['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($data['severity'] ?? null, fn ($q, $k) => $q->where('severity', $k))
            ->when($data['branch'] ?? null, fn ($q, $b) => $q->where('branch_id', (int) $b))
            ->when($from, fn ($q) => $q->where('occurred_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('occurred_at', '<', \Carbon\CarbonImmutable::parse($to)->addDay()->toDateString()));
        $sort = \App\Modules\Beauty\Support\BeautyLists::sort($query, $request, [
            'open_first' => fn ($q) => $q->orderByRaw("CASE WHEN state = 'open' THEN 0 ELSE 1 END")->orderByDesc('occurred_at'),
            'recent' => fn ($q) => $q->orderByDesc('occurred_at'),
            'oldest' => fn ($q) => $q->orderBy('occurred_at'),
        ]);
        $rows = $query->paginate(PerPage::of())->withQueryString();

        return view('beauty::shop-floor.incidents', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows, 'branches' => $branches, 'state' => $data['state'] ?? null, 'kind' => $data['kind'] ?? null, 'sort' => $sort,
            'filters' => \App\Modules\Beauty\Support\BeautyListFilters::incidents($request, $branches),
            'professionals' => Professional::query()->where('active', true)->orderBy('display_name')->pluck('display_name', 'id')->all(),
            'open' => Incident::query()->whereIn('branch_id', array_keys($branches))->where('state', 'open')->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'kind' => ['required', Rule::in(Incident::KINDS)],
            'severity' => ['required', Rule::in(Incident::SEVERITIES)],
            'occurred_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('company_id', CompanyContext::id())],
            'professional_id' => ['nullable', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', CompanyContext::id())],
            'summary' => ['required', 'string', 'max:500'],
            'action_taken' => ['nullable', 'string', 'max:500'],
        ]);
        $branch = (int) $data['branch_id'];
        BranchWall::guard($request->user(), $branch);
        $tz = BranchClock::zone($branch);
        $at = CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $data['occurred_at'], $tz);
        if ($at === null || $at->greaterThan(CarbonImmutable::now($tz)->addMinutes(5))) {
            return back()->withErrors(['occurred_at' => __('beauty::shopfloor.future')])->withInput();
        }
        Incident::query()->create([
            'branch_id' => $branch, 'kind' => $data['kind'], 'severity' => $data['severity'], 'occurred_at' => $at->utc(),
            'customer_id' => $data['customer_id'] ?? null, 'professional_id' => $data['professional_id'] ?? null,
            'summary' => $data['summary'], 'action_taken' => $data['action_taken'] ?? null,
            'state' => 'open', 'reported_by' => $request->user()->id,
        ]);

        return redirect()->route('beauty.incident.index')->with('status', __('beauty::shopfloor.reported'));
    }

    public function close(Request $request, Incident $incident): RedirectResponse
    {
        BranchWall::guard($request->user(), (int) $incident->branch_id);
        $data = $request->validate(['action_taken' => ['required', 'string', 'max:500']]);
        if ($incident->state === 'closed') {
            return back()->with('error', __('beauty::shopfloor.already_closed'));
        }
        $incident->update(['action_taken' => $data['action_taken'], 'state' => 'closed', 'closed_by' => $request->user()->id, 'closed_at' => now()]);

        return redirect()->route('beauty.incident.index')->with('status', __('beauty::shopfloor.closed'));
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
