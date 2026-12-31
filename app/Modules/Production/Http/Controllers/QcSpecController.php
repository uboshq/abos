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
use App\Modules\Production\Models\QcSpec;
use App\Modules\Production\Models\QcSpecLine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ মাপকাঠির ছক — পণ্য ধরে মেঝের মাপ (প্রোডাকশন স্যুট, ২৩ ডিসেম্বর ২০২৬; [[QcSpec]])। দেখা `production.view`, সাজানো BOM-এর
 *   চাবিতে (`production.bom.manage`) — ধাপ আর তার পরিদর্শন একই লোক বসান।
 * ⓘ মোছা নেই, বন্ধ আছে। সারি বদলালে পুরনো পরিদর্শনের রায় বদলায় না — তারা তখনকার সীমা নিজের সাথে রাখে।
 */
class QcSpecController extends Controller
{
    use SortsLists;

    /** ⓘ ফর্মে এতগুলো সারির ঘর — খালি নাম = সারি নয় */
    public const ROWS = 10;

    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request): View
    {
        $set = new FilterSet([
            (new ChoiceFacet('state', __('production::field.state'), [
                'active' => ['label' => __('production::field.active'), 'apply' => fn (Builder $q) => $q->where('is_active', true)],
                'inactive' => ['label' => __('production::field.inactive'), 'apply' => fn (Builder $q) => $q->where('is_active', false)],
            ], default: 'active'))->look('green', '✓'),
        ]);

        $base = fn () => QcSpec::query()->when(PhoneInput::text($request, 'q') !== '', function (Builder $q) use ($request) {
            $term = '%'.PhoneInput::text($request, 'q').'%';
            $q->where(fn (Builder $w) => $w->where('code', 'like', $term)->orWhere('name', 'like', $term)
                ->orWhereHas('product', fn (Builder $p) => $p->where('name_en', 'like', $term)->orWhere('name_bn', 'like', $term)));
        });

        $query = $base()->with('product')->withCount('lines');
        $set = $set->plus(Standard::facets($base(), dates: 'created_at', of: ['product_id'], by: 'created_by'));
        $set->apply($query, $request);
        $sort = $this->applySort($query, $request, [
            'code' => fn ($q) => $q->orderBy('code'),
            'recent' => fn ($q) => $q->orderByDesc('id'),
        ]);

        return view('production::qcspec.index', [
            'menu' => $this->menu->forUser($request->user()),
            'specs' => $query->paginate(PerPage::of())->withQueryString(),
            'filters' => Panel::of($set, $base, $request),
            'q' => $request->query('q'),
            'sort' => $sort,
            'sortOptions' => ['code' => __('production::field.sort_code'), 'recent' => __('production::field.sort_recent')],
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new QcSpec(['is_active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->save(new QcSpec(['company_id' => CompanyContext::id(), 'created_by' => auth()->id()]), $request);

        return redirect()->route('production.qcspec.index')->with('saved', __('production::message.qc_spec_saved'));
    }

    public function edit(Request $request, QcSpec $spec): View
    {
        return $this->form($request, $spec->load('lines'));
    }

    public function update(Request $request, QcSpec $spec): RedirectResponse
    {
        $this->save($spec, $request);

        return redirect()->route('production.qcspec.index')->with('saved', __('production::message.qc_spec_saved'));
    }

    public function toggle(QcSpec $spec): RedirectResponse
    {
        $spec->forceFill(['is_active' => ! $spec->is_active])->save();

        return redirect()->route('production.qcspec.index')->with('saved', __('production::message.qc_spec_saved'));
    }

    private function form(Request $request, QcSpec $spec): View
    {
        return view('production::qcspec.form', [
            'menu' => $this->menu->forUser($request->user()),
            'spec' => $spec,
            'products' => Product::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name_en', 'name_bn']),
            'rows' => self::ROWS,
        ]);
    }

    private function save(QcSpec $spec, Request $request): void
    {
        $company = CompanyContext::id();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('prd_qc_specs', 'code')->where('company_id', $company)->ignore($spec->id)],
            'name' => ['required', 'string', 'max:120'],
            'product_id' => ['required', 'integer', Rule::exists('inv_products', 'id')->where('company_id', $company)],
            'is_active' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:300'],
            'lines' => ['nullable', 'array', 'max:'.self::ROWS],
            'lines.*.name' => ['nullable', 'string', 'max:80'],
            'lines.*.kind' => ['nullable', Rule::in(QcSpecLine::KINDS)],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
            'lines.*.min_value' => ['nullable', 'numeric', PlainNumber::RULE],
            'lines.*.max_value' => ['nullable', 'numeric', PlainNumber::RULE],
        ]);

        $lines = collect($data['lines'] ?? [])->filter(fn (array $l) => trim((string) ($l['name'] ?? '')) !== '')->values();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => __('production::message.qc_spec_empty')]);
        }
        foreach ($lines as $i => $l) {
            $number = ($l['kind'] ?? QcSpecLine::NUMBER) === QcSpecLine::NUMBER;
            $min = $l['min_value'] ?? null;
            $max = $l['max_value'] ?? null;
            // ⛔ সংখ্যার মাপে অন্তত একটা সীমা — নইলে সবই "পাস", মাপার মানে থাকে না; নিচেরটা উপরেরটার বেশি নয়
            if ($number && ($min === null || $min === '') && ($max === null || $max === '')) {
                throw ValidationException::withMessages(['lines' => __('production::message.qc_line_no_limit', ['name' => $l['name']])]);
            }
            if ($number && is_numeric($min) && is_numeric($max) && bccomp((string) $min, (string) $max, 4) > 0) {
                throw ValidationException::withMessages(['lines' => __('production::message.qc_line_min_over_max', ['name' => $l['name']])]);
            }
        }

        DB::transaction(function () use ($spec, $data, $lines): void {
            $spec->fill(['code' => $data['code'], 'name' => $data['name'], 'product_id' => $data['product_id'],
                'is_active' => (bool) ($data['is_active'] ?? false), 'note' => $data['note'] ?? null])->save();
            $spec->lines()->delete();
            foreach ($lines as $i => $l) {
                $number = ($l['kind'] ?? QcSpecLine::NUMBER) === QcSpecLine::NUMBER;
                QcSpecLine::query()->create(['spec_id' => $spec->id, 'name' => trim((string) $l['name']),
                    'kind' => $number ? QcSpecLine::NUMBER : QcSpecLine::CHECK, 'unit' => $number ? ($l['unit'] ?? null) : null,
                    'min_value' => $number && is_numeric($l['min_value'] ?? null) ? $l['min_value'] : null,
                    'max_value' => $number && is_numeric($l['max_value'] ?? null) ? $l['max_value'] : null, 'sort' => $i]);
            }
        });
    }
}
