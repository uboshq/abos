<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\ListFilter\Facets;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\Doctor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ ফার্মেসির ডাক্তারের তালিকা (মালিক, ১৮ ডিসেম্বর ২০২৬) — তালিকা, নতুন, বদল; আর কাউন্টার থেকে এক ধাপে নতুন ডাক্তার ({@see quick()})।
 */
class DoctorController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:sales.doctor.view', only: ['index']),
            new Middleware('can:sales.doctor.manage', only: ['create', 'store', 'edit', 'update']),
        ];
    }

    public function index(Request $request): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        $all = $request->boolean('inactive');

        $doctors = Doctor::query()
            ->when(! $all, fn ($w) => $w->where('is_active', true))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")
                ->orWhere('phone', 'like', "%{$q}%")->orWhere('bmdc_no', 'like', "%{$q}%")))
            ->orderBy('name')
            ->tap(Standard::on(dates: 'created_at', by: 'created_by'))->paginate(PerPage::of())->withQueryString();

        return view('sales::doctor.index', [
            'menu' => $this->menu->forUser($request->user()),
            'doctors' => $doctors,
            'filters' => Facets::panel([Facets::flag('inactive', (string) __('sales::doctor.show_inactive'))], $request),
            'inactive' => $all,
            'canManage' => (bool) $request->user()?->can('sales.doctor.manage'),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Doctor(['is_active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        Doctor::query()->create($this->validated($request, null) + [
            'company_id' => CompanyContext::id(), 'is_active' => true, 'created_by' => $request->user()?->id,
        ]);

        return redirect()->route('sales.doctor.index')->with('status', __('sales::doctor.saved'));
    }

    public function edit(Request $request, int $doctor): View
    {
        return $this->form($request, Doctor::query()->findOrFail($doctor));
    }

    public function update(Request $request, int $doctor): RedirectResponse
    {
        $row = Doctor::query()->findOrFail($doctor);
        $row->update($this->validated($request, $row) + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('sales.doctor.index')->with('status', __('sales::doctor.saved'));
    }

    /**
     * ⭐ কাউন্টার থেকে নতুন ডাক্তার — JSON; একই BMDC আবার এলে আগের সারিটাই ফেরত (দ্বিতীয় সারি নয়)।
     * ⓘ চাবি: কাউন্টারের (pos.view বা sales.pos) অথবা sales.doctor.manage; ভুল হলে ৪২২ (Laravel-এর JSON যাচাই)।
     */
    public function quick(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null && ($user->can('pos.view') || $user->can('sales.pos') || $user->can('sales.doctor.manage')), 403);

        $this->normaliseBmdc($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'designation' => ['nullable', 'string', 'max:160'],
            'specialty' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s]+$/'],
            'bmdc_no' => ['nullable', 'string', 'max:30'],
        ]);
        $fields = $this->clean($data);

        $doctor = DB::transaction(function () use ($fields, $user): Doctor {
            if ($fields['bmdc_no'] !== null) {
                $same = Doctor::query()->where('bmdc_no', $fields['bmdc_no'])->lockForUpdate()->first();
                if ($same !== null) {
                    return $same;
                }
            }

            return Doctor::query()->create($fields + ['company_id' => CompanyContext::id(), 'is_active' => true, 'created_by' => $user->id]);
        });

        return response()->json([
            'id' => (int) $doctor->id,
            'name' => $doctor->name,
            'designation' => (string) $doctor->designation,
            'specialty' => (string) $doctor->specialty,
            'phone' => (string) $doctor->phone,
            'label' => $doctor->label(),
        ], $doctor->wasRecentlyCreated ? 201 : 200);
    }

    private function form(Request $request, Doctor $doctor): View
    {
        return view('sales::doctor.form', ['menu' => $this->menu->forUser($request->user()), 'doctor' => $doctor]);
    }

    /** @return array{name: string, designation: ?string, specialty: ?string, bmdc_no: ?string, chamber: ?string, phone: ?string} */
    private function validated(Request $request, ?Doctor $row): array
    {
        $this->normaliseBmdc($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'designation' => ['nullable', 'string', 'max:160'],
            'specialty' => ['nullable', 'string', 'max:120'],
            'bmdc_no' => ['nullable', 'string', 'max:30',
                Rule::unique('sal_doctors', 'bmdc_no')->where('company_id', CompanyContext::id())->ignore($row?->id)],
            'chamber' => ['nullable', 'string', 'max:200'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s]+$/'],
        ]);

        return $this->clean($data);
    }

    /** ⓘ BMDC নম্বর এক ছাঁচে — ফাঁকা বাদ, বড় হাতে — যাতে "a 12" আর "A12" একই ডাক্তার হয়, যাচাইয়ের আগেই */
    private function normaliseBmdc(Request $request): void
    {
        $raw = $request->input('bmdc_no');
        if (is_string($raw)) {
            $request->merge(['bmdc_no' => mb_strtoupper((string) preg_replace('/\s+/u', '', $raw))]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, designation: ?string, specialty: ?string, bmdc_no: ?string, chamber: ?string, phone: ?string}
     */
    private function clean(array $data): array
    {
        $text = fn (string $key): ?string => filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;

        return [
            'name' => trim((string) $data['name']),
            'designation' => $text('designation'),
            'specialty' => $text('specialty'),
            'bmdc_no' => $text('bmdc_no'),
            'chamber' => $text('chamber'),
            'phone' => $text('phone'),
        ];
    }
}
