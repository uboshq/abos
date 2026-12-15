<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformInvoice;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * ⭐ প্ল্যাটফর্মের রিপোর্ট — মাসে আয় (বিল/পাওয়া), নতুন ও বন্ধ কোম্পানি, আর প্রতিটা কোম্পানির স্বাস্থ্য-স্কোর
 * (পরিকল্পনা ধাপ D, ১৫ ডিসেম্বর ২০২৬)। ⓘ স্কোর ১০০-এ: শেষ লগইন কত টাটকা (৪০) + ৩০ দিনে কতজন ঢুকেছে (৩০) + বিল সময়মতো (৩০)।
 * ⛔ কোনো কোম্পানির ব্যবসার তথ্য নয় — কেবল লগইন আর প্ল্যাটফর্মের বিল।
 */
final class PlatformReportController extends PlatformController
{
    public function __invoke(Request $request): View
    {
        $this->authorizePlatform('view');
        // ⭐ রিপোর্টের এক-লাইনের বার (মালিক, ১৬ ডিসেম্বর ২০২৬: "রিপোর্টে তো ফিল্টার বার ম্যান্ডেটরি") — সময়কাল, প্ল্যান, অবস্থা, স্বাস্থ্য, খোঁজা
        $span = (int) (collect((array) $request->query('period'))->map(fn ($v) => (int) $v)->filter(fn ($v) => in_array($v, [3, 6, 12, 24], true))->max() ?: 12);
        $bands = collect((array) $request->query('band'))->intersect(['risk', 'mid', 'good'])->values()->all();
        $term = self::term($request);
        $same = fn ($q) => $q;
        [$query, $filters] = $this->listBar($request,
            fn () => Company::query()->with('platformPlan')->whereIn('platform_status', ['trial', 'active', 'suspended'])
                ->when($term, fn ($q, $t) => $q->where(fn ($w) => $w->where('name_en', 'like', "%{$t}%")->orWhere('name_bn', 'like', "%{$t}%"))),
            [
                $this->choice('period', __('platform.rep.period'), collect([3, 6, 12, 24])->mapWithKeys(fn ($n) => [$n => [__('platform.rep.months_n', ['n' => $n]), $same]])->all(), 'blue'),
                \App\Core\ListFilter\Columns::is('plan', __('platform.col_plan'), 'platform_plan_id', \App\Core\Platform\Models\PlatformPlan::query()->orderBy('sort')->get()->mapWithKeys(fn ($p) => [(string) $p->id => $p->name()])->all()),
                \App\Core\ListFilter\Columns::is('status', __('platform.bill.status'), 'platform_status', collect(['trial', 'active', 'suspended'])->mapWithKeys(fn ($k) => [$k => __('platform.status.'.$k)])->all()),
                $this->choice('band', __('platform.rep.score'), [
                    'risk' => [__('platform.rep.band_risk'), $same], 'mid' => [__('platform.rep.band_mid'), $same], 'good' => [__('platform.rep.band_good'), $same],
                ], 'red'),
            ],
            ['name_az' => ['name_en', 'asc'], 'name_za' => ['name_en', 'desc'], 'newest' => ['id', 'desc']],
        );

        $from = today()->subMonths($span - 1)->startOfMonth();
        $months = [];
        for ($d = $from->copy(); $d->lte(today()); $d->addMonth()) {
            $months[$d->format('Y-m')] = ['billed' => '0', 'paid' => '0', 'opened' => 0, 'closed' => 0];
        }
        foreach (PlatformInvoice::query()->where('status', '!=', PlatformInvoice::VOID)->where('period', '>=', $from->format('Y-m'))->get(['period', 'total', 'paid']) as $i) {
            if (isset($months[$i->period])) {
                $months[$i->period]['billed'] = bcadd($months[$i->period]['billed'], (string) $i->total, 2);
                $months[$i->period]['paid'] = bcadd($months[$i->period]['paid'], (string) $i->paid, 2);
            }
        }
        foreach (Company::query()->where('created_at', '>=', $from)->get(['created_at']) as $c) {
            $k = $c->created_at->format('Y-m');
            isset($months[$k]) && $months[$k]['opened']++;
        }
        foreach (Company::query()->where('platform_status', 'closed')->where('status_changed_at', '>=', $from)->get(['status_changed_at']) as $c) {
            $k = \Illuminate\Support\Carbon::parse($c->status_changed_at)->format('Y-m');
            isset($months[$k]) && $months[$k]['closed']++;
        }

        $companies = $query->get();
        $ids = $companies->pluck('id');
        $members = DB::table('company_user')->whereIn('company_id', $ids)->where('is_active', true)->selectRaw('company_id, count(*) as n')->groupBy('company_id')->pluck('n', 'company_id');
        $active30 = DB::table('company_user as cu')->join('login_history as la', 'la.user_id', '=', 'cu.user_id')
            ->whereIn('cu.company_id', $ids)->where('la.succeeded', true)->where('la.created_at', '>=', now()->subDays(30))
            ->selectRaw('cu.company_id, count(distinct la.user_id) as n')->groupBy('cu.company_id')->pluck('n', 'company_id');
        $lastLogin = DB::table('company_user as cu')->join('login_history as la', 'la.user_id', '=', 'cu.user_id')
            ->whereIn('cu.company_id', $ids)->where('la.succeeded', true)
            ->selectRaw('cu.company_id, max(la.created_at) as t')->groupBy('cu.company_id')->pluck('t', 'company_id');
        $late = PlatformInvoice::query()->whereIn('company_id', $ids)->whereIn('status', [PlatformInvoice::OPEN, PlatformInvoice::PARTLY])
            ->whereDate('due_on', '<', today())->selectRaw('company_id, count(*) as n')->groupBy('company_id')->pluck('n', 'company_id');

        $health = $companies->map(function (Company $c) use ($members, $active30, $lastLogin, $late) {
            $last = isset($lastLogin[$c->id]) ? \Illuminate\Support\Carbon::parse($lastLogin[$c->id]) : null;
            $days = $last ? (int) $last->diffInDays(now()) : null;
            $recency = $days === null ? 0 : ($days <= 1 ? 40 : ($days <= 7 ? 30 : ($days <= 30 ? 15 : 0)));
            $m = max(1, (int) ($members[$c->id] ?? 0));
            $usage = (int) round(30 * min(1, ((int) ($active30[$c->id] ?? 0)) / $m));
            $pay = ((int) ($late[$c->id] ?? 0)) === 0 ? 30 : 0;

            return ['company' => $c, 'score' => $recency + $usage + $pay, 'last' => $last, 'active' => (int) ($active30[$c->id] ?? 0), 'members' => (int) ($members[$c->id] ?? 0), 'late' => (int) ($late[$c->id] ?? 0)];
        })->filter(fn ($h) => $bands === [] || in_array($h['score'] < 40 ? 'risk' : ($h['score'] < 70 ? 'mid' : 'good'), $bands, true));
        $health = ($request->query('sort') ? $health : $health->sortBy('score'))->values();

        return $this->page('reports', ['months' => $months, 'health' => $health, 'filters' => $filters]);
    }
}
