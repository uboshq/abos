<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Masters;

use App\Core\Engines\Duplication\DuplicationEngine;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\ProfessionalBranch;
use App\Modules\Beauty\Models\ProfessionalSkill;
use App\Modules\Beauty\Models\Skill;
use App\Modules\Beauty\Support\Lists\ProfessionalListFilters;
use App\Modules\Beauty\Support\OtherModules;
use App\Modules\Hr\Models\Employee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ বিউটি B1 — কর্মী (abos-64): HR কর্মচারী বাছাই, লগইন (কর্মীর ফোন "আমার দিন"), স্তর, engagement, শাখা আর সাময়িক বদলি,
 *   দক্ষতা আর সার্টিফিকেটের মেয়াদ, অনলাইনে দেখা যাবে কি না।
 *
 * ⓘ engagement = staff (বেতনের কর্মী) · freelance · chair_rental — কমিশনের ধরন (PayTerm) আলাদা, Service Mgt-এর পর্দায়।
 * ⓘ সাময়িক বদলি = bw_professional_branches (from–to); শিফট আর বুকিং সেই শাখায় তখন চলে।
 * ⓘ একজন HR কর্মচারী একজন কর্মীতেই, একটা লগইনও একজনেই — নইলে বেতন আর "আমার দিন" দুই জায়গায় যেত।
 */
final class ProfessionalController extends Controller
{
    public const PARTS = ['skill', 'branch'];

    public const ENGAGEMENTS = ['staff', 'freelance', 'chair_rental'];

    /** এত দিনের মধ্যে সার্টিফিকেট ফুরোলে তালিকায় সতর্কতা */
    public const CERT_WARN_DAYS = 30;

    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        $list = Professional::query()
            ->when($q !== '', fn ($w) => $w->where('display_name', 'like', '%'.$q.'%'))
            ->tap(fn ($w) => ListSort::apply($w, $request, ProfessionalListFilters::SORTS));
        // ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026) — ছাঁকনি নিজের শ্রেণিতে ([[ProfessionalListFilters]])
        $filters = ProfessionalListFilters::set();
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at'));
        $filters->apply($list, $request);
        $rows = $list->paginate(PerPage::of())->withQueryString();
        $ids = $rows->pluck('id');
        $soon = Carbon::today()->addDays(self::CERT_WARN_DAYS)->toDateString();

        return view('beauty::masters.professional.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'q' => $q,
            'branches' => Branch::query()->get()->keyBy('id'),
            'skillCount' => ProfessionalSkill::query()->whereIn('professional_id', $ids)->selectRaw('professional_id, count(*) as n')->groupBy('professional_id')->pluck('n', 'professional_id'),
            'expiring' => ProfessionalSkill::query()->whereIn('professional_id', $ids)->whereNotNull('certified_until')->where('certified_until', '<=', $soon)
                ->selectRaw('professional_id, min(certified_until) as d')->groupBy('professional_id')->pluck('d', 'professional_id'),
            'canEdit' => (bool) $request->user()?->can('beauty.professional.manage'),
        ]);
    }

    /** ⭐ চালু/বন্ধ — তালিকার সারির ⋮ মেনু থেকে (মালিকের আদেশ, 19 ডিসেম্বর 2026); বদল ইতিহাসে থাকে (IsAudited) */
    public function toggle(Professional $professional): RedirectResponse
    {
        $professional->forceFill(['active' => ! $professional->active])->save();

        return back()->with('status', __($professional->active ? 'beauty::list.action.activated' : 'beauty::list.action.deactivated', ['name' => $professional->display_name]));
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Professional(['tier' => 'senior', 'engagement' => 'staff', 'online_visible' => true, 'active' => true, 'home_branch_id' => CompanyContext::branchId()]));
    }

    public function store(Request $request): RedirectResponse
    {
        $pro = Professional::query()->create($this->validated($request, null));

        return redirect()->route('beauty.professional.edit', $pro->public_id)->with('status', __('beauty::master.saved'));
    }

    public function edit(Request $request, Professional $professional): View
    {
        return $this->form($request, $professional);
    }

    public function update(Request $request, Professional $professional): RedirectResponse
    {
        $data = $this->validated($request, $professional);
        DB::transaction(function () use ($professional, $data): void {
            Professional::query()->whereKey($professional->id)->lockForUpdate()->first();
            $professional->update($data);
        });

        return redirect()->route('beauty.professional.edit', $professional->public_id)->with('status', __('beauty::master.saved'));
    }

    public function addPart(Request $request, Professional $professional, string $kind): RedirectResponse
    {
        if ($kind === 'skill') {
            $data = $request->validate([
                'skill_id' => ['nullable', 'integer', ServiceController::mine(Skill::class)],
                'new_skill' => ['nullable', 'required_without:skill_id', 'string', 'max:120'],
                'level' => ['required', 'integer', 'between:1,5'],
                'certified_until' => ['nullable', 'date'],
            ]);
            if (($data['skill_id'] ?? null) === null) {
                $name = trim((string) $data['new_skill']);
                $data['skill_id'] = (int) (Skill::query()->where('name', $name)->value('id') ?? Skill::query()->create(['name' => $name])->id);
            }
            unset($data['new_skill']);
            // একই দক্ষতা দুইবার নয় — নতুন স্তর/মেয়াদ আগেরটাকে বদলায়
            ProfessionalSkill::query()->updateOrCreate(['professional_id' => $professional->id, 'skill_id' => $data['skill_id']],
                ['level' => $data['level'], 'certified_until' => $data['certified_until'] ?? null]);
        } else {
            $data = $request->validate([
                'branch_id' => ['required', 'integer', ServiceController::mine(Branch::class)],
                'from' => ['required', 'date'],
                'to' => ['nullable', 'date', 'after_or_equal:from'],
            ]);
            ProfessionalBranch::query()->create([...$data, 'professional_id' => $professional->id]);
        }

        return redirect()->to(route('beauty.professional.edit', $professional->public_id).'?tab='.$kind)->with('status', __('beauty::master.saved'));
    }

    public function dropPart(Professional $professional, string $kind, string $part): RedirectResponse
    {
        $class = $kind === 'skill' ? ProfessionalSkill::class : ProfessionalBranch::class;
        $class::query()->where('professional_id', $professional->id)->where('public_id', $part)->firstOrFail()->delete();

        return redirect()->to(route('beauty.professional.edit', $professional->public_id).'?tab='.$kind)->with('status', __('beauty::master.removed'));
    }

    private function form(Request $request, Professional $pro): View
    {
        $id = $pro->exists ? (int) $pro->id : 0;
        $cid = (int) CompanyContext::id();

        return view('beauty::masters.professional.form', [
            'menu' => $this->menu->forUser($request->user()),
            'pro' => $pro,
            'tab' => in_array($request->query('tab'), self::PARTS, true) ? PhoneInput::text($request, 'tab') : 'skill',
            // ⓘ HR বন্ধ থাকলে কর্মচারীর তালিকা নয় — ঘরটাই লুকায় ([[\App\Modules\Beauty\Support\OtherModules]])
            'employees' => OtherModules::on('hr') ? Employee::query()->orderBy('code')->limit(1000)->get(['id', 'code', 'name_en']) : null,
            'users' => User::query()->whereHas('companies', fn ($c) => $c->whereKey($cid))->orderBy('name')->limit(1000)->get(['id', 'name', 'email']),
            'branches' => Branch::query()->get(),
            'skills' => Skill::query()->orderBy('name')->get(['id', 'name']),
            'mySkills' => ProfessionalSkill::query()->where('professional_id', $id)->get(),
            'moves' => ProfessionalBranch::query()->where('professional_id', $id)->orderByDesc('from')->get(),
            'canEdit' => (bool) $request->user()?->can('beauty.professional.manage'),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Professional $pro): array
    {
        $cid = CompanyContext::id();
        // ⓘ HR বন্ধ: কর্মচারীর ঘর পাতায় নেই, আর পাঠালেও নেওয়া হয় না — আগের বাঁধন যেমন ছিল তেমন থাকে
        if (! OtherModules::on('hr')) {
            $request->request->remove('employee_id');
        }
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'employee_id' => ['nullable', 'integer', ServiceController::mine(Employee::class),
                Rule::unique('bw_professionals', 'employee_id')->where('company_id', $cid)->ignore($pro?->id)],
            'user_id' => ['nullable', 'integer', Rule::exists('company_user', 'user_id')->where('company_id', $cid),
                Rule::unique('bw_professionals', 'user_id')->where('company_id', $cid)->ignore($pro?->id)],
            'bio' => ['nullable', 'string', 'max:2000'],
            'gender' => ['nullable', Rule::in(['female', 'male'])],
            'tier' => ['required', Rule::in(ServiceController::TIERS)],
            'engagement' => ['required', Rule::in(self::ENGAGEMENTS)],
            'home_branch_id' => ['nullable', 'integer', ServiceController::mine(Branch::class)],
            'online_visible' => ['nullable', 'boolean'],
            'active' => ['nullable', 'boolean'],
            'allow_duplicate' => ['nullable', 'boolean'],
        ]);
        app(DuplicationEngine::class)->check(Professional::class, $data, $pro?->id);

        return [...$data, 'online_visible' => $request->boolean('online_visible'), 'active' => $request->boolean('active')];
    }
}
