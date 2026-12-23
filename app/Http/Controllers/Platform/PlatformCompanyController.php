<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\ListFilter\Columns;
use App\Core\Platform\Billing\PlatformBilling;
use App\Core\Platform\BusinessKinds;
use App\Core\Platform\Models\PlatformCoupon;
use App\Core\Platform\Models\PlatformDiscount;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformInvoice;
use App\Core\Platform\Models\PlatformPlan;
use App\Core\Platform\Models\PlatformRequest;
use App\Core\Platform\Models\PlatformViewGrant;
use App\Core\Platform\PlatformDesk;
use App\Core\Platform\PlatformLimits;
use App\Core\Platform\TwoPerson;
use App\Core\Services\Ownership;
use App\Core\Support\LoginMobile;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Core\Support\SpreadsheetCell;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\SystemAdmin\Support\PlatformModules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ⭐ সব কোম্পানি, অনুমোদনের অপেক্ষা, নতুন কোম্পানি, কোম্পানির পাতা — মালিক, ১৩ ডিসেম্বর ২০২৬ (নমুনা ১, ২, ৫)।
 * ⛔ কোনো কোম্পানির ব্যবসার তথ্য এখানে নেই — কেবল সংখ্যা আর আকার (মানুষ, শাখা)।
 */
final class PlatformCompanyController extends PlatformController
{
    public function index(): View
    {
        $this->authorizePlatform('view');

        // ⭐ এক-লাইনের বার — খোঁজা, ছাঁকনি, সাজানো, প্রিন্ট, Excel (১৬ ডিসেম্বর ২০২৬)
        $request = request();
        $term = self::term($request);
        [$query, $filters] = $this->listBar($request,
            fn () => Company::query()->with('platformPlan')->when($term, fn ($q, $t) => $q->where(fn ($w) => $w->where('name_en', 'like', "%{$t}%")
                ->orWhere('name_bn', 'like', "%{$t}%")->orWhere('code', 'like', "%{$t}%")->orWhere('email', 'like', "%{$t}%")->orWhere('phone', 'like', "%{$t}%"))),
            [
                Columns::is('status', __('platform.col_status'), 'platform_status',
                    collect(['trial', 'active', 'suspended', 'closed', 'vendor'])->mapWithKeys(fn ($s) => [$s => __('platform.status.'.$s)])->all()),
                Columns::is('plan', __('platform.col_plan'), 'platform_plan_id',
                    PlatformPlan::query()->orderBy('sort')->get()->mapWithKeys(fn ($p) => [(string) $p->id => $p->name()])->all()),
                Columns::is('type', __('platform.col_type'), 'business_type',
                    collect(BusinessKinds::keys())->mapWithKeys(fn ($t) => [$t => __('platform.types.'.$t)])->all()),
            ],
            ['name_az' => ['name_en', 'asc'], 'name_za' => ['name_en', 'desc'], 'newest' => ['id', 'desc'], 'oldest' => ['id', 'asc']],
        );
        $companies = $query->paginate(PerPage::of())->withQueryString();
        $people = DB::table('company_user')->where('is_active', true)->selectRaw('company_id, count(*) as n')->groupBy('company_id')->pluck('n', 'company_id');
        $branches = Branch::query()->withoutGlobalScopes()->selectRaw('company_id, count(*) as n')->groupBy('company_id')->pluck('n', 'company_id');

        return $this->page('index', [
            'companies' => $companies,
            'filters' => $filters,
            'people' => $people,
            'branches' => $branches,
            'requests' => PlatformRequest::query()->with('plan')->where('status', 'pending')->latest()->get(),
            // ⓘ গোনা আর মাসিক আয় গোটা টেবিলের — এই পাতার নয়
            'counts' => Company::query()->selectRaw('platform_status, count(*) as n')->groupBy('platform_status')->pluck('n', 'platform_status'),
            'monthly' => $this->monthly(),
        ]);
    }

    /** ⭐ তালিকার খোঁজা ও ছাঁকনি — নাম/কোড/ইমেইল/ফোন, অবস্থা, প্ল্যান, ধরন (১৫ ডিসেম্বর ২০২৬) */
    private function filtered(Request $request): Builder
    {
        $q = Company::query()->with('platformPlan')->orderByRaw("platform_status = 'vendor' desc")->orderBy('name_en')->orderBy('id');
        if ($term = trim(PhoneInput::text($request, 'q', ''))) {
            $q->where(fn ($w) => $w->where('name_en', 'like', "%{$term}%")->orWhere('name_bn', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%"));
        }
        if ($status = PhoneInput::text($request, 'status', '')) {
            $q->where('platform_status', $status);
        }
        if ($plan = (int) $request->query('plan', 0)) {
            $q->where('platform_plan_id', $plan);
        }
        if ($type = PhoneInput::text($request, 'type', '')) {
            $q->where('business_type', $type);
        }

        return $q;
    }

    /** ⭐ তালিকা Excel-এ (CSV, বাংলা ঠিক রাখতে BOM) — ছাঁকনি মেনে */
    public function export(Request $request): StreamedResponse
    {
        $this->authorizePlatform('view');
        $rows = $this->filtered($request)->get();
        $people = DB::table('company_user')->where('is_active', true)->selectRaw('company_id, count(*) as n')->groupBy('company_id')->pluck('n', 'company_id');
        PlatformEvent::write($request->user(), null, 'export', 'companies', null, (string) $rows->count());

        return response()->streamDownload(function () use ($rows, $people): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('platform.col_code'), __('platform.col_name'), __('platform.col_status'), __('platform.col_plan'), __('platform.col_type'), __('platform.col_people'), __('platform.edit.phone'), __('platform.edit.email'), __('platform.edit.bin'), __('platform.edit.district'), __('platform.trial_until')]);
            foreach ($rows as $c) {
                fputcsv($out, SpreadsheetCell::row([$c->code, $c->name(), __('platform.status.'.$c->platform_status), $c->platformPlan?->name(), $c->business_type ? __('platform.types.'.$c->business_type) : '', (int) ($people[$c->id] ?? 0), $c->phone, $c->email, $c->bin, $c->district, $c->trial_ends_at]));
            }
            fclose($out);
        }, 'companies-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create(): View
    {
        $this->authorizePlatform('open');

        return $this->page('create', ['plans' => PlatformPlan::query()->where('is_active', true)->orderBy('sort')->get(), 'types' => BusinessKinds::offered()]);
    }

    public function store(Request $request, PlatformDesk $desk): RedirectResponse
    {
        $this->authorizePlatform('open');
        LoginMobile::prepare($request);

        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:160', 'regex:/[A-Za-z]/'],
            'business_type' => ['required', Rule::in(BusinessKinds::keys())],
            // ⭐ more kinds besides the main one (owner, 20 Dec 2026)
            'business_kinds' => ['nullable', 'array'],
            'business_kinds.*' => ['string', Rule::in(BusinessKinds::keys())],
            'plan_id' => ['required', 'integer', Rule::exists('platform_plans', 'id')->where('is_active', true)],
            'start' => ['required', Rule::in(['trial', 'active'])],
            'admin_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:191', Rule::unique('users', 'email')],
            'mobile' => LoginMobile::rules(null),
        ], LoginMobile::messages() + ['business_name.regex' => __('platform.name_needs_latin')]);

        // ⭐ ৬ ঘরের বাকি তথ্য (১৫ ডিসেম্বর ২০২৬) — খোলার পরে কোম্পানিতে বসে; কুপন আগে যাচাই
        $extra = $request->validate([
            'name_bn' => ['nullable', 'string', 'max:191'], 'legal_name' => ['nullable', 'string', 'max:191'],
            'bin' => ['nullable', 'string', 'max:32'], 'tin' => ['nullable', 'string', 'max:32'], 'trade_licence' => ['nullable', 'string', 'max:64'],
            'address_bn' => ['nullable', 'string', 'max:500'], 'district' => ['nullable', 'string', 'max:60'],
            'company_phone' => ['nullable', 'string', 'max:25'], 'company_email' => ['nullable', 'email', 'max:191'],
            'billing_cycle' => ['nullable', Rule::in(['monthly', 'yearly'])], 'billing_email' => ['nullable', 'email', 'max:191'], 'billing_phone' => ['nullable', 'string', 'max:25'],
            'coupon' => ['nullable', 'string', 'max:32'],
        ]);
        $coupon = null;
        if (filled($extra['coupon'] ?? null)) {
            $coupon = PlatformCoupon::query()->where('code', mb_strtoupper(trim((string) $extra['coupon'])))->first();
            if (! $coupon || ! $coupon->usable()) {
                return back()->withInput()->withErrors(['coupon' => __('platform.coupon.bad')]);
            }
        }

        $opened = $desk->open(array_merge($data, ['plan_id' => (int) $data['plan_id']]), 'platform', $request->user());

        // ⭐ প্ল্যানের সুবিধা — প্ল্যানে না থাকা মডিউল বন্ধ (ব্যবসার ধরনের সাজের পরে)
        $openedPlan = PlatformPlan::query()->find((int) $data['plan_id']);
        app(PlatformModules::class)->applyPlan($opened['company'], $openedPlan?->modules, $request->user(), (string) $openedPlan?->code);

        $fill = array_filter([
            'name_bn' => $extra['name_bn'] ?? null, 'legal_name' => $extra['legal_name'] ?? null, 'bin' => $extra['bin'] ?? null, 'tin' => $extra['tin'] ?? null,
            'trade_licence' => $extra['trade_licence'] ?? null, 'address_bn' => $extra['address_bn'] ?? null, 'district' => $extra['district'] ?? null,
            'phone' => $extra['company_phone'] ?? null, 'email' => $extra['company_email'] ?? null, 'billing_cycle' => $extra['billing_cycle'] ?? null,
            'billing_email' => $extra['billing_email'] ?? null, 'billing_phone' => $extra['billing_phone'] ?? null,
        ], fn ($v) => filled($v));
        if ($fill !== []) {
            $opened['company']->forceFill($fill)->save();
        }
        if ($coupon) {
            PlatformDiscount::query()->create([
                'company_id' => $opened['company']->id, 'kind' => $coupon->kind, 'value' => $coupon->value,
                'starts_on' => today(), 'ends_on' => today()->addMonthsNoOverflow($coupon->months)->subDay(),
                'reason' => __('platform.coupon.reason', ['code' => $coupon->code]), 'created_by' => $request->user()->id,
            ]);
            $coupon->increment('used');
            PlatformEvent::write($request->user(), $opened['company']->id, 'discount', 'coupon', null, $coupon->code);
        }

        return redirect()->route('platform.company.show', $opened['company'])->with('invite', $opened['invite']);
    }

    public function show(Company $company): View
    {
        $this->authorizePlatform('view');

        return $this->page('show', [
            'company' => $company->load('platformPlan'),
            'people' => DB::table('company_user')->where('company_id', $company->id)->where('is_active', true)->count(),
            'branches' => Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->count(),
            'events' => PlatformEvent::query()->with('user')->where('company_id', $company->id)->latest('created_at')->limit(50)->get(),
            // ⭐ ছাড়, বিল, পরের বিল কেমন হবে (১৫ ডিসেম্বর ২০২৬)
            'discounts' => PlatformDiscount::query()->with('creator')->where('company_id', $company->id)->latest('id')->get(),
            'bills' => PlatformInvoice::query()->where('company_id', $company->id)->latest('period')->limit(24)->get(),
            'preview' => app(PlatformBilling::class)->preview($company, today()),
            // ⭐ সুপার অ্যাডমিন সামলানো + রোলের সারাংশ (১৫ ডিসেম্বর ২০২৬) — নাম আর সংখ্যা, ব্যবসার তথ্য নয়
            'owners' => app(Ownership::class)->activeOwnersIn($company->id),
            'members' => User::query()->where('is_active', true)->whereHas('companies', fn ($q) => $q->whereKey($company->id))->orderBy('name')->get(['id', 'name', 'email']),
            'roleCounts' => DB::table('model_has_roles as mhr')->join('roles as r', 'r.id', '=', 'mhr.role_id')
                ->where('mhr.company_id', $company->id)->where('mhr.model_type', User::class)
                ->selectRaw('r.name, count(*) as n')->groupBy('r.name')->orderByDesc('n')->pluck('n', 'r.name'),
            // ⭐ সাপোর্টের দেখার সম্মতি আর ছবির মাপ (১৬ ডিসেম্বর ২০২৬)
            'grants' => PlatformViewGrant::query()->with(['asker', 'decider'])->where('company_id', $company->id)->latest('id')->limit(5)->get(),
            'imageLimits' => PlatformCompanySettingsController::valuesFor($company->id),
            // ⭐ ব্যবসার ধরন আর চালু মডিউল (২০ ডিসেম্বর ২০২৬) — বদল আলাদা পাতায়, আগে দেখে ([[PlatformBusinessKindController]])
            'modulesOn' => collect(app(PlatformModules::class)->tree($company))
                ->filter(fn (array $m) => (bool) $m['on'])->pluck('label')->values()->all(),
            // ⭐ সীমার ব্যবহার — মানুষ, শাখা, কোম্পানি; ৮০%-এ হলুদ (CO, মালিকের OK ২০ ডিসেম্বর ২০২৬; [[PlatformLimits]])
            'usage' => collect(PlatformLimits::KINDS)
                ->mapWithKeys(fn (string $kind) => [$kind => app(PlatformLimits::class)->of($company, $kind)])->all(),
            'limitMode' => app(PlatformLimits::class)->mode($company),
            // ⭐ প্ল্যান বদলের ইতিহাস — কে, কবে, কোন প্ল্যান থেকে কোনটায় ([[PlatformCompanyEditController]] লেখে)
            'planHistory' => PlatformEvent::query()->with('user')->where('company_id', $company->id)->where('action', 'plan')
                ->where('field', 'platform_plan_id')->latest('created_at')->limit(30)->get(),
            'planNames' => PlatformPlan::query()->get()->mapWithKeys(fn ($p) => [(string) $p->id => $p->name()])->all(),
        ]);
    }

    public function status(Request $request, Company $company, PlatformDesk $desk): RedirectResponse
    {
        $this->authorizePlatform('lifecycle');

        $data = $request->validate([
            'to' => ['required', Rule::in(['active', 'suspended', 'closed'])],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        // ⭐ legal hold থাকলে বন্ধ নয়; দুইজনের সই চালু থাকলে বন্ধ অপেক্ষায় যায় (১৬ ডিসেম্বর ২০২৬)
        if ($data['to'] === 'closed' && $company->legal_hold_at !== null) {
            return back()->withErrors(['to' => __('platform.hold.blocks_close')]);
        }
        if ($data['to'] === 'closed' && TwoPerson::on()) {
            TwoPerson::ask('close', $company, [], $data['reason'], $request->user());

            return back()->with('saved', __('platform.two.waiting'));
        }

        $desk->move($company, $data['to'], $data['reason'], $request->user());

        return back()->with('saved', __('platform.status_saved'));
    }

    /** ⭐ এই কোম্পানির নিজের সীমা — খালি = প্ল্যানেরটা; প্রতিটা বদল খাতায় */
    public function limits(Request $request, Company $company): RedirectResponse
    {
        $this->authorizePlatform('shape');

        $data = $request->validate([
            'max_users' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_branches' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'max_companies' => ['nullable', 'integer', 'min:1', 'max:1000'],
            // ⭐ নিজের স্টোরেজ, MB — খালি = প্ল্যানের ([[StorageUsage]], ২০ ডিসেম্বর ২০২৬)
            'storage_mb' => ['nullable', 'integer', 'min:100', 'max:10000000'],
        ]);

        foreach (['max_users', 'max_branches', 'max_companies', 'storage_mb'] as $field) {
            // ⓘ পুরনো ফর্ম স্টোরেজের ঘর পাঠায় না — তখন যেমন আছে থাকে, খালি হয়ে যায় না
            if ($field === 'storage_mb' && ! $request->has('storage_mb')) {
                continue;
            }
            $new = isset($data[$field]) ? (int) $data[$field] : null;
            $old = $company->{$field} === null ? null : (int) $company->{$field};
            if ($new !== $old) {
                $company->forceFill([$field => $new])->save();
                PlatformEvent::write($request->user(), (int) $company->id, 'limit', $field, $old === null ? '—' : (string) $old, $new === null ? '—' : (string) $new);
            }
        }

        return back()->with('saved', __('platform.limits_saved'));
    }

    /** ⭐ এই কোম্পানির নিজের মাসিক দাম আর ছাড়ের কারণ — খালি = প্ল্যানের দাম; প্রতিটা বদল খাতায় (মালিক, ১৪ ডিসেম্বর ২০২৬) */
    public function price(Request $request, Company $company): RedirectResponse
    {
        $this->authorizePlatform('plans');

        $data = $request->validate([
            'monthly_price' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'price_note' => ['nullable', 'string', 'max:200'],
        ]);

        $new = isset($data['monthly_price']) ? bcadd((string) $data['monthly_price'], '0', 2) : null;
        $old = $company->monthly_price === null ? null : bcadd((string) $company->monthly_price, '0', 2);
        $note = filled($data['price_note'] ?? null) ? trim((string) $data['price_note']) : null;

        if ($new !== $old || $note !== $company->price_note) {
            $company->forceFill(['monthly_price' => $new, 'price_note' => $note])->save();
            PlatformEvent::write($request->user(), (int) $company->id, 'price', 'monthly_price', $old ?? '—', $new ?? '—', $note);
        }

        return back()->with('saved', __('platform.price_saved'));
    }

    /** ⓘ মাসিক আয় — চালু কোম্পানির নিজের দাম, না থাকলে প্ল্যানের; টাকা স্ট্রিং-এ (bcadd), float নয় */
    private function monthly(): string
    {
        $prices = PlatformPlan::query()->pluck('monthly_price', 'id');

        $sum = '0.00';
        foreach (Company::query()->where('platform_status', 'active')->whereNotNull('platform_plan_id')->get(['id', 'platform_plan_id', 'monthly_price']) as $c) {
            $sum = bcadd($sum, (string) ($c->monthly_price ?? $prices[$c->platform_plan_id] ?? '0'), 2);
        }

        return $sum;
    }
}
