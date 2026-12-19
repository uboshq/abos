<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformPlan;
use App\Core\Support\PerPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ প্ল্যান — সারি, কোডে নয়; মালিকের দাম (১৩ ডিসেম্বর ২০২৬) শুরুতে বসানো। দাম বদল খাতায় লেখা হয়।
 */
final class PlatformPlanController extends PlatformController
{
    public function index(Request $request): View
    {
        $this->authorizePlatform('view');

        // ⭐ এক-লাইনের বার (মালিক, ১৬ ডিসেম্বর ২০২৬: "নতুন প্ল্যান ক্রিয়েট … ফিল্টার বারের মধ্যেই")
        $term = self::term($request);
        [$query, $filters] = $this->listBar($request,
            fn () => PlatformPlan::query()->when($term, fn ($q, $t) => $q->where(fn ($w) => $w->where('code', 'like', "%{$t}%")
                ->orWhere('name_en', 'like', "%{$t}%")->orWhere('name_bn', 'like', "%{$t}%"))),
            [\App\Core\ListFilter\Columns::is('active', __('platform.plan_active'), 'is_active', ['1' => __('platform.plan_active'), '0' => __('platform.plan_hidden')])],
            ['code' => ['sort', 'asc'], 'amount_low' => ['monthly_price', 'asc'], 'amount_high' => ['monthly_price', 'desc'], 'newest' => ['id', 'desc']],
        );

        return $this->page('plans', [
            'filters' => $filters,
            'plans' => $query->paginate(PerPage::of())->withQueryString(),
            'choosable' => app(\App\Modules\SystemAdmin\Support\PlatformModules::class)->choosable(),
        ]);
    }

    public function update(Request $request, PlatformPlan $plan): RedirectResponse
    {
        $this->authorizePlatform('plans');

        $data = $request->validate([
            'monthly_price' => ['required', 'decimal:0,2', 'min:0', 'max:9999999'],
            'max_users' => ['required', 'integer', 'min:1', 'max:100000'],
            'max_branches' => ['required', 'integer', 'min:1', 'max:10000'],
            // ⭐ কোম্পানির সীমা (খালি = সীমা নেই) আর সীমায় কী হয় — CO, মালিকের OK ২০ ডিসেম্বর ২০২৬ ([[PlatformLimits]])
            'max_companies' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000'],
            'limit_mode' => ['sometimes', 'required', \Illuminate\Validation\Rule::in(\App\Core\Platform\PlatformLimits::MODES)],
            'storage_mb' => ['required', 'integer', 'min:100', 'max:10000000'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
            // ⭐ প্ল্যানের পূর্ণ ঘর (১৫ ডিসেম্বর ২০২৬) — না পাঠালে আগের মান থাকে (পুরনো ফর্ম/শুধু দাম বদল)
            'yearly_price' => ['nullable', 'decimal:0,2', 'min:0', 'max:99999999'],
            'setup_fee' => ['sometimes', 'required', 'decimal:0,2', 'min:0', 'max:9999999'],
            'extra_user_price' => ['sometimes', 'required', 'decimal:0,2', 'min:0', 'max:999999'],
            'extra_branch_price' => ['sometimes', 'required', 'decimal:0,2', 'min:0', 'max:999999'],
            'extra_company_price' => ['sometimes', 'required', 'decimal:0,2', 'min:0', 'max:999999'],
            'extra_storage_gb_price' => ['sometimes', 'required', 'decimal:0,2', 'min:0', 'max:999999'],
            'vat_percent' => ['sometimes', 'required', 'decimal:0,2', 'min:0', 'max:100'],
            'is_active' => ['sometimes', 'required', 'boolean'],
            'description_bn' => ['nullable', 'string', 'max:500'],
        ]);

        foreach ($data as $field => $value) {
            $before = (string) $plan->getAttribute($field);

            if ($before !== (string) $value && ! (is_numeric($before) && is_numeric((string) $value) && bccomp($before, (string) $value, 2) === 0)) {
                PlatformEvent::write($request->user(), null, 'plan', $plan->code.'.'.$field, $before, (string) $value);
            }
        }

        $plan->forceFill($data)->save();

        return back()->with('saved', __('platform.plan_saved'));
    }

    /** ⭐ প্ল্যানের সুবিধা — কোন মডিউল আছে; চাইলে এই প্ল্যানের সব কোম্পানিতে এখনই খাটানো (প্ল্যানে না থাকা মডিউল বন্ধ) */
    public function modules(Request $request, PlatformPlan $plan, \App\Modules\SystemAdmin\Support\PlatformModules $modules): RedirectResponse
    {
        $this->authorizePlatform('plans');
        $codes = array_column($modules->choosable(), 'code');
        $data = $request->validate(['modules' => ['array'], 'modules.*' => [\Illuminate\Validation\Rule::in($codes)], 'apply' => ['nullable', 'boolean']]);
        $want = array_values($data['modules'] ?? []);
        $value = count($want) === count($codes) ? null : $want;
        PlatformEvent::write($request->user(), null, 'plan', $plan->code.'.modules', implode(',', (array) $plan->modules), $value === null ? '*' : implode(',', $value));
        $plan->forceFill(['modules' => $value])->save();

        $n = 0;
        if ($request->boolean('apply')) {
            foreach (\App\Models\Company::query()->where('platform_plan_id', $plan->id)->whereNotIn('platform_status', ['vendor', 'closed'])->get() as $company) {
                $n += $modules->applyPlan($company, $value, $request->user(), $plan->code);
            }
        }

        return back()->with('saved', __('platform.plan_modules_saved', ['n' => $n]));
    }

    /** ⭐ নতুন প্ল্যান — নাম, কোড, দাম, সীমা (১৫ ডিসেম্বর ২০২৬); কোডে কোনো প্ল্যানের নাম নয়, সব সারি */
    public function store(Request $request): RedirectResponse
    {
        $this->authorizePlatform('plans');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'alpha_dash', 'unique:platform_plans,code'],
            'name_en' => ['required', 'string', 'max:80'],
            'name_bn' => ['nullable', 'string', 'max:80'],
            'monthly_price' => ['required', 'decimal:0,2', 'min:0', 'max:9999999'],
            'yearly_price' => ['nullable', 'decimal:0,2', 'min:0', 'max:99999999'],
            'max_users' => ['required', 'integer', 'min:1', 'max:100000'],
            'max_branches' => ['required', 'integer', 'min:1', 'max:10000'],
            'max_companies' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'limit_mode' => ['nullable', \Illuminate\Validation\Rule::in(\App\Core\Platform\PlatformLimits::MODES)],
            'storage_mb' => ['required', 'integer', 'min:100', 'max:10000000'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
        ]);
        // ⓘ না বললে দাম দেখে — মাসে ৩,০০০ বা কম থামে, বেশি বিলে (মালিকের শুরুর নিয়ম)
        $data['limit_mode'] ??= bccomp((string) $data['monthly_price'], '3000', 2) > 0 ? 'charge' : 'block';
        $plan = PlatformPlan::query()->create($data + ['sort' => (int) PlatformPlan::query()->max('sort') + 1, 'is_active' => true]);
        PlatformEvent::write($request->user(), null, 'plan', $plan->code, null, $plan->name_en.' '.$plan->monthly_price);

        return back()->with('saved', __('platform.plan_saved'));
    }
}
