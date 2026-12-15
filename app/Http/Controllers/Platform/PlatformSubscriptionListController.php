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

        // ⭐ এক-লাইনের বার (১৬ ডিসেম্বর ২০২৬)
        $term = self::term($request);
        [$q, $filters] = $this->listBar($request,
            fn () => Company::query()->with('platformPlan')->whereNotIn('platform_status', ['vendor', 'closed'])
                ->when($term, fn ($q, $t) => $q->where(fn ($w) => $w->where('name_en', 'like', "%{$t}%")->orWhere('name_bn', 'like', "%{$t}%")->orWhere('code', 'like', "%{$t}%"))),
            [
                \App\Core\ListFilter\Columns::is('status', __('platform.col_status'), 'platform_status',
                    collect(['trial', 'active', 'suspended'])->mapWithKeys(fn ($s) => [$s => __('platform.status.'.$s)])->all()),
                \App\Core\ListFilter\Columns::is('plan', __('platform.col_plan'), 'platform_plan_id',
                    \App\Core\Platform\Models\PlatformPlan::query()->orderBy('sort')->get()->mapWithKeys(fn ($p) => [(string) $p->id => $p->name()])->all()),
                $this->choice('cycle', __('platform.edit.billing_cycle'), [
                    'monthly' => [__('platform.edit.monthly'), fn ($q) => $q->where(fn ($w) => $w->whereNull('billing_cycle')->orWhere('billing_cycle', 'monthly'))],
                    'yearly' => [__('platform.edit.yearly'), fn ($q) => $q->where('billing_cycle', 'yearly')],
                ]),
            ],
            ['name_az' => ['name_en', 'asc'], 'name_za' => ['name_en', 'desc'], 'newest' => ['id', 'desc']],
        );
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

        // ⭐ ছাঁকনির সব কোম্পানির মোট — মাসিক দাম আর বাকি ([[AMoneyListEndsInATotalTest]])
        $all = (clone $q)->reorder()->with('platformPlan')->get(['id', 'monthly_price', 'platform_plan_id']);
        $grand = [
            'price' => $all->reduce(fn (string $sum, $c) => bcadd($sum, (string) ($c->monthly_price ?? $c->platformPlan?->monthly_price ?? '0'), 2), '0'),
            'due' => (string) (PlatformInvoice::query()->whereIn('company_id', $all->pluck('id'))->whereIn('status', [PlatformInvoice::OPEN, PlatformInvoice::PARTLY])
                ->selectRaw('COALESCE(SUM(total - paid),0) as d')->value('d') ?? '0'),
        ];

        return $this->page('subscriptions', compact('companies', 'filters', 'lastBill', 'due', 'discounts', 'mrr', 'grand'));
    }
}
