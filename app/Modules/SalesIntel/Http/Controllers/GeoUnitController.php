<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Models\User;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\GeoUnit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ভূগোল ও এলাকা — বিভাগ → অঞ্চল → এলাকা → টেরিটরি, গাছ হিসেবে (সেলস ইন্টেলিজেন্স ধাপ ২; নমুনা "এলাকা ও দল", মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ তালিকা গাছের ক্রমে: প্রতিটা ঘরের নিচে তার নিজের ঘরগুলো, কোড ধরে। ▸/▾ চাপলে সেই ঘরের নিচটা বন্ধ/খোলা (`?closed=`), জাভাস্ক্রিপ্ট ছাড়া।
 *    খোঁজা, ছাঁকনি বা অন্য ক্রম বাছলে গাছ ভাঙে না — মেলা ঘরগুলো একই গভীরতায় থাকে, কেবল বাকিগুলো বাদ।
 * ⓘ "ডিস্ট্রিবিউটর" কলাম নিচের সব টেরিটরির চালু ডিস্ট্রিবিউটর মিলিয়ে।
 * ⛔ উপরের ঘর ঠিক এক ধাপ উপরের, এই কোম্পানির, চালু ([[GeoUnit::canBeChildOf()]]); নিজের নিচের কোনো ঘরের নিচে নিজে বসে না।
 * ⛔ যে ঘরের নিচে ঘর বা ডিস্ট্রিবিউটর আছে, তার স্তর বদলানো যায় না — নইলে গাছ ভাঙত।
 */
final class GeoUnitController implements HasMiddleware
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
        $all = GeoUnit::query()->with(['parent', 'manager'])->withCount('children')->get();
        $tree = $this->treeOrder($all);

        $match = GeoUnit::query()
            ->when(trim(PhoneInput::text($request, 'q')) ?: null, fn ($query, $term) => $query->where(
                fn ($w) => $w->where('code', 'like', "%{$term}%")->orWhere('name_bn', 'like', "%{$term}%")->orWhere('name_en', 'like', "%{$term}%")
            ));
        $filters = Columns::set([
            Columns::is('level', __('sales_intel::geo.level'), 'level', self::levels()),
            Columns::is('active', __('sales_intel::field.status'), 'is_active', ['1' => __('sales_intel::message.active'), '0' => __('sales_intel::message.inactive')]),
        ]);
        $whole = clone $match;
        $filters->apply($match, $request);
        // ⓘ খোঁজা বা কোনো ছাঁকনি বাছা — তখন "বন্ধ" ঘরের নিচটাও খোঁজার ফলে আসে
        $narrowed = $request->filled('q') || $request->filled('level') || $request->filled('active');

        $sort = is_string($request->query('sort')) && in_array($request->query('sort'), ['code', 'name_az'], true) ? PhoneInput::text($request, 'sort') : 'tree';
        $ids = array_flip($match->pluck('id')->all());
        $closed = $this->closed($request);

        $rows = $tree->filter(fn (array $r) => isset($ids[$r['unit']->id]));
        if ($sort === 'tree' && ! $narrowed) {
            // ⓘ বন্ধ ঘরের নিচের সব ঘর বাদ — গাছের ক্রমে আগে আসা বন্ধ পূর্বপুরুষ দেখে
            $rows = $rows->reject(fn (array $r) => array_intersect($r['ancestors'], $closed) !== []);
        } elseif ($sort !== 'tree') {
            $rows = $rows->sortBy(fn (array $r) => $sort === 'code' ? $r['unit']->code : $r['unit']->name_bn, SORT_NATURAL)
                ->map(fn (array $r) => ['depth' => 0] + $r);
        }
        // ⓘ তালিকা পায় ঘরটাই (মডেল) — গভীরতা আর গোনা পাশে বসানো, কখনো সংরক্ষণ হয় না (সারির মেনু মডেল পড়ে)
        $rows = $rows->values()->map(function (array $r): GeoUnit {
            $r['unit']->setAttribute('tree_depth', $r['depth']);
            $r['unit']->setAttribute('tree_distributors', $r['distributors']);

            return $r['unit'];
        });

        // ⓘ পাতায় ভাগ — গাছের ক্রম সব ঘর মিলিয়েই হয়, তাই ক্রম সাজানো সারিগুলোই পাতায় কাটা ([[paginate]])
        $paged = $this->paginate($rows, $request);

        $levelCounts = [];
        foreach (GeoUnit::LEVELS as $level) {
            $levelCounts[] = ['label' => __('sales_intel::geo.level_'.$level), 'value' => (string) $all->where('level', $level)->count()];
        }

        return view('sales_intel::geo.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'rows' => $paged,
            'treeView' => $sort === 'tree' && ! $narrowed,
            'closed' => $closed,
            'levelCounts' => $levelCounts,
            'q' => $request->query('q'),
        ]);
    }

    public function create(Request $request): View
    {
        $unit = new GeoUnit(['is_active' => true, 'level' => 'territory']);

        // ⓘ গাছের একটা ঘর থেকে "এর নিচে নতুন" — উপরের ঘর আর স্তর আগেই বসানো
        if ($parent = GeoUnit::query()->find((int) $request->query('parent'))) {
            $child = GeoUnit::LEVELS[array_search($parent->level, GeoUnit::LEVELS, true) + 1] ?? null;
            if ($child !== null) {
                $unit->level = $child;
                $unit->parent_id = $parent->id;
            }
        }

        return $this->form($request, $unit);
    }

    public function store(Request $request): RedirectResponse
    {
        $unit = new GeoUnit;
        $unit->fill($this->validated($request, null))->save();

        return redirect()->route('sales_intel.geography.index')->with('saved', __('sales_intel::message.saved', ['name' => $unit->name_bn]));
    }

    public function edit(Request $request, GeoUnit $geoUnit): View
    {
        return $this->form($request, $geoUnit);
    }

    public function update(Request $request, GeoUnit $geoUnit): RedirectResponse
    {
        $geoUnit->fill($this->validated($request, $geoUnit))->save();

        return redirect()->route('sales_intel.geography.index')->with('saved', __('sales_intel::message.saved', ['name' => $geoUnit->name_bn]));
    }

    /** @return array<string, string> স্তর → নাম, উপর থেকে নিচে */
    public static function levels(): array
    {
        $out = [];
        foreach (GeoUnit::LEVELS as $level) {
            $out[$level] = (string) __('sales_intel::geo.level_'.$level);
        }

        return $out;
    }

    /**
     * গাছের ক্রম — প্রতিটা সারি: ঘর, গভীরতা, পূর্বপুরুষদের id, নিচের চালু ডিস্ট্রিবিউটর (সব টেরিটরি মিলিয়ে)।
     *
     * ⓘ যে ঘরের উপরের ঘর মোছা (soft-delete) বা নেই, সেটা শেষে মূলের সারিতে — কোনো ঘর তালিকা থেকে হারায় না।
     *
     * @param  Collection<int, GeoUnit>  $all
     * @return Collection<int, array{unit: GeoUnit, depth: int, ancestors: list<int>, distributors: int}>
     */
    /**
     * গাছের ক্রমে সাজানো সারিগুলো পাতায় কাটা — প্রতি পাতায় PerPage::of(), খোঁজা-ছাঁকনি লিংকে থাকে।
     * ⓘ কেন query-র paginate() নয়: গাছের ক্রম (মা-ঘরের নিচে ছানা) আর বন্ধ ঘর লুকানো পুরো গাছ দেখে ঠিক হয়।
     *
     * @param  Collection<int, GeoUnit>  $rows
     * @return LengthAwarePaginator<int, GeoUnit>
     */
    private function paginate(Collection $rows, Request $request): LengthAwarePaginator
    {
        $page = LengthAwarePaginator::resolveCurrentPage();
        $per = PerPage::of();

        return new LengthAwarePaginator($rows->forPage($page, $per)->values(), $rows->count(), $per, $page,
            ['path' => $request->url(), 'query' => $request->query()]);
    }

    private function treeOrder(Collection $all): Collection
    {
        $byParent = $all->groupBy(fn (GeoUnit $u) => (int) $u->parent_id);
        $known = $all->keyBy('id');
        $direct = Distributor::query()->where('is_active', true)
            ->selectRaw('territory_id, COUNT(*) AS n')->groupBy('territory_id')->pluck('n', 'territory_id');

        $rows = [];
        $seen = [];
        $walk = function (GeoUnit $unit, int $depth, array $ancestors) use (&$walk, &$rows, &$seen, $byParent, $direct): int {
            $seen[$unit->id] = true;
            $i = count($rows);
            $rows[] = ['unit' => $unit, 'depth' => $depth, 'ancestors' => $ancestors, 'distributors' => 0];
            $sum = (int) ($direct[$unit->id] ?? 0);
            foreach (($byParent[$unit->id] ?? collect())->sortBy('code', SORT_NATURAL) as $child) {
                if (! isset($seen[$child->id])) {
                    $sum += $walk($child, $depth + 1, [...$ancestors, $unit->id]);
                }
            }
            $rows[$i]['distributors'] = $sum;

            return $sum;
        };

        $roots = $all->filter(fn (GeoUnit $u) => $u->parent_id === null || ! $known->has($u->parent_id))->sortBy('code', SORT_NATURAL);
        foreach ($roots as $root) {
            $walk($root, 0, []);
        }

        /** @var list<array{unit: GeoUnit, depth: int, ancestors: list<int>, distributors: int}> $rows — ⓘ ধরন রেফারেন্স-ক্লোজারে হারায় */
        return collect($rows);
    }

    /** @return list<int> বন্ধ রাখা ঘরগুলো (`?closed=3,9`) */
    private function closed(Request $request): array
    {
        $raw = $request->query('closed');

        return is_string($raw) ? array_values(array_filter(array_map('intval', explode(',', $raw)))) : [];
    }

    private function form(Request $request, GeoUnit $unit): View
    {
        $parents = GeoUnit::query()->where('is_active', true)->where('level', '!=', 'territory')
            ->with('parent')->orderBy('code')->get()
            ->reject(fn (GeoUnit $p) => $unit->exists && ($p->id === $unit->id || in_array($unit->id, $this->ancestorIds($p), true)));

        return view('sales_intel::geo.form', [
            'menu' => $this->menu->forUser($request->user()),
            'unit' => $unit,
            // ⓘ স্তরের নাম আগে, স্তর ধরে সাজানো — কোনটা কোন স্তরের তা দেখেই বোঝা যায়; ভুল স্তর বাছলে সেবা ফেরায় ([[validated()]])
            'parents' => $parents->sortBy(fn (GeoUnit $p) => array_search($p->level, GeoUnit::LEVELS, true).'|'.$p->code, SORT_NATURAL)
                ->mapWithKeys(fn (GeoUnit $p) => [
                    $p->id => __('sales_intel::geo.level_'.$p->level).' · '.$p->code.' · '.$p->name_bn.($p->parent ? ' ('.$p->parent->name_bn.')' : ''),
                ])->all(),
            'path' => $unit->parent_id ? $this->pathOf(GeoUnit::query()->find($unit->parent_id)) : [],
            'managers' => $this->managers(),
            'locked' => $unit->exists && ($unit->children()->exists() || Distributor::query()->where('territory_id', $unit->id)->exists()),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?GeoUnit $unit): array
    {
        $company = CompanyContext::id();

        $data = $request->validate([
            'level' => ['required', Rule::in(GeoUnit::LEVELS)],
            'parent_id' => ['nullable', 'integer', Rule::exists('si_geo_units', 'id')->where('company_id', $company)->where('is_active', true)->whereNull('deleted_at')],
            'code' => ['required', 'string', 'max:20', Rule::unique('si_geo_units', 'code')->where('company_id', $company)->ignore($unit?->id)],
            'name_bn' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'manager_user_id' => ['nullable', 'integer', Rule::in(array_keys($this->managers()))],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $parent = isset($data['parent_id']) ? GeoUnit::query()->find((int) $data['parent_id']) : null;

        if (! GeoUnit::canBeChildOf($data['level'], $parent)) {
            $wanted = GeoUnit::parentLevelOf($data['level']);
            throw ValidationException::withMessages(['parent_id' => $wanted === null
                ? __('sales_intel::geo.no_parent_for_division')
                : __('sales_intel::geo.parent_must_be', ['level' => __('sales_intel::geo.level_'.$wanted)])]);
        }

        if ($unit !== null && $parent !== null && ($parent->id === $unit->id || in_array($unit->id, $this->ancestorIds($parent), true))) {
            throw ValidationException::withMessages(['parent_id' => __('sales_intel::geo.not_under_itself')]);
        }

        if ($unit !== null && $unit->level !== $data['level']
            && ($unit->children()->exists() || Distributor::query()->where('territory_id', $unit->id)->exists())) {
            throw ValidationException::withMessages(['level' => __('sales_intel::geo.level_locked')]);
        }

        $data['parent_id'] = $parent?->id;
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    /** @return list<int> */
    private function ancestorIds(GeoUnit $unit): array
    {
        $out = [];
        $at = $unit;
        while ($at->parent_id !== null && count($out) < 10) {
            $out[] = (int) $at->parent_id;
            $at = GeoUnit::query()->find($at->parent_id);
            if ($at === null) {
                break;
            }
        }

        return $out;
    }

    /** @return list<GeoUnit> উপর থেকে নিচে, নিজেসহ */
    private function pathOf(?GeoUnit $unit): array
    {
        $out = [];
        while ($unit !== null && count($out) < 10) {
            array_unshift($out, $unit);
            $unit = $unit->parent_id ? GeoUnit::query()->find($unit->parent_id) : null;
        }

        return $out;
    }

    /** @return array<int, string> এই কোম্পানির চালু ব্যবহারকারী */
    private function managers(): array
    {
        return User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->orderBy('name')->get(['id', 'name'])
            ->mapWithKeys(fn (User $u) => [$u->id => (string) $u->name])->all();
    }
}
