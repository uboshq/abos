<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Models\User;
use App\Modules\SalesIntel\Models\Connect\CodeMap;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\Connect\CodeBook;
use App\Modules\SalesIntel\Services\Connect\WaitingEntries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * বিক্রয় দল — SR → AM → RSM → DSM/DDSM → NSM → GM → CEO (সেলস ইন্টেলিজেন্স ধাপ ২; নমুনা "এলাকা ও দল" পর্দা ৩–৪, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ উপরওয়ালা কড়াভাবে উঁচু ধাপের, এই কোম্পানির, চালু ([[TeamMember::mayReportTo()]]); নিজের অধীনের কারো অধীনে নিজে নয়।
 * ⛔ কোড কোম্পানিতে একটাই; লগইন ঐচ্ছিক, কিন্তু একজন ব্যবহারকারী কেবল একজন সদস্যের — আর কেবল এই কোম্পানির ব্যবহারকারী।
 * ⛔ পদ নামালে যাঁরা তাঁর অধীনে আছেন তাঁরা আর নিচে থাকেন না — তাই অধীনে কেউ থাকলে পদ নামানো যায় না।
 */
final class TeamMemberController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:sales_intel.master.view', only: ['index']),
            new Middleware('can:sales_intel.master.manage', only: ['create', 'store', 'edit', 'update']),
        ];
    }

    public function index(Request $request): View
    {
        $list = TeamMember::query()->with(['boss', 'geoUnit', 'user'])
            ->when(trim(PhoneInput::text($request, 'q')) ?: null, fn ($query, $term) => $query->where(
                fn ($w) => $w->where('code', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")
            ))
            ->tap(function ($q) use ($request): void {
                // ⭐ মূল ক্রম পদ ধরে, উঁচু আগে — নমুনার মতো (CEO → … → SR), একই পদে কোড ধরে; বাকিগুলো মান-বারের ক্রম
                if (! in_array($request->query('sort'), ['name_az', 'code', 'newest'], true)) {
                    $q->orderByRaw('FIELD(si_team_members.position, '.implode(', ', array_fill(0, count(self::positions()), '?')).')', array_keys(self::positions()))
                        ->orderBy('code')->orderBy('id');

                    return;
                }
                ListSort::apply($q, $request, ['name_az' => ['name', 'asc'], 'code' => ['code', 'asc'], 'newest' => ['id', 'desc']]);
            });

        $filters = Columns::set([
            Columns::is('position', __('sales_intel::team.position'), 'position', self::positions()),
            Columns::is('area', __('sales_intel::team.area'), 'geo_unit_id', $this->areas()),
            Columns::is('active', __('sales_intel::field.status'), 'is_active', ['1' => __('sales_intel::message.active'), '0' => __('sales_intel::message.inactive')]),
        ]);
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at', by: 'user_id'));
        $filters->apply($list, $request);

        // ⓘ নিচের পট্টি — পদ ধরে কতজন (গোটা দলের, ছাঁকনির পরে)
        $byPosition = (clone $list)->reorder()->selectRaw('position, COUNT(*) AS n')->groupBy('position')->pluck('n', 'position');
        $counts = [];
        foreach (self::positions() as $key => $label) {
            if ((int) ($byPosition[$key] ?? 0) > 0) {
                $counts[] = ['label' => $label, 'value' => (string) $byPosition[$key]];
            }
        }

        return view('sales_intel::team.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'members' => $list->paginate(PerPage::of())->withQueryString(),
            'positionCounts' => $counts,
            'q' => $request->query('q'),
        ]);
    }

    public function create(Request $request): View
    {
        $member = new TeamMember(['is_active' => true, 'position' => 'sr']);
        // ⭐ কোড মেলানোর পাতা থেকে "নতুন SR বানান" (নমুনা v6-এর পর্দা ২৫) — তাদের নাম আর ফোন আগে থেকে বসানো
        $code = $this->codeRow($request);
        if ($code !== null) {
            $member->fill(['name' => (string) $code->hint_name, 'phone' => $code->hint_phone]);
        }

        return $this->form($request, $member, $code);
    }

    public function store(Request $request): RedirectResponse
    {
        $code = $this->codeRow($request);
        $member = new TeamMember;
        $done = DB::transaction(function () use ($request, $member, $code): ?array {
            $member->fill($this->validated($request, null))->save();
            if ($code === null) {
                return null;
            }
            // ⛔ মেলানো কেবল SR পদে — অন্য পদের মানুষ SR কোডে বসে না
            if ($member->position !== 'sr') {
                throw ValidationException::withMessages(['position' => __('sales_intel::team.code_needs_sr')]);
            }
            app(CodeBook::class)->map($code, (int) $member->id, (int) $request->user()->id);

            return ['code' => $code->their_code];
        });

        if ($done !== null && $code !== null) {
            $retry = app(WaitingEntries::class)->retry($code->key);

            return redirect()->route('sales_intel.connect.codes', ['key' => $code->api_key_id, 'tab' => 'sr'])
                ->with('saved', __('sales_intel::connect.codes.new_sr_done', ['name' => $member->name] + $done + $retry));
        }

        return redirect()->route('sales_intel.team.index')->with('saved', __('sales_intel::message.saved', ['name' => $member->name]));
    }

    /**
     * ⓘ `code_map` — এই কোম্পানির, SR রকমের, এখনো না-মেলানো একটা কোড; আর মেলানোর চাবি (`sales_intel.settings.manage`) থাকলে তবে।
     *   ভুল বা পুরোনো হলে ৪০৪ নয়, সাধারণ নতুন সদস্যের ফর্ম — কেবল মেলানোটা হয় না।
     */
    private function codeRow(Request $request): ?CodeMap
    {
        $id = $request->input('code_map');
        if (! is_numeric($id) || ! $request->user()?->can('sales_intel.settings.manage')) {
            return null;
        }
        $row = CodeMap::query()->where('kind', 'sr')->whereNull('our_id')->find((int) $id);

        return $row instanceof CodeMap ? $row : null;
    }

    public function edit(Request $request, TeamMember $teamMember): View
    {
        return $this->form($request, $teamMember);
    }

    public function update(Request $request, TeamMember $teamMember): RedirectResponse
    {
        $teamMember->fill($this->validated($request, $teamMember))->save();

        return redirect()->route('sales_intel.team.index')->with('saved', __('sales_intel::message.saved', ['name' => $teamMember->name]));
    }

    /** @return array<string, string> পদ → নাম, উঁচু থেকে নিচু */
    public static function positions(): array
    {
        $out = [];
        foreach (array_reverse(array_keys(TeamMember::RANKS)) as $position) {
            $out[$position] = (string) __('sales_intel::team.position_'.$position);
        }

        return $out;
    }

    private function form(Request $request, TeamMember $member, ?CodeMap $code = null): View
    {
        $rank = TeamMember::RANKS[$member->position] ?? 1;
        $below = $member->exists ? $this->belowIds($member) : [];

        return view('sales_intel::team.form', [
            'menu' => $this->menu->forUser($request->user()),
            'member' => $member,
            // ⓘ উপরওয়ালা: চালু, নিজে নন, নিজের অধীনের কেউ নন — উঁচু পদ আগে; ভুল ধাপ বাছলে সেবা ফেরায়
            'bosses' => TeamMember::query()->where('is_active', true)->get()
                ->reject(fn (TeamMember $b) => $b->id === $member->id || in_array($b->id, $below, true) || (TeamMember::RANKS[$b->position] ?? 0) <= $rank)
                ->sortBy([fn ($a, $b) => (TeamMember::RANKS[$a->position] ?? 0) <=> (TeamMember::RANKS[$b->position] ?? 0), fn ($a, $b) => strnatcmp($a->code, $b->code)])
                ->mapWithKeys(fn (TeamMember $b) => [$b->id => $b->code.' · '.$b->name.' ('.__('sales_intel::team.position_'.$b->position).')'])->all(),
            'areas' => $this->areas(onlyActive: true),
            'users' => $this->freeUsers($member),
            'hasReports' => $member->exists && $member->reports()->exists(),
            'codeRow' => $code,
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?TeamMember $member): array
    {
        $company = CompanyContext::id();

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('si_team_members', 'code')->where('company_id', $company)->ignore($member?->id)],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'position' => ['required', Rule::in(array_keys(TeamMember::RANKS))],
            'reports_to_id' => ['nullable', 'integer', Rule::exists('si_team_members', 'id')->where('company_id', $company)->where('is_active', true)->whereNull('deleted_at')],
            'geo_unit_id' => ['nullable', 'integer', Rule::exists('si_geo_units', 'id')->where('company_id', $company)->whereNull('deleted_at')],
            // ⛔ কেবল এই কোম্পানির ব্যবহারকারী, আর যিনি অন্য সদস্যের সাথে যুক্ত নন
            'user_id' => ['nullable', 'integer', Rule::in(array_keys($this->freeUsers($member))),
                Rule::unique('si_team_members', 'user_id')->where('company_id', $company)->ignore($member?->id)],
            'joined_on' => ['nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $boss = isset($data['reports_to_id']) ? TeamMember::query()->find((int) $data['reports_to_id']) : null;

        if (! TeamMember::mayReportTo($data['position'], $boss)) {
            throw ValidationException::withMessages(['reports_to_id' => __('sales_intel::team.boss_must_be_higher')]);
        }

        if ($member !== null && $boss !== null && ($boss->id === $member->id || in_array($boss->id, $this->belowIds($member), true))) {
            throw ValidationException::withMessages(['reports_to_id' => __('sales_intel::team.not_under_own_report')]);
        }

        if ($member !== null && (TeamMember::RANKS[$data['position']] ?? 0) < (TeamMember::RANKS[$member->position] ?? 0)
            && $member->reports()->where('is_active', true)->get()->contains(fn (TeamMember $r) => ! TeamMember::mayReportTo($r->position, new TeamMember(['position' => $data['position']])))) {
            throw ValidationException::withMessages(['position' => __('sales_intel::team.position_locked')]);
        }

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    /** @return list<int> এই মানুষের অধীনে যাঁরা আছেন — সব ধাপ নিচে পর্যন্ত */
    private function belowIds(TeamMember $member): array
    {
        $out = [];
        $wave = [$member->id];
        for ($i = 0; $i < 10 && $wave !== []; $i++) {
            $wave = TeamMember::query()->whereIn('reports_to_id', $wave)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $wave = array_values(array_diff($wave, $out, [$member->id]));
            $out = [...$out, ...$wave];
        }

        return $out;
    }

    /** @return array<int|string, string> এলাকার ঘর — স্তরের নাম আগে */
    private function areas(bool $onlyActive = false): array
    {
        return GeoUnit::query()->when($onlyActive, fn ($q) => $q->where('is_active', true))->get()
            ->sortBy(fn (GeoUnit $g) => array_search($g->level, GeoUnit::LEVELS, true).'|'.$g->code, SORT_NATURAL)
            ->mapWithKeys(fn (GeoUnit $g) => [$g->id => __('sales_intel::geo.level_'.$g->level).' · '.$g->code.' · '.$g->name_bn])->all();
    }

    /** @return array<int, string> এই কোম্পানির ব্যবহারকারী, যিনি অন্য কোনো সদস্যের সাথে যুক্ত নন (এই মানুষের নিজেরটা থাকে) */
    private function freeUsers(?TeamMember $member): array
    {
        $taken = TeamMember::query()->whereNotNull('user_id')->when($member?->id, fn ($q, $id) => $q->whereKeyNot($id))->pluck('user_id')->all();

        return User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->whereNotIn('id', $taken)
            ->orderBy('name')->get(['id', 'name', 'email'])
            ->mapWithKeys(fn (User $u) => [$u->id => $u->name.' · '.$u->email])->all();
    }
}
