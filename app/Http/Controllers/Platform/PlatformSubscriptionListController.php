<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformDiscount;
use App\Core\Platform\Models\PlatformInvoice;
use App\Core\Support\PerPage;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ সাবস্ক্রিপশন তালিকা — কে কোন প্ল্যানে, কোন চক্রে, কত দিচ্ছে, ছাড়, শেষ বিল, বকেয়া, ট্রায়াল/মেয়াদ (১৫ ডিসেম্বর ২০২৬, ধাপ A)।
 * ⓘ MRR = মাসিক দাম যোগফল (বাৎসরিক ÷ ১২) — চালু কোম্পানির।
 */
final class PlatformSubscriptionListController extends PlatformController
{
    public function index(Request $request): View
    {
        $this->authorizePlatform('view');

        $q = Company::query()->with('platformPlan')->whereNotIn('platform_status', ['vendor', 'closed'])->orderBy('name_en');
        if ($plan = (int) $request->query('plan', 0)) {
            $q->where('platform_plan_id', $plan);
        }
        if ($cycle = (string) $request->query('cycle', '')) {
            $q->where('billing_cycle', $cycle);
        }
        $companies = $q->paginate(PerPage::of())->withQueryString();
        $ids = $companies->pluck('id');

        $lastBill = PlatformInvoice::query()->whereIn('company_id', $ids)->where('status', '!=', PlatformInvoice::VOID)
            ->orderBy('period')->get()->keyBy('company_id');
        $due = PlatformInvoice::query()->whereIn('company_id', $ids)->whereIn('status', [PlatformInvoice::OPEN, PlatformInvoice::PARTLY])
            ->selectRaw('company_id, SUM(total - paid) as d')->groupBy('company_id')->pluck('d', 'company_id');
        $discounts = PlatformDiscount::query()->whereIn('company_id', $ids)->whereNull('revoked_at')->get()
            ->filter(fn (PlatformDiscount $d) => $d->activeOn(today()))->groupBy('company_id');

        $mrr = '0';
        foreach (Company::query()->with('platformPlan')->where('platform_status', 'active')->get() as $c) {
            $own = $c->monthly_price ?? $c->platformPlan?->monthly_price ?? '0';
            if (($c->billing_cycle ?? 'monthly') === 'yearly' && $c->platformPlan?->yearly_price !== null && $c->monthly_price === null) {
                $own = bcdiv((string) $c->platformPlan->yearly_price, '12', 2);
            }
            $mrr = bcadd($mrr, (string) $own, 2);
        }

        return $this->page('subscriptions', compact('companies', 'lastBill', 'due', 'discounts', 'mrr'));
    }
}
