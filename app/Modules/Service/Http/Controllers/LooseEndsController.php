<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ২১০–২১২ — টাকা আর মাল যেখানে আটকে, তিন তালিকা (একই পাতা, তিন ভাগ):
 *   ২১০ দাবি না করা ওয়ারেন্টি খরচ — ওয়ারেন্টির কাজে যন্ত্রাংশ খরচ হয়েছে ([[JobCard::$parts_issue_cost]]) অথচ ব্র্যান্ডের কাছে দাবি খোলা হয়নি;
 *   ২১১ জমছে রাখার খরচ — প্রস্তুত যন্ত্র নিতে আসেনি, রাখার খরচ জমছে ([[\App\Modules\Service\Services\StorageFee::forJob()]]), বিল হয়নি;
 *   ২১২ বিশেষ অর্ডারের যন্ত্রাংশ — কাজের জন্য খোলা ক্রয়ের চাহিদা (ফাঁক ৮৩): কত দিন, অর্ডার হয়েছে কি না, এসেছে কি না।
 *   ২১৩ বন্ধ কাজে আটকে থাকা মজুদ — কাজ শেষ বা বাতিল, অথচ তার নামে মাল ধরা ([[\App\Modules\Service\Services\JobParts::held()]]); এক চাপে ছাড়া;
 *   ২১৪ বন্ধ কাজের ধার যন্ত্র ফেরেনি — কাজ শেষ, ধার দেওয়া যন্ত্র আর জামানত এখনো বাইরে।
 *   ⓘ কেবল দেখা (২১৩-এর ছাড়া ছাড়া); হেডারের শাখা মানে; প্রতিটা ভাগ ২০০টা পর্যন্ত, নিচে মোট।
 */
final class LooseEndsController extends Controller implements HasMiddleware
{
    public const TAKE = 200;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        // ⓘ release works only on a CLOSED job, and JobCardPolicy::update() needs an open one — 'update' here made the button a
        //   certain 403 (rt22b). Letting held stock go is not an edit of the job: the bill key above plus the job in reach ('view').
        return [new Middleware('can:service.job.bill'), new Middleware('can:view,job', only: ['release'])];
    }

    public function __invoke(Request $request, \App\Modules\Service\Services\StorageFee $storage): View
    {
        $base = fn () => ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id');

        $unclaimed = $base()->whereIn('intake_kind', [JobCard::OWN_REPAIR, JobCard::OWN_RMA])->whereNull('claim_state')
            ->where('parts_issue_cost', '>', 0)->whereIn('status', [JobCard::READY, JobCard::DELIVERED])
            ->orderByDesc('parts_issued_at')->limit(self::TAKE)->get();

        $storageRows = $base()->where('status', JobCard::READY)->whereNotNull('storage_rate')->where('storage_rate', '>', 0)
            ->orderBy('stage_since')->limit(self::TAKE)->get()
            ->map(fn (JobCard $j) => ['job' => $j, ...$storage->forJob($j)])
            ->filter(fn (array $r) => bccomp((string) $r['amount'], '0', 4) > 0)->values();

        $orders = $base()->whereNotNull('special_order_id')->whereIn('status', JobCard::OPEN_STATES)->orderBy('stage_since')->limit(self::TAKE)->get();
        $papers = \App\Modules\Purchase\Models\PurchaseRequisition::query()->whereKey($orders->pluck('special_order_id')->filter()->all())
            ->get(['id', 'document_no', 'status', 'purchase_order_id', 'trx_date'])->keyBy('id');

        return view('service::loose-ends', [
            'menu' => $this->menu->forUser($request->user()),
            'unclaimed' => $unclaimed, 'storage' => $storageRows, 'orders' => $orders, 'papers' => $papers,
            'stuck' => self::stuckHolds(), 'loaners' => self::loanersOut(),
        ]);
    }

    /**
     * ⭐ ফাঁক ২১৩ — বন্ধ কাজের নামে এখনো ধরা মাল (কাজ ধরে, পণ্যের সংখ্যা)
     *
     * @return \Illuminate\Support\Collection<int, array{job: JobCard, lines: int, qty: string}>
     */
    public static function stuckHolds(): \Illuminate\Support\Collection
    {
        $held = \App\Modules\Inventory\Models\StockMovement::query()->withoutGlobalScopes()
            ->where('company_id', \App\Core\Support\CompanyContext::id())->where('source_type', \App\Modules\Service\Services\JobParts::SOURCE)
            ->groupBy('source_id', 'product_id')->selectRaw('source_id, product_id, COALESCE(SUM(reserved_change), 0) as still')
            ->havingRaw('COALESCE(SUM(reserved_change), 0) > 0')->get(); // ⓘ abos-64 — ছাঁকা SQL-এ, PHP-তে নয়
        if ($held->isEmpty()) {
            return collect();
        }
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereKey($held->pluck('source_id')->unique()->all())
            ->whereNotIn('status', JobCard::OPEN_STATES)->limit(self::TAKE)->get();

        return $jobs->map(function (JobCard $j) use ($held): array {
            $mine = $held->where('source_id', $j->id);

            return ['job' => $j, 'lines' => $mine->count(), 'qty' => (string) $mine->reduce(fn (string $s, $r) => bcadd($s, (string) $r->still, 4), '0')];
        })->values();
    }

    /**
     * ⭐ ফাঁক ২১৪ — কাজ বন্ধ, ধার যন্ত্র ফেরেনি
     *
     * @return \Illuminate\Support\Collection<int, \App\Modules\Service\Models\LoanerIssue>
     */
    public static function loanersOut(): \Illuminate\Support\Collection
    {
        $closed = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereNotIn('status', JobCard::OPEN_STATES)->select('id');

        return \App\Modules\Service\Models\LoanerIssue::query()->whereNull('returned_at')->whereIn('job_card_id', $closed)
            ->with(['job', 'loaner'])->orderBy('issued_at')->limit(self::TAKE)->get();
    }

    /** ⭐ ফাঁক ২১৩ — বন্ধ কাজের ধরা মাল ছাড়া (কাজ বন্ধ হলে তবেই) */
    public function release(JobCard $job, \App\Modules\Service\Services\JobParts $parts): \Illuminate\Http\RedirectResponse
    {
        abort_if($job->isOpen(), 422);
        $parts->release($job);

        return redirect()->route('service.loose_ends')->with('saved', __('service::message.stuck_released', ['no' => $job->document_no]));
    }
}
