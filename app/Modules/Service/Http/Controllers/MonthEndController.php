<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\DocumentStatus;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Services\CashOnHand;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\PartReturn;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\CostBooking;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ২১৫ — মাস শেষের মেলানোর তালিকা (NetSuite/Dynamics-এর "close checklist"): সপ্তম তালিকার সব মেলানো এক পাতায় —
 *   প্রতিটার বাকি কত, শূন্য হলে সবুজ, না হলে লাল আর সেই পাতার লিংক। খাতা বন্ধের আগে হিসাবরক্ষক এখান থেকে শুরু করেন।
 *   ⓘ কেবল দেখা; হেডারের শাখা মানে (খাতের মিল পুরো কোম্পানির, [[BooksMatchController]])।
 */
final class MonthEndController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.books.view')];
    }

    public function __invoke(Request $request, CashOnHand $ledger): View
    {
        return view('service::month-end', ['menu' => $this->menu->forUser($request->user()), 'items' => self::items($ledger)]);
    }

    /** @return list<array{key: string, count: int, amount: ?string, route: string}> */
    public static function items(CashOnHand $ledger): array
    {
        $claims = RmaController::booksMatch();
        // ⓘ বাকি = খাতায় নেই, বা ভাউচারের অঙ্ক সার্ভিসের সাথে মেলে না (abos-64)
        $sublets = CostBookingController::sublets()->get()->filter(fn ($r) => in_array(CostBooking::state($r->voucher, (string) $r->cost), ['unbooked', 'mismatch'], true));
        $payouts = CostBookingController::payouts()->get()->filter(fn ($r) => in_array(CostBooking::state($r->voucher, (string) $r->amount), ['unbooked', 'mismatch'], true));
        $unbilled = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereIn('intake_kind', [JobCard::OWN_PAID, JobCard::OUTSIDE])
            ->whereNull('goodwill_at')->whereNull('sales_invoice_id')->whereIn('status', [JobCard::QC, JobCard::READY, JobCard::DELIVERED])->count();
        $deposits = BooksMatchController::deposits($ledger);
        $packages = BooksMatchController::packages($ledger);
        $returns = ViewedBranch::narrow(PartReturn::query(), 'svc_part_returns.branch_id')->with('purchaseReturn')->get()
            ->filter(fn (PartReturn $r) => in_array($r->settlement(), ['not_sent', 'awaiting_replacement'], true))->count();
        $vans = Technician::query()->inViewedBranch()->whereNotNull('van_warehouse_id')->pluck('van_warehouse_id')->all();
        $vanDrafts = $vans === [] ? 0 : StockCount::query()->whereIn('warehouse_id', $vans)->where('status', DocumentStatus::DRAFT)->count();
        $sum = fn ($rows, \Closure $f) => (string) $rows->reduce(fn (string $s, $r) => bcadd($s, (string) $f($r), 4), '0');

        return [
            ['key' => 'claims', 'count' => (int) $claims['unbooked_jobs'] + (int) $claims['mismatch_jobs'], 'amount' => $claims['unbooked'], 'route' => 'service.claim.index'],
            ['key' => 'sublets', 'count' => $sublets->count(), 'amount' => $sum($sublets, fn ($r) => $r->cost), 'route' => 'service.costs'],
            ['key' => 'payouts', 'count' => $payouts->count(), 'amount' => $sum($payouts, fn ($r) => $r->amount), 'route' => 'service.costs'],
            ['key' => 'unbilled', 'count' => $unbilled, 'amount' => null, 'route' => 'service.unbilled'],
            ['key' => 'deposits', 'count' => bccomp($deposits['gap'], '0', 4) === 0 ? 0 : 1, 'amount' => $deposits['gap'], 'route' => 'service.books'],
            ['key' => 'packages', 'count' => bccomp($packages['gap'], '0', 4) === 0 ? 0 : 1, 'amount' => $packages['gap'], 'route' => 'service.books'],
            ['key' => 'returns', 'count' => $returns, 'amount' => null, 'route' => 'service.part_returns'],
            ['key' => 'stuck', 'count' => LooseEndsController::stuckHolds()->count(), 'amount' => null, 'route' => 'service.loose_ends'],
            ['key' => 'loaners', 'count' => LooseEndsController::loanersOut()->count(), 'amount' => null, 'route' => 'service.loose_ends'],
            ['key' => 'van_counts', 'count' => $vanDrafts, 'amount' => null, 'route' => 'inventory.count.index'],
        ];
    }
}
