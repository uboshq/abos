<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobBilling;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ২০২ — কাজ শেষ কিন্তু বিল হয়নি (ServiceTitan-এর "completed, not invoiced"): টাকার কাজ (নিজের খরচ বা বাইরের),
 *   ভালোবাসার ছাড় নয়, বিল নেই — QC-তে বা প্রস্তুত, আর হাতে দেওয়া হয়েছে অথচ বিল নেই (এমন হওয়ার কথা নয় — লাল)।
 *   ⓘ পাওনা = কাজের বিলের হিসাব ([[JobBilling::total()]]), শূন্য হলে বাদ। কেবল দেখা — খাতায় কিছু লেখে না। হেডারের শাখা মানে।
 */
final class UnbilledController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.job.bill')];
    }

    public function __invoke(Request $request, JobBilling $billing): View
    {
        $query = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')
            ->whereIn('intake_kind', [JobCard::OWN_PAID, JobCard::OUTSIDE])->whereNull('goodwill_at')->whereNull('sales_invoice_id')
            ->whereIn('status', [JobCard::QC, JobCard::READY, JobCard::DELIVERED])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [JobCard::DELIVERED])->orderBy('stage_since')
            ->tap(Standard::on(dates: 'created_at', picks: ['status' => [__('core.list_filter.status'), 'status', 'service::field.state_is.']], branch: 'branch_id', of: ['customer_id', 'technician_id'], by: 'created_by'));
        $jobs = $query->paginate(\App\Core\Support\PerPage::of())->withQueryString();
        $amounts = [];
        foreach ($jobs as $job) {
            $amounts[$job->id] = $billing->total($job);
        }
        $page = array_reduce($amounts, fn (string $s, string $a) => bcadd($s, $a, 4), '0');

        return view('service::unbilled', ['menu' => $this->menu->forUser($request->user()), 'jobs' => $jobs, 'amounts' => $amounts, 'pageTotal' => $page]);
    }
}
