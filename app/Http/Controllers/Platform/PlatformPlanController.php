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
    public function index(): View
    {
        $this->authorizePlatform('view');

        return $this->page('plans', ['plans' => PlatformPlan::query()->orderBy('sort')->orderBy('id')->paginate(PerPage::of())->withQueryString()]);
    }

    public function update(Request $request, PlatformPlan $plan): RedirectResponse
    {
        $this->authorizePlatform('plans');

        $data = $request->validate([
            'monthly_price' => ['required', 'decimal:0,2', 'min:0', 'max:9999999'],
            'max_users' => ['required', 'integer', 'min:1', 'max:100000'],
            'max_branches' => ['required', 'integer', 'min:1', 'max:10000'],
            'storage_mb' => ['required', 'integer', 'min:100', 'max:10000000'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
            // ⭐ প্ল্যানের পূর্ণ ঘর (১৫ ডিসেম্বর ২০২৬)
            'yearly_price' => ['nullable', 'decimal:0,2', 'min:0', 'max:99999999'],
            'setup_fee' => ['required', 'decimal:0,2', 'min:0', 'max:9999999'],
            'extra_user_price' => ['required', 'decimal:0,2', 'min:0', 'max:999999'],
            'extra_branch_price' => ['required', 'decimal:0,2', 'min:0', 'max:999999'],
            'vat_percent' => ['required', 'decimal:0,2', 'min:0', 'max:100'],
            'is_active' => ['required', 'boolean'],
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
            'storage_mb' => ['required', 'integer', 'min:100', 'max:10000000'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
        ]);
        $plan = PlatformPlan::query()->create($data + ['sort' => (int) PlatformPlan::query()->max('sort') + 1, 'is_active' => true]);
        PlatformEvent::write($request->user(), null, 'plan', $plan->code, null, $plan->name_en.' '.$plan->monthly_price);

        return back()->with('saved', __('platform.plan_saved'));
    }
}
