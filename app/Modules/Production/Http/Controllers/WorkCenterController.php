<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Core\Concerns\SortsLists;
use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\FilterSet;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Core\Support\PlainNumber;
use App\Http\Controllers\Controller;
use App\Modules\Production\Models\WorkCenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ কাজের জায়গা — মেশিন, লাইন, হাতের কাজ; ঘণ্টায় শ্রম আর মেশিনের হার (প্রোডাকশন স্যুট ধাপ ৪, ২২ ডিসেম্বর ২০২৬)।
 * ⓘ মোছা নেই, বন্ধ আছে — পুরনো আদেশের সময় আর BOM-এর ধাপ এই জায়গার নাম ধরে রাখে।
 */
class WorkCenterController extends Controller
{
    use SortsLists;

    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request): View
    {
        $set = new FilterSet([
            (new ChoiceFacet('kind', __('production::field.wc_kind'), collect(WorkCenter::KINDS)->mapWithKeys(fn (string $k) => [$k => [
                'label' => __('production::field.wc_kind_'.$k), 'apply' => fn (Builder $q) => $q->where('kind', $k),
            ]])->all()))->look('violet', '◈'),
            (new ChoiceFacet('state', __('production::field.state'), [
                'active' => ['label' => __('production::field.active'), 'apply' => fn (Builder $q) => $q->where('is_active', true)],
                'inactive' => ['label' => __('production::field.inactive'), 'apply' => fn (Builder $q) => $q->where('is_active', false)],
            ], default: 'active'))->look('green', '✓'),
        ]);

        $base = fn () => WorkCenter::query()->when(PhoneInput::text($request, 'q') !== '', function (Builder $q) use ($request) {
            $term = '%'.PhoneInput::text($request, 'q').'%';
            $q->where(fn (Builder $w) => $w->where('code', 'like', $term)->orWhere('name_en', 'like', $term)->orWhere('name_bn', 'like', $term));
        });

        $query = $base();
        $set = $set->plus(Standard::facets($base(), dates: 'created_at', by: 'created_by'));
        $set->apply($query, $request);
        $sort = $this->applySort($query, $request, [
            'code' => fn ($q) => $q->orderBy('code'),
            'recent' => fn ($q) => $q->orderByDesc('id'),
        ]);

        return view('production::workcenter.index', [
            'menu' => $this->menu->forUser($request->user()),
            'centers' => $query->paginate(PerPage::of())->withQueryString(),
            /*
             * ⭐ সর্বমোট — সব কাজের জায়গা এক ঘণ্টা চললে শ্রম আর মেশিনের খরচ (পুরো ছাঁকা তালিকা, পাতা নয়); কারখানার ঘণ্টার দাম।
             *   ⓘ সব পাতার টাকার তালিকার একই নিয়ম (EveryMoneyListShowsAGrandTotalTest)
             */
            'grand' => [
                'labour_rate' => (string) (clone $query)->reorder()->sum('labour_rate'),
                'machine_rate' => (string) (clone $query)->reorder()->sum('machine_rate'),
            ],
            'filters' => Panel::of($set, $base, $request),
            'q' => $request->query('q'),
            'sort' => $sort,
            'sortOptions' => ['code' => __('production::field.sort_code'), 'recent' => __('production::field.sort_recent')],
        ]);
    }

    public function create(Request $request): View
    {
        return view('production::workcenter.form', [
            'menu' => $this->menu->forUser($request->user()),
            'center' => new WorkCenter(['kind' => 'machine', 'is_active' => true, 'labour_rate' => '0', 'machine_rate' => '0',
                'shifts' => 1, 'shift_hours' => '8', 'units' => 1, 'efficiency' => '100', 'off_days' => '5']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $center = new WorkCenter(['company_id' => CompanyContext::id(), 'created_by' => auth()->id()]);
        $center->fill($this->validated($request, null))->save();

        return redirect()->route('production.workcenter.index')->with('saved', __('production::message.wc_saved'));
    }

    public function edit(Request $request, WorkCenter $center): View
    {
        return view('production::workcenter.form', ['menu' => $this->menu->forUser($request->user()), 'center' => $center]);
    }

    public function update(Request $request, WorkCenter $center): RedirectResponse
    {
        $center->fill($this->validated($request, $center))->save();

        return redirect()->route('production.workcenter.index')->with('saved', __('production::message.wc_saved'));
    }

    public function toggle(WorkCenter $center): RedirectResponse
    {
        $center->forceFill(['is_active' => ! $center->is_active])->save();

        return redirect()->route('production.workcenter.index')->with('saved', __('production::message.wc_saved'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?WorkCenter $center): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('prd_work_centers', 'code')->where('company_id', CompanyContext::id())->ignore($center?->id)],
            'name_en' => ['required', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'kind' => ['required', Rule::in(WorkCenter::KINDS)],
            'labour_rate' => ['required', 'numeric', PlainNumber::RULE, 'min:0'],
            'machine_rate' => ['required', 'numeric', PlainNumber::RULE, 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:300'],
            // ⭐ ধারণক্ষমতা (দ্বিতীয় ভাগ, কাজ ৩) — দিনে শিফট × ঘণ্টা ২৪-এর বেশি নয়
            // ⓘ ঐচ্ছিক — পুরনো ডাক (ডেমো, API) এগুলো পাঠায় না; না এলে আগের মান, নতুনে ১ শিফট × ৮ ঘণ্টা × ১ × ১০০%
            'shifts' => ['nullable', 'integer', 'min:0', 'max:3'],
            'shift_hours' => ['nullable', 'numeric', PlainNumber::RULE, 'min:0', 'max:24'],
            'units' => ['nullable', 'integer', 'min:0', 'max:999'],
            'efficiency' => ['nullable', 'numeric', PlainNumber::RULE, 'min:1', 'max:200'],
            'off_days' => ['nullable', 'array'],
            'off_days.*' => ['integer', Rule::in(WorkCenter::WEEKDAYS)],
        ]);

        foreach (['shifts' => 1, 'shift_hours' => '8', 'units' => 1, 'efficiency' => '100'] as $key => $default) {
            $data[$key] = ($data[$key] ?? null) ?? $center->{$key} ?? $default;
        }

        if (bccomp(bcmul((string) (int) $data['shifts'], (string) $data['shift_hours'], 4), '24', 4) > 0) {
            throw ValidationException::withMessages(['shift_hours' => __('production::message.cap_day_over_24')]);
        }

        // ⓘ ফর্ম `off_days_sent` পাঠায় — সব খালি রাখা মানে "ছুটি নেই"; যে ডাক ঘরটাই পাঠায় না, তার আগের মান (নতুনে শুক্র) থাকে
        if ($request->boolean('off_days_sent') || array_key_exists('off_days', $data)) {
            $off = array_values(array_unique(array_map('intval', $data['off_days'] ?? [])));
            sort($off);
            $data['off_days'] = implode(',', $off);
        } else {
            $data['off_days'] = $center->off_days ?? '5';
        }

        return [...$data, 'is_active' => (bool) ($data['is_active'] ?? false)];
    }
}
