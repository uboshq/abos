<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformDiscount;
use App\Core\Platform\Models\PlatformEvent;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** ⭐ বিশেষ ছাড় — কোম্পানি ধরে, মেয়াদসহ; তোলা যায়, মোছা যায় না (মালিক, ১৫ ডিসেম্বর ২০২৬) */
final class PlatformDiscountController extends PlatformController
{
    public function store(Request $request, Company $company): RedirectResponse
    {
        $this->authorizePlatform('plans');

        $data = $request->validate([
            'kind' => ['required', Rule::in([PlatformDiscount::PERCENT, PlatformDiscount::AMOUNT])],
            'value' => ['required', 'decimal:0,2', 'gt:0', $request->input('kind') === PlatformDiscount::PERCENT ? 'max:100' : 'max:9999999'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $d = PlatformDiscount::query()->create($data + ['company_id' => $company->id, 'created_by' => $request->user()->id]);
        PlatformEvent::write($request->user(), $company->id, 'discount', $d->kind, null,
            $d->value.($d->kind === PlatformDiscount::PERCENT ? '%' : ' BDT').' '.$d->starts_on->format('Y-m-d').' → '.($d->ends_on?->format('Y-m-d') ?? '∞'), $d->reason);

        return redirect(route('platform.company.show', $company).'#discounts')->with('saved', __('platform.discount.saved'));
    }

    public function revoke(Request $request, PlatformDiscount $discount): RedirectResponse
    {
        $this->authorizePlatform('plans');

        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        abort_if($discount->revoked_at !== null, 422);
        $discount->forceFill(['revoked_at' => now(), 'revoked_by' => $request->user()->id, 'revoke_reason' => $data['reason']])->save();
        PlatformEvent::write($request->user(), $discount->company_id, 'discount_revoked', $discount->kind, (string) $discount->value, null, $data['reason']);

        return redirect(route('platform.company.show', $discount->company_id).'#discounts')->with('saved', __('platform.discount.revoked'));
    }
}
