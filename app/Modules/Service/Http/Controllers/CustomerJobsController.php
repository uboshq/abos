<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\Money;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Core\Support\DocumentStatus;
use App\Modules\Service\Models\JobCard;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১৬৯ — এক গ্রাহকের (ফোন ধরে) সব কাজ এক পাতায়: কতবার এলেন, কতগুলো হাতে গেল, ফেরত কাজ, গড় তারা, পরিশোধিত বিল।
 *   ⓘ দেখা শাখার কাজই (ViewedBranch) — শাখার দেয়াল ভাঙে না; ফোন না মিললে খালি তালিকা।
 */
final class CustomerJobsController extends Controller implements HasMiddleware
{
    use \App\Core\Concerns\GrandTotals;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.job.view')];
    }

    public function index(Request $request): View
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);
        $phone = trim($data['phone']);
        $base = fn () => ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->where('customer_phone', $phone);

        $all = $base()->with('invoice')->get(['id', 'status', 'rework_of_id', 'csat_score', 'sales_invoice_id', 'customer_name']);
        $paid = $all->reduce(fn (string $s, JobCard $j) => $j->invoice !== null && in_array($j->invoice->status, DocumentStatus::POSTED, true)
            ? bcadd($s, (string) $j->invoice->total, 4) : $s, '0');
        $rated = $all->whereNotNull('csat_score');

        return view('service::job.customer', [
            'menu' => $this->menu->forUser($request->user()),
            'phone' => $phone,
            'name' => $all->last()?->customer_name,
            'rows' => $base()->with(['invoice', 'technician.user'])->orderByDesc('id')->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
            // ⓘ sv24a — বিলের ঘরের সব পাতার মোট; বিল কাজের সারিতে নেই, তাই বিলের টেবিল থেকে ([[GrandTotals]])
            'grand' => $this->grandTotals($base(), ['bill' => '(SELECT i.total FROM sal_invoices i WHERE i.id = t.sales_invoice_id)']),
            'totals' => [
                ['label' => __('service::field.cust_jobs'), 'value' => (string) $all->count()],
                ['label' => __('service::field.cust_delivered'), 'value' => (string) $all->where('status', JobCard::DELIVERED)->count(), 'tone' => 'ok'],
                ['label' => __('service::field.cust_comebacks'), 'value' => (string) $all->whereNotNull('rework_of_id')->count(), 'tone' => 'bad'],
                ['label' => __('service::field.csat_avg'), 'value' => $rated->isEmpty() ? '—' : (string) round($rated->avg('csat_score'), 1)],
                ['label' => __('service::field.cust_paid'), 'value' => '৳'.Money::format($paid), 'tone' => 'ok'],
            ],
        ]);
    }
}
