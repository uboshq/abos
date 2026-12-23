<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\ListFilter\Columns;
use App\Core\Platform\Models\PlatformCoupon;
use App\Core\Platform\Models\PlatformDiscount;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** ⭐ কুপন — বানানো, বন্ধ/চালু, কোম্পানিতে বসানো (কুপন = মেয়াদি PlatformDiscount); পরিকল্পনা ধাপ C */
final class PlatformCouponController extends PlatformController
{
    public function index(Request $request): View
    {
        $this->authorizePlatform('view');
        // ⭐ এক-লাইনের বার (১৬ ডিসেম্বর ২০২৬)
        $term = self::term($request);
        [$query, $filters] = $this->listBar($request,
            fn () => PlatformCoupon::query()->when($term, fn ($q, $t) => $q->where(fn ($w) => $w->where('code', 'like', "%{$t}%")->orWhere('note', 'like', "%{$t}%"))),
            [
                Columns::is('active', __('platform.coupon.state'), 'is_active', ['1' => __('platform.coupon.start'), '0' => __('platform.coupon.stop')]),
                Columns::is('kind', __('platform.discount.kind'), 'kind', [PlatformDiscount::PERCENT => __('platform.discount.percent'), PlatformDiscount::AMOUNT => __('platform.discount.amount')]),
            ],
            ['newest' => ['id', 'desc'], 'oldest' => ['id', 'asc'], 'code' => ['code', 'asc'], 'amount_high' => ['value', 'desc']],
        );

        return $this->page('coupons', ['coupons' => $query->paginate(PerPage::of())->withQueryString(), 'filters' => $filters]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizePlatform('plans');
        $request->merge(['code' => mb_strtoupper(trim(PhoneInput::posted($request, 'code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'alpha_dash', 'unique:platform_coupons,code'],
            'kind' => ['required', Rule::in([PlatformDiscount::PERCENT, PlatformDiscount::AMOUNT])],
            'value' => ['required', 'decimal:0,2', 'gt:0', $request->input('kind') === PlatformDiscount::PERCENT ? 'max:100' : 'max:9999999'],
            'months' => ['required', 'integer', 'min:1', 'max:36'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:today'],
            'note' => ['nullable', 'string', 'max:191'],
        ]);
        $c = PlatformCoupon::query()->create($data + ['created_by' => $request->user()->id]);
        PlatformEvent::write($request->user(), null, 'coupon', $c->code, null, $c->kind.' '.$c->value.' × '.$c->months);

        return back()->with('saved', __('platform.coupon.saved'));
    }

    public function toggle(Request $request, PlatformCoupon $coupon): RedirectResponse
    {
        $this->authorizePlatform('plans');
        $coupon->forceFill(['is_active' => ! $coupon->is_active])->save();
        PlatformEvent::write($request->user(), null, 'coupon', $coupon->code, $coupon->is_active ? 'off' : 'on', $coupon->is_active ? 'on' : 'off');

        return back();
    }

    /** ⓘ কোম্পানির পাতা থেকে কুপন বসানো — আজ থেকে N মাসের ছাড় */
    public function apply(Request $request, Company $company): RedirectResponse
    {
        $this->authorizePlatform('plans');
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);

        DB::transaction(function () use ($data, $company, $request): void {
            $coupon = PlatformCoupon::query()->where('code', mb_strtoupper(trim($data['code'])))->lockForUpdate()->first();
            if (! $coupon || ! $coupon->usable()) {
                throw ValidationException::withMessages(['code' => __('platform.coupon.bad')]);
            }
            PlatformDiscount::query()->create([
                'company_id' => $company->id, 'kind' => $coupon->kind, 'value' => $coupon->value,
                'starts_on' => today(), 'ends_on' => today()->addMonthsNoOverflow($coupon->months)->subDay(),
                'reason' => __('platform.coupon.reason', ['code' => $coupon->code]), 'created_by' => $request->user()->id,
            ]);
            $coupon->increment('used');
            PlatformEvent::write($request->user(), $company->id, 'discount', 'coupon', null, $coupon->code.' '.$coupon->kind.' '.$coupon->value.' × '.$coupon->months);
        });

        return redirect()->to(route('platform.company.show', $company).'#discounts')->with('saved', __('platform.discount.saved'));
    }
}
