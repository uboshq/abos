<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\ViewedBranch;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use Illuminate\Support\Carbon;

/**
 * ⭐ সার্ভিসের ফাঁক ৮৯ (১৯ ডিসেম্বর ২০২৬) — সার্ভিস কাউন্টারের দিনশেষ (RepairDesk "end of day"), শুধু পড়া।
 *
 * - সেদিন কত কাজ জমা হলো (`received_at`) আর কত গ্রাহককে ফেরত গেল (`delivered_at`)।
 * - টাকা: সেদিনের নিশ্চিত রসিদ (`vouchers`, RECEIPT), যেগুলো কোনো কাজের বিলের বিপরীতে (`against` = বিক্রয় বিল = কাজের `sales_invoice_id`)
 *   — মাধ্যম (`instrument`, পেমেন্ট মেথডের কোড) ধরে, আর কাজের টেকনিশিয়ান ধরে।
 * ⓘ হেডারের শাখা মানে: কাজ কাজের শাখায়, রসিদ রসিদের শাখায় ([[ViewedBranch]])।
 * ⓘ পরে আলাদা আদায়ের ভাউচারে (বাকি পরিশোধ, বিল ধরে বণ্টন) আসা টাকা এখানে নয় — সেটা খাতার আদায়ের রিপোর্টে।
 */
final class DayEnd
{
    /**
     * @return array{
     *   day: Carbon, received: int, delivered: int, total: string, receipts: int,
     *   methods: list<array{code: string, name: string, amount: string, count: int}>,
     *   technicians: list<array{name: string, jobs: int, amount: string}>
     * }
     */
    public function for(Carbon $day): array
    {
        $from = $day->copy()->startOfDay();
        $to = $day->copy()->endOfDay();

        $jobs = fn () => ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id');
        $received = $jobs()->whereBetween('received_at', [$from, $to])->count();
        $delivered = $jobs()->where('status', JobCard::DELIVERED)->whereBetween('delivered_at', [$from, $to])->count();

        $rows = ViewedBranch::narrow(Voucher::query(), 'vouchers.branch_id')
            ->join('svc_job_cards', 'svc_job_cards.sales_invoice_id', '=', 'vouchers.against_id')
            ->where('vouchers.type', Voucher::RECEIPT)
            ->whereIn('vouchers.status', DocumentStatus::POSTED)
            ->where('vouchers.against_type', SalesInvoice::drillSourceType())
            ->whereDate('vouchers.trx_date', $from->toDateString())
            ->where('svc_job_cards.company_id', CompanyContext::id())
            ->get(['vouchers.id', 'vouchers.amount', 'vouchers.instrument', 'svc_job_cards.id as job_id', 'svc_job_cards.technician_id']);

        $names = PaymentMethod::query()->whereIn('code', $rows->pluck('instrument')->filter()->unique()->all())->get()
            ->mapWithKeys(fn (PaymentMethod $m) => [(string) $m->code => app()->getLocale() === 'bn' && filled($m->name_bn) ? (string) $m->name_bn : (string) $m->name_en]);

        $methods = $rows->groupBy(fn ($r) => (string) ($r->instrument ?? ''))->map(fn ($g, string $code) => [
            'code' => $code,
            'name' => $code === '' ? __('service::field.eod_other') : ($names[$code] ?? ($code === 'cash' ? __('service::field.eod_cash') : $code)),
            'amount' => $g->reduce(fn (string $s, $r) => bcadd($s, (string) $r->amount, 4), '0'),
            'count' => $g->count(),
        ])->sort(fn ($a, $b) => bccomp((string) $b['amount'], (string) $a['amount'], 4))->values()->all();

        $techNames = Technician::acrossBranches()->with('user')->whereIn('id', $rows->pluck('technician_id')->filter()->unique()->all())->get()
            ->mapWithKeys(fn (Technician $t) => [(int) $t->id => $t->name()]);

        $technicians = $rows->groupBy(fn ($r) => (int) ($r->technician_id ?? 0))->map(fn ($g, int $id) => [
            'name' => $id === 0 ? __('service::field.eod_no_technician') : ($techNames[$id] ?? '#'.$id),
            'jobs' => $g->pluck('job_id')->unique()->count(),
            'amount' => $g->reduce(fn (string $s, $r) => bcadd($s, (string) $r->amount, 4), '0'),
        ])->sort(fn ($a, $b) => bccomp((string) $b['amount'], (string) $a['amount'], 4))->values()->all();

        return [
            'day' => $from,
            'received' => $received,
            'delivered' => $delivered,
            'total' => $rows->reduce(fn (string $s, $r) => bcadd($s, (string) $r->amount, 4), '0'),
            'receipts' => $rows->pluck('id')->unique()->count(),
            'methods' => $methods,
            'technicians' => $technicians,
        ];
    }
}
