<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformPlan;
use App\Core\Platform\Models\PlatformRequest;
use App\Core\Platform\PlatformDesk;
use App\Core\Support\LoginMobile;
use App\Core\Support\PerPage;
use App\Models\Branch;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ সব কোম্পানি, অনুমোদনের অপেক্ষা, নতুন কোম্পানি, কোম্পানির পাতা — মালিক, ১৩ ডিসেম্বর ২০২৬ (নমুনা ১, ২, ৫)।
 * ⛔ কোনো কোম্পানির ব্যবসার তথ্য এখানে নেই — কেবল সংখ্যা আর আকার (মানুষ, শাখা)।
 */
final class PlatformCompanyController extends PlatformController
{
    public function index(): View
    {
        $this->authorizePlatform('view');

        $companies = Company::query()->with('platformPlan')->orderByRaw("platform_status = 'vendor' desc")->orderBy('name_en')->orderBy('id')
            ->paginate(PerPage::of())->withQueryString();
        $people = DB::table('company_user')->where('is_active', true)->selectRaw('company_id, count(*) as n')->groupBy('company_id')->pluck('n', 'company_id');
        $branches = Branch::query()->withoutGlobalScopes()->selectRaw('company_id, count(*) as n')->groupBy('company_id')->pluck('n', 'company_id');

        return $this->page('index', [
            'companies' => $companies,
            'people' => $people,
            'branches' => $branches,
            'requests' => PlatformRequest::query()->with('plan')->where('status', 'pending')->latest()->get(),
            // ⓘ গোনা আর মাসিক আয় গোটা টেবিলের — এই পাতার নয়
            'counts' => Company::query()->selectRaw('platform_status, count(*) as n')->groupBy('platform_status')->pluck('n', 'platform_status'),
            'monthly' => $this->monthly(),
        ]);
    }

    public function create(): View
    {
        $this->authorizePlatform('open');

        return $this->page('create', ['plans' => PlatformPlan::query()->where('is_active', true)->orderBy('sort')->get(), 'types' => PlatformDesk::BUSINESS_TYPES]);
    }

    public function store(Request $request, PlatformDesk $desk): RedirectResponse
    {
        $this->authorizePlatform('open');
        LoginMobile::prepare($request);

        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:160', 'regex:/[A-Za-z]/'],
            'business_type' => ['required', Rule::in(PlatformDesk::BUSINESS_TYPES)],
            'plan_id' => ['required', 'integer', Rule::exists('platform_plans', 'id')->where('is_active', true)],
            'start' => ['required', Rule::in(['trial', 'active'])],
            'admin_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:191', Rule::unique('users', 'email')],
            'mobile' => LoginMobile::rules(null),
        ], LoginMobile::messages() + ['business_name.regex' => __('platform.name_needs_latin')]);

        $opened = $desk->open(array_merge($data, ['plan_id' => (int) $data['plan_id']]), 'platform', $request->user());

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
            'discounts' => \App\Core\Platform\Models\PlatformDiscount::query()->with('creator')->where('company_id', $company->id)->latest('id')->get(),
            'bills' => \App\Core\Platform\Models\PlatformInvoice::query()->where('company_id', $company->id)->latest('period')->limit(24)->get(),
            'preview' => app(\App\Core\Platform\Billing\PlatformBilling::class)->preview($company, today()),
        ]);
    }

    public function status(Request $request, Company $company, PlatformDesk $desk): RedirectResponse
    {
        $this->authorizePlatform('lifecycle');

        $data = $request->validate([
            'to' => ['required', Rule::in(['active', 'suspended', 'closed'])],
            'reason' => ['required', 'string', 'max:500'],
        ]);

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
        ]);

        foreach (['max_users', 'max_branches'] as $field) {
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
