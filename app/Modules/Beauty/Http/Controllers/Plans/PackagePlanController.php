<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Plans;

use App\Core\Concerns\SortsLists;
use App\Core\ListFilter\Facets;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Prepaid\PlanBuilder;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ প্যাকেজ বানানোর পাতা — তালিকা, নতুন, সম্পাদনা, দেখা, কপি, চালু/বন্ধ, ইতিহাস (মালিকের আদেশ, CO ২০ ডিসেম্বর ২০২৬:
 *   "প্যাকেজ বানানোর ব্যবস্থা থাকতে হবে… ৩টা লাইনে প্যাকেজ হবে না, লাইন/সারি অ্যাড করার ব্যবস্থা রাখতে হবে")।
 *
 * ⓘ সারি যত খুশি — সেবা বা পণ্য, সেশন/পরিমাণ, সারির মূল্যমান ([[PlanBuilder]]); নিচে মোট মূল্যমান বনাম দাম, ছাড় %।
 * ⛔ বিক্রি হওয়া প্যাকেজ নিজের snapshot রাখে (সারি, প্রতি-সেশন মূল্য, দাম, শাখা) — এখানে সম্পাদনা পুরোনো ক্রেতার জিনিস বদলায় না।
 */
final class PackagePlanController extends Controller implements HasMiddleware
{
    use PlanPages;
    use SortsLists;

    public function __construct(private readonly MenuBuilder $menu, private readonly PlanBuilder $builder) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:beauty.package.view', only: ['index', 'show', 'history']),
            new Middleware('can:beauty.package.manage', only: ['create', 'store', 'edit', 'update', 'copy', 'toggle']),
        ];
    }

    public function index(Request $request): View
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'branch_id' => ['nullable', 'integer'],
            'online' => ['nullable', Rule::in(['yes', 'no'])],
            'service' => ['nullable', 'integer'],
        ]);
        $term = trim(PhoneInput::text($request, 'q', ''));
        $query = PackagePlan::query()
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name_en', 'like', '%'.$term.'%')->orWhere('name_bn', 'like', '%'.$term.'%')))
            ->when($request->query('status') === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->query('online') === 'yes', fn ($q) => $q->where('sell_online', true))
            ->when($request->query('online') === 'no', fn ($q) => $q->where('sell_online', false))
            // ⓘ শাখা — সব শাখার প্যাকেজ (খালি) বা যেটায় এই শাখা আছে
            ->when($request->filled('branch_id'), fn ($q) => $q->where(fn ($w) => $w->whereNull('branches')
                ->orWhereJsonLength('branches', 0)->orWhereJsonContains('branches', (int) $request->query('branch_id'))))
            ->when($request->filled('service'), fn ($q) => $q->whereNotNull('lines->'.(int) $request->query('service')))
            ->withCount(['sold as sold_count' => fn ($q) => $q])
            ->tap(Standard::on(dates: 'created_at'));
        $sort = $this->applySort($query, $request, $this->sorts());
        // the whole filtered list's packages sold (every page) - the price column is a price list, it is not added up
        $grand = ['sold' => (int) (clone $query)->reorder()->get(['id'])->sum('sold_count')];
        $plans = $query->paginate(PerPage::of())->withQueryString();

        $services = $this->serviceOptions();
        // ⓘ মোট মূল্যমান — নতুন ছকের সারি থেকে; পুরনো/সিড প্যাকেজে (সারির মূল্যমান নেই) সেবার এখনকার দাম × সেশন (CO, ডেমো ২০ ডিসেম্বর ২০২৬)
        $values = $plans->getCollection()->mapWithKeys(fn (PackagePlan $p) => [(int) $p->id => PlanBuilder::totalValue($this->itemsOf($p, $services))])->all();

        return view('beauty::plans.package.index', [
            'menu' => $this->menu->forUser($request->user()),
            'plans' => $plans,
            'grand' => $grand,
            'q' => $term,
            'sort' => $sort,
            'sortOptions' => $this->sortLabels(),
            'services' => $services,
            'values' => $values,
            'filters' => Facets::panel([
                Facets::pick('status', __('beauty::plan.status'), ['active' => __('beauty::plan.active'), 'inactive' => __('beauty::plan.inactive')]),
                Facets::branch($this->branchModels(), __('beauty::plan.all_branches')),
                Facets::pick('online', __('beauty::plan.sell_online'), ['yes' => __('beauty::plan.yes'), 'no' => __('beauty::plan.no')]),
                Facets::pick('service', __('beauty::plan.service'), array_map(fn (array $s) => $s['name'], $services)),
            ], $request),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new PackagePlan(['is_active' => true, 'sell_online' => true, 'transferable' => false]), []);
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = DB::transaction(fn () => PackagePlan::query()->create($this->fields($request)));

        return redirect()->route('beauty.package_plan.show', $plan)->with('saved', __('beauty::plan.saved'));
    }

    public function show(Request $request, PackagePlan $plan): View
    {
        $items = $this->itemsOf($plan);
        $total = PlanBuilder::totalValue($items);
        // ⓘ সারির ধরন ধরে ছাঁকনি (সেবা/পণ্য) — ABOS-এর তালিকার ছাঁচ; মোট মূল্যমান আর সাশ্রয় পুরো প্যাকেজের, ছাঁকনির নয়
        $type = in_array($request->query('type'), ['service', 'product'], true) ? PhoneInput::text($request, 'type') : null;
        $shown = $type === null ? $items : array_values(array_filter($items, fn (array $r) => $r['type'] === $type));
        $sold = Package::query()->where('plan_id', $plan->id);

        return view('beauty::plans.package.show', [
            'menu' => $this->menu->forUser($request->user()),
            'plan' => $plan,
            'items' => $shown,
            'names' => $this->names($items),
            'filters' => Facets::panel([
                Facets::pick('type', __('beauty::plan.line.type'), ['service' => __('beauty::plan.types.service'), 'product' => __('beauty::plan.types.product')]),
            ], $request),
            'total' => $total,
            'saving' => PlanBuilder::savingPercent($total, bcadd((string) $plan->price, '0', 4)),
            'sold' => (clone $sold)->count(),
            'active' => (clone $sold)->where('state', 'active')->count(),
            'branches' => $this->branchOptions(),
            'taxes' => $this->taxOptions(),
        ]);
    }

    public function edit(Request $request, PackagePlan $plan): View
    {
        return $this->form($request, $plan, $this->itemsOf($plan));
    }

    public function update(Request $request, PackagePlan $plan): RedirectResponse
    {
        // ⛔ বিক্রি হওয়া প্যাকেজ নিজের snapshot-এ চলে — এখানে কেবল পরিকল্পনা বদলায়
        DB::transaction(fn () => $plan->update($this->fields($request, $plan)));

        return redirect()->route('beauty.package_plan.show', $plan)->with('saved', __('beauty::plan.saved'));
    }

    /** ⭐ কপি — একই সারি আর নিয়ম, নাম "(কপি)", বন্ধ অবস্থায়; সম্পাদনার পাতায় খোলে */
    public function copy(PackagePlan $plan): RedirectResponse
    {
        $copy = $plan->replicate(['public_id']);
        $copy->name_en = (string) $this->copyName($plan->name_en);
        $copy->name_bn = $this->copyName($plan->name_bn);
        $copy->is_active = false;
        $copy->save();

        return redirect()->route('beauty.package_plan.edit', $copy)->with('saved', __('beauty::plan.copied'));
    }

    public function toggle(PackagePlan $plan): RedirectResponse
    {
        $plan->forceFill(['is_active' => ! $plan->is_active])->save();

        return back()->with('saved', __($plan->is_active ? 'beauty::plan.turned_on' : 'beauty::plan.turned_off'));
    }

    public function history(Request $request, PackagePlan $plan): View
    {
        return view('beauty::plans.history', [
            'menu' => $this->menu->forUser($request->user()),
            'record' => $plan,
            'title' => __('beauty::plan.package_history', ['name' => $plan->name_en]),
            'back' => route('beauty.package_plan.show', $plan),
            'trail' => $this->trail($plan, $request),
            'kind' => 'package',
            ...$this->trailFilters($request),
        ]);
    }

    /** @param list<array<string, mixed>> $items */
    private function form(Request $request, PackagePlan $plan, array $items): View
    {
        $rows = old('items', $items === [] ? [['type' => PlanBuilder::SERVICE, 'id' => '', 'qty' => '1', 'unit' => '']] : $items);

        return view('beauty::plans.package.form', [
            'menu' => $this->menu->forUser($request->user()),
            'plan' => $plan,
            'rows' => array_values(array_map(fn ($r) => [
                'type' => (string) ($r['type'] ?? PlanBuilder::SERVICE), 'id' => (string) ($r['id'] ?? ''),
                'qty' => (string) ($r['qty'] ?? '1'), 'unit' => $this->unitOf($r),
            ], is_array($rows) ? $rows : [])),
            'services' => $this->serviceOptions(),
            'products' => $this->productOptions(),
            'branches' => $this->branchOptions(),
            'taxes' => $this->taxOptions(),
        ]);
    }

    /** @return array<string, mixed> */
    private function fields(Request $request, ?PackagePlan $plan = null): array
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'price' => ['required'],
            'vat_rate_id' => ['nullable', 'integer', Rule::in(array_keys($this->taxOptions()))],
            'validity_days' => ['nullable', 'integer', 'between:1,1825'],
            'transferable' => ['nullable', 'boolean'],
            'sell_online' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'max:'.PlanBuilder::MAX_ROWS],
        ]);
        $items = $this->builder->items($request->input('items'), 'items');
        if ($items === []) {
            throw ValidationException::withMessages(['items' => __('beauty::plan.needs_rows')]);
        }
        $price = $this->money($data['price'], 'price', true);

        $image = $plan?->image_path;
        if ($request->boolean('remove_image')) {
            $image = null;
        }
        if ($request->hasFile('image')) {
            $image = $request->file('image')->store('beauty/plans', 'public');
        }

        return [
            'name_en' => trim($data['name_en']), 'name_bn' => filled($data['name_bn'] ?? null) ? trim((string) $data['name_bn']) : null,
            'price' => $price, 'vat_rate_id' => $data['vat_rate_id'] ?? null,
            'validity_days' => $data['validity_days'] ?? null,
            'items' => $items, 'lines' => PlanBuilder::lines($items),
            'branches' => $this->chosenBranches($request),
            'transferable' => $request->boolean('transferable'), 'sell_online' => $request->boolean('sell_online'),
            'is_active' => $plan === null ? true : $request->boolean('is_active'),
            'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
            'image_path' => $image,
        ];
    }

    /**
     * সারির একক দাম, পর্দার জন্য — `unit` থাকলে সেটা; আগের ছকে (কেবল মোট `value`) মূল্যমান ÷ সংখ্যা।
     *
     * @param  array<string, mixed>  $r
     */
    private function unitOf(array $r): string
    {
        if (isset($r['unit']) && $r['unit'] !== '' && is_numeric($r['unit'])) {
            return bcadd((string) $r['unit'], '0', 2);
        }
        if (isset($r['value']) && $r['value'] !== '' && is_numeric($r['value'])) {
            return bcdiv((string) $r['value'], (string) max(1, (int) ($r['qty'] ?? 1)), 2);
        }

        return '';
    }

    /**
     * পরিকল্পনার সারি — নতুন ছকের `items`; পুরোনো (কেবল `lines`) হলে সেবার সারি, মূল্যমান সেবার দাম × সেশন।
     *
     * @return list<array{type: string, id: int, qty: int, value: string}>
     */
    private function itemsOf(PackagePlan $plan, ?array $prices = null): array
    {
        if (is_array($plan->items) && $plan->items !== []) {
            return array_values($plan->items);
        }
        $prices ??= $this->serviceOptions();
        $out = [];
        foreach ((array) $plan->lines as $key => $qty) {
            if (! ctype_digit((string) $key)) {
                continue;
            }
            $unit = bcadd((string) ($prices[(int) $key]['price'] ?? '0'), '0', 4);
            $out[] = ['type' => PlanBuilder::SERVICE, 'id' => (int) $key, 'qty' => (int) $qty, 'unit' => $unit,
                'value' => bcmul($unit, (string) (int) $qty, 4)];
        }

        return $out;
    }

    /**
     * @param  list<array{type: string, id: int}>  $items
     * @return array<string, string>
     */
    private function names(array $items): array
    {
        $services = Service::query()->whereKey(array_column(array_filter($items, fn ($i) => $i['type'] === PlanBuilder::SERVICE), 'id'))->pluck('name_en', 'id');
        $products = Product::query()->whereKey(array_column(array_filter($items, fn ($i) => $i['type'] === PlanBuilder::PRODUCT), 'id'))->get()->mapWithKeys(fn ($p) => [$p->id => $p->name()]);
        $out = [];
        foreach ($items as $i) {
            $out[$i['type'].':'.$i['id']] = (string) ($i['type'] === PlanBuilder::SERVICE ? ($services[$i['id']] ?? '—') : ($products[$i['id']] ?? '—'));
        }

        return $out;
    }

    /** @return array<string, \Closure> */
    private function sorts(): array
    {
        return [
            'name' => fn ($q) => $q->orderByDesc('is_active')->orderBy('name_en')->orderBy('id'),
            'price' => fn ($q) => $q->orderByDesc('price')->orderBy('id'),
            'latest' => fn ($q) => $q->orderByDesc('id'),
            'sold' => fn ($q) => $q->orderByDesc('sold_count')->orderBy('id'),
        ];
    }

    /** @return array<string, string> */
    private function sortLabels(): array
    {
        return ['name' => __('beauty::plan.sort.name'), 'price' => __('beauty::plan.sort.price'), 'latest' => __('beauty::plan.sort.latest'), 'sold' => __('beauty::plan.sort.sold')];
    }
}
