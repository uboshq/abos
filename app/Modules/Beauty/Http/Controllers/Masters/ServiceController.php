<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Masters;

use App\Core\Engines\Duplication\DuplicationEngine;
use App\Core\Engines\Pricing\PricingEngine;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\ConsentForm;
use App\Modules\Beauty\Models\ResourceType;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServiceCategory;
use App\Modules\Beauty\Models\ServiceNeed;
use App\Modules\Beauty\Models\ServicePrice;
use App\Modules\Beauty\Models\ServiceRecipe;
use App\Modules\Beauty\Models\ServiceSkill;
use App\Modules\Beauty\Models\ServiceVariant;
use App\Modules\Beauty\Models\Skill;
use App\Modules\Beauty\Support\Lists\ServiceListFilters;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\Tax;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ বিউটি B1 — সেবা-তালিকা (abos-64): ভাগ, সময়, প্রস্তুতি/পরিষ্কার, processing-এর টুকরো, দাম, ভ্যাট, বিলের পণ্য, অনলাইন, ক্লিনিক্যাল,
 *   সম্মতি ফর্ম, লিঙ্গ; ভেতরের ট্যাব — রূপ, বিশেষ দাম, রেসিপি, রুম/যন্ত্রের দরকার, দক্ষতার দাবি।
 *
 * ⓘ তালিকার দাম [[PricingEngine::servicePrice()]] থেকে — দেখা শাখার দাম (শাখা > ব্র্যান্ড > সবখানে); কেউ নিজে টেবিল খুঁজে দাম বের করে না।
 * ⓘ নাম মিললে [[DuplicationEngine]] থামায়; "আলাদা সেবা" টিক দিয়ে এগোনো যায়।
 * ⓘ processing = [{"kind":"work"|"wait","min":n}] — [[BeautyBookingStore]] এটাই পড়ে; টুকরোর যোগ = সেবার সময়।
 */
final class ServiceController extends Controller
{
    /** ভেতরের ট্যাব → মডেল */
    public const PARTS = ['variant', 'price', 'recipe', 'need', 'skill'];

    private const MODELS = [
        'variant' => ServiceVariant::class, 'price' => ServicePrice::class, 'recipe' => ServiceRecipe::class,
        'need' => ServiceNeed::class, 'skill' => ServiceSkill::class,
    ];

    public const GENDERS = ['any', 'female', 'male'];

    public const TIERS = ['junior', 'senior', 'master'];

    public function __construct(private readonly MenuBuilder $menu, private readonly PricingEngine $pricing) {}

    public function index(Request $request): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        $list = Service::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name_en', 'like', '%'.$q.'%')->orWhere('name_bn', 'like', '%'.$q.'%')->orWhere('code', 'like', '%'.$q.'%')))
            ->tap(fn ($w) => ListSort::apply($w, $request, ServiceListFilters::SORTS));
        // ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026) — ছাঁকনি নিজের শ্রেণিতে ([[ServiceListFilters]])
        $filters = ServiceListFilters::set();
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at'));
        $filters->apply($list, $request);
        $rows = $list->paginate(PerPage::of())->withQueryString();
        [$brand, $branch] = $this->where();
        $prices = [];
        foreach ($rows as $s) {
            $prices[$s->id] = $this->pricing->servicePrice((int) $s->id, null, $brand, $branch);
        }

        return view('beauty::masters.service.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'prices' => $prices,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'q' => $q,
            'categories' => ServiceCategory::query()->orderBy('sort')->orderBy('name_en')->get(),
            'canEdit' => (bool) $request->user()?->can('beauty.service.manage'),
        ]);
    }

    /** ⭐ চালু/বন্ধ — তালিকার সারির ⋮ মেনু থেকে (মালিকের আদেশ, 19 ডিসেম্বর 2026); বদল ইতিহাসে থাকে (IsAudited) */
    public function toggle(Service $service): RedirectResponse
    {
        $service->forceFill(['active' => ! $service->active])->save();

        return back()->with('status', __($service->active ? 'beauty::list.action.activated' : 'beauty::list.action.deactivated', ['name' => $service->name_en]));
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Service(['gender' => 'any', 'online_bookable' => true, 'active' => true, 'duration_min' => 30]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $service = Service::query()->create($data);

        return redirect()->route('beauty.service.edit', $service->public_id)->with('status', __('beauty::master.saved'));
    }

    public function edit(Request $request, Service $service): View
    {
        return $this->form($request, $service);
    }

    public function update(Request $request, Service $service): RedirectResponse
    {
        $data = $this->validated($request, $service);
        DB::transaction(function () use ($service, $data): void {
            Service::query()->whereKey($service->id)->lockForUpdate()->first();
            $service->update($data);
        });

        return redirect()->route('beauty.service.edit', $service->public_id)->with('status', __('beauty::master.saved'));
    }

    /** ভেতরের ট্যাবে একটা সারি যোগ */
    public function addPart(Request $request, Service $service, string $kind): RedirectResponse
    {
        if ($kind === 'price') {
            abort_unless((bool) $request->user()?->can('beauty.price.manage'), 403);
        }
        $data = match ($kind) {
            'variant' => $request->validate([
                'name' => ['required', 'string', 'max:120'],
                'extra_min' => ['required', 'integer', 'between:-600,600'],
                'extra_price' => ['required', 'numeric', 'between:-9999999,99999999'],
            ]),
            'price' => $this->priceRow($request),
            'recipe' => $request->validate([
                'product_id' => ['required', 'integer', self::mine(Product::class)],
                'qty' => ['required', 'numeric', 'gt:0', 'max:99999'],
                'unit' => ['nullable', 'string', 'max:20'],
                'role' => ['nullable', Rule::in(['colour', 'developer'])],
            ]),
            'need' => $request->validate([
                'resource_type_id' => ['required', 'integer', self::mine(ResourceType::class)],
                'qty' => ['required', 'integer', 'between:1,20'],
            ]),
            'skill' => $this->skillRow($request),
        };
        $class = self::MODELS[$kind];
        $class::query()->create([...$data, 'service_id' => $service->id]);

        return redirect()->to(route('beauty.service.edit', $service->public_id).'?tab='.$kind)->with('status', __('beauty::master.saved'));
    }

    public function dropPart(Request $request, Service $service, string $kind, string $part): RedirectResponse
    {
        if ($kind === 'price') {
            abort_unless((bool) $request->user()?->can('beauty.price.manage'), 403);
        }
        $class = self::MODELS[$kind];
        /** @var Model $row */
        $row = $class::query()->where('service_id', $service->id)->where('public_id', $part)->firstOrFail();
        $row->delete();

        return redirect()->to(route('beauty.service.edit', $service->public_id).'?tab='.$kind)->with('status', __('beauty::master.removed'));
    }

    private function form(Request $request, Service $service): View
    {
        $tab = in_array($request->query('tab'), self::PARTS, true) ? PhoneInput::text($request, 'tab') : 'variant';
        $id = $service->exists ? (int) $service->id : 0;
        [$brand, $branch] = $this->where();

        return view('beauty::masters.service.form', [
            'menu' => $this->menu->forUser($request->user()),
            'service' => $service,
            'tab' => $tab,
            'pieces' => self::pieces($service->processing),
            'categories' => ServiceCategory::query()->orderBy('sort')->orderBy('name_en')->get(),
            'taxes' => Tax::query()->where('kind', 'vat')->orderBy('rate')->get(),
            'products' => Product::query()->where('is_service', true)->orderBy('code')->limit(500)->get(['id', 'code', 'name_en']),
            'stock' => Product::query()->where('is_service', false)->orderBy('code')->limit(1000)->get(['id', 'code', 'name_en']),
            'forms' => ConsentForm::query()->orderBy('name')->get(['id', 'name']),
            'brands' => Brand::query()->orderBy('name_en')->get(['id', 'name_en']),
            'branches' => Branch::query()->orderBy('id')->get(),
            'types' => ResourceType::query()->orderBy('name')->get(['id', 'name', 'kind']),
            'skills' => Skill::query()->orderBy('name')->get(['id', 'name']),
            'variants' => ServiceVariant::query()->where('service_id', $id)->orderBy('name')->get(),
            'priceRows' => ServicePrice::query()->where('service_id', $id)->orderBy('branch_id')->orderBy('brand_id')->orderBy('tier')->get(),
            'recipe' => ServiceRecipe::query()->where('service_id', $id)->get(),
            'needs' => ServiceNeed::query()->where('service_id', $id)->get(),
            'serviceSkills' => ServiceSkill::query()->where('service_id', $id)->get(),
            'price' => $service->exists ? $this->pricing->servicePrice($id, null, $brand, $branch) : null,
            'canEdit' => (bool) $request->user()?->can('beauty.service.manage'),
            'canPrice' => (bool) $request->user()?->can('beauty.price.manage'),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Service $service): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('bw_services', 'code')->where('company_id', CompanyContext::id())->ignore($service?->id)],
            'name_en' => ['required', 'string', 'max:160'],
            'name_bn' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category_id' => ['nullable', 'integer', self::mine(ServiceCategory::class)],
            'duration_min' => ['required', 'integer', 'between:5,720'],
            'prep_min' => ['nullable', 'integer', 'between:0,120'],
            'cleanup_min' => ['nullable', 'integer', 'between:0,120'],
            // ⭐ B4 — "কত দিন পরে আবার আসবেন" (খালি = তাগিদ নয়; [[BeautyRetentionSource]])
            'rebook_days' => ['nullable', 'integer', 'between:1,730'],
            'piece_kind' => ['nullable', 'array', 'max:6'],
            'piece_kind.*' => ['nullable', Rule::in(['work', 'wait'])],
            'piece_min' => ['nullable', 'array', 'max:6'],
            'piece_min.*' => ['nullable', 'integer', 'between:1,720'],
            'price' => ['required', 'numeric', 'between:0,99999999'],
            'vat_rate_id' => ['nullable', 'integer', self::mine(Tax::class)],
            'product_id' => ['nullable', 'integer', self::mine(Product::class)],
            'consent_form_id' => ['nullable', 'integer', self::mine(ConsentForm::class)],
            'gender' => ['required', Rule::in(self::GENDERS)],
            'online_bookable' => ['nullable', 'boolean'],
            'clinical' => ['nullable', 'boolean'],
            'active' => ['nullable', 'boolean'],
            'allow_duplicate' => ['nullable', 'boolean'],
        ]);

        $pieces = [];
        foreach ((array) ($data['piece_kind'] ?? []) as $i => $kind) {
            $min = $data['piece_min'][$i] ?? null;
            if ($kind !== null && $min !== null) {
                $pieces[] = ['kind' => (string) $kind, 'min' => (int) $min];
            }
        }
        if ($pieces !== [] && array_sum(array_column($pieces, 'min')) !== (int) $data['duration_min']) {
            throw ValidationException::withMessages(['piece_min' => __('beauty::master.service.pieces_sum', ['min' => $data['duration_min']])]);
        }
        unset($data['piece_kind'], $data['piece_min']);

        app(DuplicationEngine::class)->check(Service::class, $data, $service?->id);

        return [
            ...$data,
            'prep_min' => (int) ($data['prep_min'] ?? 0),
            'cleanup_min' => (int) ($data['cleanup_min'] ?? 0),
            'rebook_days' => isset($data['rebook_days']) ? (int) $data['rebook_days'] : null,
            'processing' => $pieces === [] ? null : json_encode($pieces),
            'online_bookable' => $request->boolean('online_bookable'),
            'clinical' => $request->boolean('clinical'),
            'active' => $request->boolean('active'),
        ];
    }

    /** @return array<string, mixed> */
    private function priceRow(Request $request): array
    {
        $data = $request->validate([
            'brand_id' => ['nullable', 'integer', self::mine(Brand::class)],
            'branch_id' => ['nullable', 'integer', self::mine(Branch::class)],
            'tier' => ['nullable', Rule::in(self::TIERS)],
            'price' => ['required', 'numeric', 'between:0,99999999'],
            'valid_from' => ['nullable', 'date'],
        ]);
        if (($data['brand_id'] ?? null) === null && ($data['branch_id'] ?? null) === null && ($data['tier'] ?? null) === null) {
            throw ValidationException::withMessages(['brand_id' => __('beauty::master.service.price_needs_scope')]);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function skillRow(Request $request): array
    {
        $data = $request->validate([
            'skill_id' => ['nullable', 'integer', self::mine(Skill::class)],
            'new_skill' => ['nullable', 'required_without:skill_id', 'string', 'max:120'],
            'min_level' => ['required', 'integer', 'between:1,5'],
        ]);
        if (($data['skill_id'] ?? null) === null) {
            $name = trim((string) $data['new_skill']);
            $data['skill_id'] = (int) (Skill::query()->where('name', $name)->value('id') ?? Skill::query()->create(['name' => $name])->id);
        }
        unset($data['new_skill']);

        return $data;
    }

    /** এই কোম্পানির সারি কি না — exists নিয়ম global scope মানে না, তাই company_id হাতে @param class-string<Model> $model */
    public static function mine(string $model): Exists
    {
        return Rule::exists((new $model)->getTable(), 'id')->where('company_id', CompanyContext::id());
    }

    /** দেখা শাখা আর তার ব্র্যান্ড — দাম ইঞ্জিনের জন্য @return array{0: ?int, 1: ?int} */
    private function where(): array
    {
        $branch = CompanyContext::branchId();
        $brand = $branch === null ? null : BranchProfile::query()->where('branch_id', $branch)->value('brand_id');

        return [$brand === null ? null : (int) $brand, $branch];
    }

    /** @return list<array{kind: string, min: int}> */
    public static function pieces(mixed $processing): array
    {
        $list = is_array($processing) ? $processing : (json_decode((string) $processing, true) ?: []);

        return array_values(array_map(fn ($p): array => ['kind' => (string) ($p['kind'] ?? 'work'), 'min' => (int) ($p['min'] ?? 0)], array_filter($list, 'is_array')));
    }
}
