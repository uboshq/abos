<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformPlan;
use App\Core\Platform\PlatformDesk;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ কোম্পানি এক পাতায় সম্পাদনা — পরিচয়, আইনি নম্বর, ঠিকানা, যোগাযোগ, প্ল্যান, বিলের ঠিকানা ও চক্র (Nexus পরিকল্পনা ১০.৩ #২৪; ১৫ ডিসেম্বর ২০২৬)।
 * ⓘ প্রতিটা বদলানো ঘর কাজের খাতায় আলাদা সারি, আগে → পরে ([[PlatformEvent]])। ⓘ কোড বদলায় না — সব কাগজের নম্বরে বসা।
 */
final class PlatformCompanyEditController extends PlatformController
{
    private const FIELDS = ['name_en', 'name_bn', 'legal_name', 'business_type', 'address_bn', 'address_en', 'district', 'phone', 'email',
        'bin', 'tin', 'trade_licence', 'billing_email', 'billing_phone', 'billing_cycle', 'platform_plan_id'];

    public function edit(Company $company): View
    {
        $this->authorizePlatform('shape');

        return $this->page('edit', [
            'company' => $company,
            'plans' => PlatformPlan::query()->orderBy('sort')->get(),
            'types' => PlatformDesk::BUSINESS_TYPES,
        ]);
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $this->authorizePlatform('shape');

        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:191'],
            'name_bn' => ['nullable', 'string', 'max:191'],
            'legal_name' => ['nullable', 'string', 'max:191'],
            'business_type' => ['nullable', Rule::in(PlatformDesk::BUSINESS_TYPES)],
            'address_bn' => ['nullable', 'string', 'max:500'],
            'address_en' => ['nullable', 'string', 'max:500'],
            'district' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:25'],
            'email' => ['nullable', 'email', 'max:191'],
            'bin' => ['nullable', 'string', 'max:32'],
            'tin' => ['nullable', 'string', 'max:32'],
            'trade_licence' => ['nullable', 'string', 'max:64'],
            'billing_email' => ['nullable', 'email', 'max:191'],
            'billing_phone' => ['nullable', 'string', 'max:25'],
            'billing_cycle' => ['required', Rule::in(['monthly', 'yearly'])],
            'platform_plan_id' => ['nullable', 'integer', 'exists:platform_plans,id'],
        ]);

        $changed = 0;
        foreach (self::FIELDS as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $before = (string) ($company->getAttribute($field) ?? '');
            $after = (string) ($data[$field] ?? '');
            if ($before !== $after) {
                $changed++;
                PlatformEvent::write($request->user(), $company->id, $field === 'platform_plan_id' ? 'plan' : 'company_edit', $field, $before, $after);
            }
        }
        $company->forceFill(array_intersect_key($data, array_flip(self::FIELDS)))->save();

        return redirect()->route('platform.company.show', $company)->with('saved', __('platform.edit.saved', ['n' => $changed]));
    }
}
