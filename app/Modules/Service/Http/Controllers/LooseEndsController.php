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
 *   ⓘ কেবল দেখা; হেডারের শাখা মানে; প্রতিটা ভাগ ২০০টা পর্যন্ত, নিচে মোট।
 */
final class LooseEndsController extends Controller implements HasMiddleware
{
    public const TAKE = 200;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.job.bill')];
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
        ]);
    }
}
