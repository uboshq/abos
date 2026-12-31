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
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\GeoUnit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ডিস্ট্রিবিউটরের তালিকা আর ফর্ম — সেলস ইন্টেলিজেন্স ধাপ ২ (নমুনা v2-এর পর্দা ৫, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ তালিকায় এখন কেবল মাস্টারের ঘর; নভেম্বরের লিফটিং/সেকেন্ডারি/লক্ষ্য % কলাম ধাপ ৩-এর এন্ট্রি এলে বসবে —
 *    তথ্য ছাড়া কলাম দেখালে শূন্যের সারি "সত্যি শূন্য" বলে পড়া হত।
 * ⛔ টেরিটরি কেবল এই কোম্পানির, আর কেবল "টেরিটরি" স্তরের ঘর — বিভাগ বা এলাকায় ডিস্ট্রিবিউটর বসে না।
 */
final class DistributorController implements HasMiddleware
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
        $list = Distributor::query()->with('territory')
            ->when(trim(PhoneInput::text($request, 'q')) ?: null, fn ($query, $term) => $query->where(
                fn ($w) => $w->where('code', 'like', "%{$term}%")
                    ->orWhere('name', 'like', "%{$term}%")
                    ->orWhere('owner_name', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
            ))
            ->tap(fn ($q) => ListSort::apply($q, $request, ['name_az' => ['name', 'asc'], 'code' => ['code', 'asc'], 'newest' => ['id', 'desc']]));

        $filters = Columns::set([
            Columns::is('territory', __('sales_intel::field.territory'), 'territory_id', $this->territories()),
            Columns::is('abos', __('sales_intel::field.abos_linked'), 'abos_linked', ['1' => __('sales_intel::message.linked'), '0' => __('sales_intel::message.not_linked')]),
            Columns::is('active', __('sales_intel::field.status'), 'is_active', ['1' => __('sales_intel::message.active'), '0' => __('sales_intel::message.inactive')]),
        ]);
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at'));
        $filters->apply($list, $request);

        $grand = [
            'opening_due' => (string) (clone $list)->sum('opening_due'),
            'credit_limit' => (string) (clone $list)->sum('credit_limit'),
        ];

        return view('sales_intel::distributor.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'distributors' => $list->paginate(PerPage::of())->withQueryString(),
            'grand' => $grand,
            'q' => $request->query('q'),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Distributor(['is_active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        $distributor = new Distributor;
        $distributor->fill($this->validated($request, null))->save();

        return redirect()->route('sales_intel.distributors.index')->with('saved', __('sales_intel::message.distributor_saved', ['name' => $distributor->name]));
    }

    public function edit(Request $request, Distributor $distributor): View
    {
        return $this->form($request, $distributor);
    }

    public function update(Request $request, Distributor $distributor): RedirectResponse
    {
        $distributor->fill($this->validated($request, $distributor))->save();

        return redirect()->route('sales_intel.distributors.index')->with('saved', __('sales_intel::message.distributor_saved', ['name' => $distributor->name]));
    }

    private function form(Request $request, Distributor $distributor): View
    {
        return view('sales_intel::distributor.form', [
            'menu' => $this->menu->forUser($request->user()),
            'distributor' => $distributor,
            'territories' => $this->territories(onlyActive: true),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Distributor $distributor): array
    {
        $company = CompanyContext::id();

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('si_distributors', 'code')->where('company_id', $company)->ignore($distributor?->id)],
            'name' => ['required', 'string', 'max:255'],
            'owner_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:1000'],
            // ⛔ কেবল এই কোম্পানির, কেবল টেরিটরি স্তরের, চালু ঘর
            'territory_id' => ['required', 'integer', Rule::exists('si_geo_units', 'id')->where('company_id', $company)->where('level', 'territory')->where('is_active', true)->whereNull('deleted_at')],
            'abos_linked' => ['sometimes', 'boolean'],
            'opening_due' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data['abos_linked'] = $request->boolean('abos_linked');
        $data['is_active'] = $request->boolean('is_active');
        $data['opening_due'] = (string) ($data['opening_due'] ?? '0');
        // ⓘ খালি সীমা = সীমা নেই (null), শূন্য নয়
        $data['credit_limit'] = ($data['credit_limit'] ?? '') === '' ? null : (string) $data['credit_limit'];

        return $data;
    }

    /** @return array<int|string, string> টেরিটরির id → "কোড · নাম" */
    private function territories(bool $onlyActive = false): array
    {
        return GeoUnit::query()->where('level', 'territory')
            ->when($onlyActive, fn ($q) => $q->where('is_active', true))
            ->orderBy('code')->get()
            ->mapWithKeys(fn (GeoUnit $t) => [$t->id => $t->code.' · '.($t->name_bn ?? $t->name_en ?? '')])->all();
    }
}
