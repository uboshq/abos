<?php

declare(strict_types=1);

namespace App\Modules\Finance\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Finance\Models\Institution;
use App\Modules\Finance\Models\InsuranceClaim;
use App\Modules\Finance\Models\InsurancePolicy;
use App\Modules\Finance\Models\InsurancePremium;
use App\Modules\Finance\Models\InsurancePrepayment;
use App\Modules\Finance\Services\InsurancePrepaymentService;
use App\Modules\Finance\Services\InsuranceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * বীমা পলিসি — মূলধনের পাতার ধাঁচে: শিরোনাম · বর্ণনা · [+ নতুন] → ট্যাব
 * → তালিকা; ফর্ম আলাদা পাতায়।
 *
 * ⓘ প্রিমিয়াম এখানে দেওয়া হয় না — "প্রিমিয়াম দিন" পরিশোধ ভাউচার খোলে,
 * আর ভাউচার পোস্ট হলে সারিটা নিজে "দেওয়া হয়েছে" হয় ([[InsurancePremium]])।
 */
class InsuranceController extends Controller implements HasMiddleware
{
    use GrandTotals;

    /** @var list<string> */
    private const TABS = ['all', 'due', 'unpaid', 'inactive'];

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly InsuranceService $insurance,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:finance.insurance.view', only: ['index', 'show']),
            new Middleware('can:finance.insurance.manage',
                only: ['create', 'store', 'edit', 'update', 'renewForm', 'renew', 'toggle', 'prepay']),
        ];
    }

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? PhoneInput::text($request, 'tab') : 'all';

        return view('finance::insurance.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tab' => $tab,
            'counts' => collect(self::TABS)->mapWithKeys(fn ($t) => [$t => $this->filtered($t)->count()]),
            // ⭐ সর্বমোট — ট্যাবের সব পাতা মিলে ([[GrandTotals]])
            'grand' => $this->grandTotals($this->picked($tab, $request), ['sum_insured' => 't.sum_insured', 'premium' => 't.premium']),
            'policies' => $this->picked($tab, $request)
                ->with(['institution', 'premiums'])
                // ⭐ পুরো বারের সাজানো ([[ListSort]], ২৭ নভেম্বর ২০২৬) — প্রথমটা আগের ক্রম (মেয়াদ শেষ আগে)
                ->tap(fn ($q) => ListSort::apply($q, $request, [
                    'due_soon' => ['ends_on', 'asc'],
                    'newest' => ['created_at', 'desc'],
                    'amount_high' => ['sum_insured', 'desc'],
                    'amount_low' => ['sum_insured', 'asc'],
                ]))
                ->tap(Standard::on(active: 'is_active', branch: 'branch_id', by: 'created_by'))
                ->paginate(PerPage::of())
                ->withQueryString(),
        ]);
    }

    public function show(Request $request, InsurancePolicy $policy): View
    {
        return view('finance::insurance.show', [
            'menu' => $this->menu->forUser($request->user()),
            'policy' => $policy->load(['institution', 'premiums.voucher']),

            /* ⭐ মাস শেষের অগ্রিম — কোন মাসে কত, কোন খাত থেকে, উল্টেছে কি না (পরিকল্পনা ৬.৩) */
            'prepayments' => InsurancePrepayment::query()->where('policy_id', $policy->id)
                ->with(['voucher', 'reversalVoucher', 'expenseAccount'])->orderByDesc('for_month')->orderBy('id')->get(),

            /* ⭐ এই পলিসির দাবি — জমা থাকাগুলোও (পরিকল্পনা ৬.৪) */
            'claims' => InsuranceClaim::query()->where('policy_id', $policy->id)
                ->orderByDesc('claimed_on')->orderByDesc('id')->get(),
        ]);
    }

    /**
     * ⭐ মাস শেষের অগ্রিম বীমা — অর্থ-মডিউলের পরিকল্পনা ৬.৩, ৬ অক্টোবর ২০২৬ ([[InsurancePrepaymentService]])। কেবল শেষ
     * হওয়া মাস; এক কিস্তিতে এক মাস একবারই; আগের মাসের অগ্রিম পরের মাসের প্রথম দিনে নিজে উল্টায়।
     */
    public function prepay(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
        ]);

        $done = app(InsurancePrepaymentService::class)->run(Carbon::createFromFormat('Y-m-d', $data['month'].'-01'));

        return back()->with('saved', __('finance::insurance.prepaid_done', $done));
    }

    public function create(Request $request): View
    {
        return $this->form($request, new InsurancePolicy([
            'covers' => InsurancePolicy::VEHICLE,
            'starts_on' => now()->startOfDay(),
            'ends_on' => now()->startOfDay()->addYear()->subDay(),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $policy = $this->insurance->create($this->validated($request));

        return redirect()
            ->route('finance.insurance.show', $policy)
            ->with('saved', __('finance::insurance.saved', ['no' => $policy->policy_no]));
    }

    public function edit(Request $request, InsurancePolicy $policy): View
    {
        return $this->form($request, $policy);
    }

    public function update(Request $request, InsurancePolicy $policy): RedirectResponse
    {
        $policy = $this->insurance->update($policy, $this->validated($request));

        return redirect()
            ->route('finance.insurance.show', $policy)
            ->with('saved', __('finance::insurance.saved', ['no' => $policy->policy_no]));
    }

    public function renewForm(Request $request, InsurancePolicy $policy): View
    {
        return view('finance::insurance.renew', [
            'menu' => $this->menu->forUser($request->user()),
            'policy' => $policy->load('institution'),
        ]);
    }

    public function renew(Request $request, InsurancePolicy $policy): RedirectResponse
    {
        $data = $request->validate([
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
            // ⛔ "1e5" `numeric` পার হয়ে bcmath-এ ৫০০ দিত — কেবল সাধারণ অঙ্ক, পলিসির ঘরের চার দশমিক পর্যন্ত (Finance লাইন-নিরীক্ষা, ১৩ অক্টোবর ২০২৬)
            'premium' => ['required', 'numeric', 'regex:/^\d+(\.\d{1,4})?$/', 'min:0', 'max:9999999999'],
            'sum_insured' => ['nullable', 'numeric', 'regex:/^\d+(\.\d{1,4})?$/', 'min:0', 'max:9999999999999'],
        ]);

        $this->insurance->renew($policy, $data);

        return redirect()
            ->route('finance.insurance.show', $policy)
            ->with('saved', __('finance::insurance.renewed'));
    }

    public function toggle(InsurancePolicy $policy): RedirectResponse
    {
        $this->insurance->setActive($policy, ! $policy->is_active);

        return back()->with('saved', __('finance::insurance.saved', ['no' => $policy->policy_no]));
    }

    private function form(Request $request, InsurancePolicy $policy): View
    {
        return view('finance::insurance.form', [
            'menu' => $this->menu->forUser($request->user()),
            'policy' => $policy,
            'insurers' => Institution::query()
                ->ofKind(Institution::INSURANCE)
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $policy->institution_id))
                ->orderBy('name_en')
                ->get()
                ->mapWithKeys(fn (Institution $i) => [$i->id => $i->label()])
                ->all(),
        ]);
    }

    /** @return Builder<InsurancePolicy> */
    /** ট্যাবের সারি, প্যানেলের ছাঁকনি (কী বীমা, মেয়াদ শেষ) আর খোঁজা বসিয়ে — তালিকা আর সর্বমোট একই কোয়েরি */
    private function picked(string $tab, Request $request): Builder
    {
        $term = trim(PhoneInput::text($request, 'q'));
        $day = function (string $key) use ($request): ?string {
            try {
                return filled($request->query($key)) ? Carbon::parse(PhoneInput::moment($request->query($key)) ?? 'now')->toDateString() : null;
            } catch (\Throwable) {
                return null;
            }
        };

        return $this->filtered($tab)
            ->when(in_array($request->query('covers'), InsurancePolicy::COVERS, true), fn ($q) => $q->where('covers', $request->query('covers')))
            ->when($day('from'), fn ($q, $d) => $q->whereDate('ends_on', '>=', $d))
            ->when($day('to'), fn ($q, $d) => $q->whereDate('ends_on', '<=', $d))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('policy_no', 'like', "%{$term}%")
                ->orWhere('subject', 'like', "%{$term}%")
                ->orWhereHas('institution', fn ($i) => $i->where('name_en', 'like', "%{$term}%")->orWhere('name_bn', 'like', "%{$term}%"))));
    }

    private function filtered(string $tab): Builder
    {
        return match ($tab) {
            'due' => InsurancePolicy::query()->inViewedBranch()->dueForRenewal(),
            'unpaid' => InsurancePolicy::query()->inViewedBranch()->whereHas('premiums',
                fn ($q) => $q->where('status', InsurancePremium::DRAFT)),
            'inactive' => InsurancePolicy::query()->inViewedBranch()->where('is_active', false),
            default => InsurancePolicy::query()->inViewedBranch(),
        };
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'institution_id' => ['nullable', 'integer',
                Rule::exists('fin_institutions', 'id')
                    ->where('company_id', CompanyContext::id())
                    ->where('kind', Institution::INSURANCE)],
            'institution_new' => ['nullable', 'string', 'max:160'],
            'policy_no' => ['required', 'string', 'max:60'],
            'covers' => ['required', Rule::in(InsurancePolicy::COVERS)],
            'subject' => ['required', 'string', 'max:200'],
            // ⛔ "1e5" `numeric` পার হয়ে bcmath-এ ৫০০ দিত; চার দশমিক — সম্পাদনার ফর্মে ঘরের মান "4500.0000" হয়েই ফেরে (Finance লাইন-নিরীক্ষা, ১৩ অক্টোবর ২০২৬)
            'sum_insured' => ['nullable', 'numeric', 'regex:/^\d+(\.\d{1,4})?$/', 'min:0', 'max:9999999999999'],
            'premium' => ['required', 'numeric', 'regex:/^\d+(\.\d{1,4})?$/', 'min:0', 'max:9999999999'],
            // ⭐ প্রিমিয়ামের কিস্তি — ডিফল্ট বছরে (পরিকল্পনা ৬.২)
            'frequency' => ['nullable', Rule::in(array_keys(InsurancePolicy::FREQUENCIES))],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
