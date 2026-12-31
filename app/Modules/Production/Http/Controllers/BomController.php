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
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomChange;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\BomStep;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\QcSpec;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Services\BomChanges;
use App\Modules\Production\Services\ProductionOrders;
use App\Modules\Production\Support\WarehouseInReach;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ BOM — উপকরণের তালিকা (প্রোডাকশন স্যুট ধাপ ২, ২২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ সংস্করণের নিয়ম (SAP PP / Odoo MRP-এর ধারা): কোনো আদেশ একবার যে BOM ধরে চলেছে, সেটার সারি আর বদলায় না — বদলালে পুরনো
 *   আদেশের "কত লাগার কথা ছিল" মিথ্যা হয়ে যেত। তখন "নতুন সংস্করণ" — একই কোড, পরের নম্বর, সারি কপি; পুরনোটা বন্ধ হয়, হারায় না।
 */
class BomController extends Controller
{
    use SortsLists;

    public function __construct(
        private readonly MenuBuilder $menu,
    ) {}

    public function index(Request $request): View
    {
        $set = new FilterSet([
            (new ChoiceFacet('state', __('production::field.state'), [
                'active' => ['label' => __('production::field.active'), 'apply' => fn (Builder $q) => $q->where('is_active', true)],
                'inactive' => ['label' => __('production::field.inactive'), 'apply' => fn (Builder $q) => $q->where('is_active', false)],
            ], default: 'active'))->look('green', '✓'),
        ]);

        $base = fn () => Bom::query()
            ->when(PhoneInput::text($request, 'q') !== '', function (Builder $q) use ($request) {
                $term = '%'.PhoneInput::text($request, 'q').'%';
                $q->where(fn (Builder $w) => $w->where('code', 'like', $term)
                    ->orWhereHas('product', fn (Builder $p) => $p->where('name_en', 'like', $term)->orWhere('name_bn', 'like', $term)));
            });

        $query = $base()->with('product')->withCount(['lines as input_count' => fn (Builder $q) => $q->where('kind', BomLine::INPUT)]);
        $set = $set->plus(Standard::facets($base(), dates: 'created_at', of: ['product_id'], by: 'created_by'));
        $set->apply($query, $request);

        $sort = $this->applySort($query, $request, [
            'recent' => fn ($q) => $q->orderByDesc('id'),
            'code' => fn ($q) => $q->orderBy('code')->orderByDesc('version'),
        ]);

        return view('production::bom.index', [
            'menu' => $this->menu->forUser($request->user()),
            'boms' => $query->paginate(PerPage::of())->withQueryString(),
            'filters' => Panel::of($set, $base, $request),
            'q' => $request->query('q'),
            'sort' => $sort,
            'sortOptions' => ['recent' => __('production::field.sort_recent'), 'code' => __('production::field.sort_code')],
        ]);
    }

    public function show(Request $request, Bom $bom): View
    {
        return view('production::bom.show', [
            'menu' => $this->menu->forUser($request->user()),
            'bom' => $bom->load(['product.unit', 'lines.product.unit', 'steps.workCenter', 'steps.qcSpec']),
            'versions' => Bom::query()->where('code', $bom->code)->orderByDesc('version')->get(),
            'used' => $this->used($bom),
            // ⓘ ভেঙে আলাদা করার ফর্মের গুদাম (দ্বিতীয় ভাগ)
            'warehouses' => Warehouse::query()->active()->orderBy('name_en')->get(),
            'changes' => BomChange::query()->with(['bom', 'fromBom'])
                ->whereHas('bom', fn ($q) => $q->where('code', $bom->code))->orderByDesc('id')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('production::bom.form', [
            'menu' => $this->menu->forUser($request->user()),
            'bom' => new Bom(['yield_qty' => '1', 'is_active' => true, 'version' => 1]),
            ...$this->options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $bom = $this->save(new Bom(['version' => 1, 'code' => $data['code']]), $data);

        return redirect()->route('production.bom.show', $bom)->with('saved', __('production::message.bom_saved'));
    }

    public function edit(Request $request, Bom $bom): View|RedirectResponse
    {
        $blocked = app(BomChanges::class)->editBlockedBy($bom) ?? ($this->used($bom) ? __('production::message.bom_in_use') : null);
        if ($blocked !== null) {
            return redirect()->route('production.bom.show', $bom)->with('notice', $blocked);
        }

        return view('production::bom.form', [
            'menu' => $this->menu->forUser($request->user()),
            'bom' => $bom->load(['lines', 'steps']),
            ...$this->options(),
        ]);
    }

    public function update(Request $request, Bom $bom): RedirectResponse
    {
        // ⛔ সইয়ের অপেক্ষায় থাকা খসড়া বদলায় না, আর ছক চালু থাকলে প্রস্তাব ছাড়া বদল নয় ([[BomChanges::editBlockedBy()]])
        $changes = app(BomChanges::class);
        $blocked = $changes->editBlockedBy($bom);
        if ($blocked !== null) {
            throw ValidationException::withMessages(['lines' => $blocked]);
        }
        if ($this->used($bom)) {
            throw ValidationException::withMessages(['lines' => __('production::message.bom_in_use')]);
        }

        $data = $this->validated($request, $bom);
        // ⛔ প্রস্তাবের খসড়ায় "চালু" টিক ধরা হয় না — ধরলে সই ছাড়াই নতুন রেসিপি চালু হতো
        if ($changes->isOpenDraft($bom)) {
            $data['is_active'] = false;
        }
        $this->save($bom, $data);

        return redirect()->route('production.bom.show', $bom)->with('saved', __('production::message.bom_saved'));
    }

    /**
     * ⭐ নতুন সংস্করণ = বদলের প্রস্তাব (ECO, ২৩ ডিসেম্বর ২০২৬) — খসড়া কপি + কাগজ ([[BomChanges::propose()]])।
     *   ⓘ সইয়ের ছক নেই বা বন্ধ: সাথে সাথে আজ থেকে চালু, পুরনোটা বন্ধ — আগের মতোই এক চাপে। ছক চালু: খসড়া বদলে "পাঠান"।
     */
    public function newVersion(Request $request, Bom $bom): RedirectResponse
    {
        $changes = app(BomChanges::class);
        $change = $changes->propose($bom->load(['lines', 'steps']), str(PhoneInput::posted($request, 'reason'))->trim()->value() ?: null);

        if (! $changes->needsSignature()) {
            $change = $changes->submit($change);
        }

        return redirect()->route('production.bom.edit', $change->bom_id)->with('saved', __('production::message.bom_new_version', ['version' => $change->bom?->version]));
    }

    /** ⭐ ECO পাঠানো — কবে থেকে, কেন */
    public function submitChange(Request $request, BomChange $change): RedirectResponse
    {
        $data = $request->validate(['effective_from' => ['required', 'date'], 'reason' => ['nullable', 'string', 'max:500']]);
        $change = app(BomChanges::class)->submit($change, $data['effective_from'], $data['reason'] ?? null);

        return redirect()->route('production.bom.show', $change->bom_id)
            ->with('saved', __($change->status === BomChange::APPLIED ? 'production::message.eco_applied' : 'production::message.eco_waiting', ['no' => $change->document_no]));
    }

    public function cancelChange(BomChange $change): RedirectResponse
    {
        $change = app(BomChanges::class)->cancel($change);

        return redirect()->route('production.bom.show', (int) $change->from_bom_id)->with('saved', __('production::message.eco_cancelled', ['no' => $change->document_no]));
    }

    public function toggle(Bom $bom): RedirectResponse
    {
        $blocked = $bom->is_active ? null : app(BomChanges::class)->turnOnBlockedBy($bom);
        if ($blocked !== null) {
            return redirect()->route('production.bom.show', $bom)->withErrors(['bom' => $blocked]);
        }

        $bom->forceFill(['is_active' => ! $bom->is_active])->save();

        return redirect()->route('production.bom.show', $bom)
            ->with('saved', __($bom->is_active ? 'production::message.bom_on' : 'production::message.bom_off'));
    }

    /** ⭐ ভেঙে আলাদা করা — এক চাপে; অঙ্ক আর খাতা [[ProductionOrders::unbuild()]]-এ */
    public function unbuild(Request $request, Bom $bom, ProductionOrders $orders): RedirectResponse
    {
        $data = $request->validate([
            'qty' => ['required', 'numeric', PlainNumber::RULE, 'gt:0', 'max:999999999'],
            'warehouse_id' => ['required', 'integer', new WarehouseInReach],
            'batch_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $order = $orders->unbuild((int) $bom->id, (string) $data['qty'], (int) $data['warehouse_id'],
            isset($data['batch_id']) ? (int) $data['batch_id'] : null, $data['note'] ?? null);

        return redirect()->route('production.order.show', $order)->with('saved', __('production::message.unbuilt', ['no' => $order->document_no]));
    }

    /** কোনো চালু বা শেষ হওয়া আদেশ এই BOM ধরে চলেছে কি না — তখন সারি আর বদলায় না */
    private function used(Bom $bom): bool
    {
        return ProductionOrder::acrossBranches()->where('bom_id', $bom->id)->where('status', '<>', ProductionOrder::CANCELLED)->exists();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Bom $bom): array
    {
        $company = CompanyContext::id();
        $product = Rule::exists('inv_products', 'id')->where('company_id', $company);

        return $request->validate([
            'code' => $bom === null
                ? ['required', 'string', 'max:30', Rule::unique('prd_boms', 'code')->where('company_id', $company)]
                : ['prohibited'],
            'product_id' => ['required', 'integer', $product],
            'yield_qty' => ['required', 'numeric', PlainNumber::RULE, 'gt:0'],
            'is_active' => ['nullable', 'boolean'],
            'backflush' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:300'],
            'lines' => ['required', 'array', 'min:1'],
            // ⓘ পুনর্কাজের BOM-এ পণ্যটা নিজেই কাঁচামাল (দ্বিতীয় ভাগ) — সাধারণ BOM-এ নিজেকে নয়
            'purpose' => ['nullable', Rule::in(Bom::PURPOSES)],
            'lines.*.product_id' => $request->input('purpose') === Bom::REWORK
                ? ['required', 'integer', 'distinct', $product]
                : ['required', 'integer', 'distinct', $product, Rule::notIn([$request->input('product_id')])],
            'lines.*.kind' => ['required', Rule::in(BomLine::KINDS)],
            'lines.*.qty' => ['required', 'numeric', PlainNumber::RULE, 'gt:0'],
            'lines.*.scrap_percent' => ['nullable', 'numeric', PlainNumber::RULE, 'min:0', 'lt:100'],
            // ⭐ সহ-পণ্যের খরচের ভাগ % — কেবল উপজাত সারিতে; কাঁচামালে শূন্য রাখা হয়
            'lines.*.cost_share' => ['nullable', 'numeric', PlainNumber::RULE, 'min:0', 'lt:100'],
            // ⭐ বিকল্প কাঁচামাল আর অনুপাত (৩০ ডিসেম্বর ২০২৬) — কেবল কাঁচামালের সারিতে; নিয়ম [[assertSubstitutes()]]-এ
            'lines.*.substitute_product_id' => ['nullable', 'integer', $product],
            'lines.*.substitute_ratio' => ['nullable', 'numeric', PlainNumber::RULE, 'min:0.0001', 'max:99999'],
            // ⭐ ধাপ (ধাপ ৪) — কাজের জায়গা, এক ফলনে কত মিনিট, প্রস্তুতির মিনিট; না দিলে শ্রম-মেশিনের আদর্শ শূন্য
            'steps' => ['nullable', 'array', 'max:50'],
            'steps.*.work_center_id' => ['required', 'integer', Rule::exists('prd_work_centers', 'id')->where('company_id', $company)->whereNull('deleted_at')],
            'steps.*.name' => ['required', 'string', 'max:120'],
            'steps.*.minutes' => ['required', 'numeric', PlainNumber::RULE, 'min:0', 'max:1000000'],
            'steps.*.setup_minutes' => ['nullable', 'numeric', PlainNumber::RULE, 'min:0', 'max:100000'],
            // ⭐ পরিদর্শন-বিন্দু — ধাপে মাপকাঠির ছক (ঐচ্ছিক; চালু ছক, নিজের কোম্পানির)
            'steps.*.qc_spec_id' => ['nullable', 'integer', Rule::exists('prd_qc_specs', 'id')->where('company_id', $company)->where('is_active', true)],
        ], [
            'lines.required' => __('production::message.bom_needs_lines'),
            'lines.min' => __('production::message.bom_needs_lines'),
            'lines.*.product_id.not_in' => __('production::message.bom_self'),
            'lines.*.product_id.distinct' => __('production::message.bom_twice'),
        ]);
    }

    /**
     * ⛔ বিকল্প একটা সারিরই — একই পণ্য অন্য সারিতে, দুই সারির বিকল্প বা তৈরি পণ্য নিজে হলে দেওয়া মালটা কোন সারির, বলা যেত না।
     *
     * @param  array<string, mixed>  $data
     */
    private function assertSubstitutes(array $data): void
    {
        $taken = array_map(intval(...), [$data['product_id'], ...array_column($data['lines'], 'product_id')]);

        foreach ($data['lines'] as $line) {
            $id = $line['kind'] === BomLine::INPUT ? (int) ($line['substitute_product_id'] ?? 0) : 0;
            if ($id === 0) {
                continue;
            }
            if (in_array($id, $taken, true)) {
                throw ValidationException::withMessages(['lines' => __('production::message.substitute_taken')]);
            }
            $taken[] = $id;
        }
    }

    /** @param array<string, mixed> $data */
    private function save(Bom $bom, array $data): Bom
    {
        $inputs = collect($data['lines'])->where('kind', BomLine::INPUT);

        if ($inputs->isEmpty()) {
            throw ValidationException::withMessages(['lines' => __('production::message.bom_needs_input')]);
        }

        // ⭐ পুনর্কাজের BOM — যে পণ্য সারানো হচ্ছে সেটাই কাঁচামালের সারিতে থাকতে হবে
        if (($data['purpose'] ?? Bom::MAKE) === Bom::REWORK && ! $inputs->contains(fn (array $l) => (int) $l['product_id'] === (int) $data['product_id'])) {
            throw ValidationException::withMessages(['lines' => __('production::message.rework_needs_self')]);
        }

        // ⛔ মূল পণ্যের ভাগ শূন্য বা কম হতে পারে না — সহ-পণ্যগুলো মিলে ১০০%-এর নিচে (মূল পণ্যই তো আদেশের উদ্দেশ্য)
        $co = collect($data['lines'])->where('kind', BomLine::BY_PRODUCT)
            ->reduce(fn (string $c, array $l) => bcadd($c, (string) (is_numeric($l['cost_share'] ?? null) ? $l['cost_share'] : '0'), 2), '0');
        if (bccomp($co, '100', 2) >= 0) {
            throw ValidationException::withMessages(['lines' => __('production::message.co_share_too_big')]);
        }

        $this->assertSubstitutes($data);

        return DB::transaction(function () use ($bom, $data): Bom {
            $bom->fill([
                'product_id' => $data['product_id'],
                'yield_qty' => $data['yield_qty'],
                'is_active' => (bool) ($data['is_active'] ?? false),
                'backflush' => (bool) ($data['backflush'] ?? false),
                'purpose' => $data['purpose'] ?? Bom::MAKE,
                'note' => $data['note'] ?? null,
            ]);

            if (! $bom->exists) {
                $bom->company_id = CompanyContext::id();
                $bom->created_by = auth()->id();
            }

            $bom->save();
            $bom->lines()->delete();

            foreach (array_values($data['lines']) as $i => $line) {
                BomLine::query()->create([
                    'bom_id' => $bom->id,
                    'product_id' => $line['product_id'],
                    'kind' => $line['kind'],
                    'qty' => $line['qty'],
                    'scrap_percent' => $line['kind'] === BomLine::INPUT ? ($line['scrap_percent'] ?? '0') : '0',
                    'cost_share' => $line['kind'] === BomLine::BY_PRODUCT ? ($line['cost_share'] ?? '0') : '0',
                    'substitute_product_id' => $line['kind'] === BomLine::INPUT ? (($line['substitute_product_id'] ?? null) ?: null) : null,
                    'substitute_ratio' => $line['kind'] === BomLine::INPUT ? (($line['substitute_ratio'] ?? null) ?: '1') : '1',
                    'sort' => $i,
                ]);
            }

            $bom->steps()->delete();
            foreach (array_values($data['steps'] ?? []) as $i => $step) {
                BomStep::query()->create([
                    'bom_id' => $bom->id,
                    'work_center_id' => $step['work_center_id'],
                    'name' => $step['name'],
                    'minutes' => $step['minutes'],
                    'setup_minutes' => $step['setup_minutes'] ?? '0',
                    'qc_spec_id' => ($step['qc_spec_id'] ?? null) ?: null,
                    'sort' => $i,
                ]);
            }

            return $bom->fresh(['lines', 'steps', 'product']);
        });
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return [
            'products' => Product::query()->active()->orderBy('name_en')->get(['id', 'name_en', 'name_bn', 'code']),
            'kinds' => [BomLine::INPUT => __('production::field.kind_input'), BomLine::BY_PRODUCT => __('production::field.kind_by_product')],
            'centers' => WorkCenter::query()->active()->orderBy('code')->get(),
            'specs' => QcSpec::query()->where('is_active', true)->orderBy('code')->get(),
        ];
    }
}
