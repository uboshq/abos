<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Reports;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Models\LedgerEntry;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\PrepaidSale;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Tip;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটি — মালিকের দিন-শেষ (CO ১৯ ডিসেম্বর ২০২৬), এক শাখার এক দিন, এক পর্দায়:
 *   আজকের বিল (সেবা, পণ্য), আগাম থেকে ব্যবহার, টিপ, আগাম বিক্রি, খরচ; কমিশনের দায় (কর্মী ধরে, এখনো না দেওয়া);
 *   নগদ ড্রয়ার (টিল ধরে শুরু, আজ এল, আজ গেল, শেষ); আসেননি আর বাতিল; কাল কতটা বুকিং।
 * ⓘ বিলের সংখ্যা রিপোর্টের একই উৎস ([[BeautyReports::overview()]]) — দুই পাতা কখনো আলাদা কথা বলে না।
 * ⓘ সব কাঁচা প্রশ্নে company_id; শাখা নাগালের ভেতরে কি না, ডাকা পর্দা দেখে।
 */
final class BeautyDayEnd
{
    public function __construct(private readonly BeautyReports $reports) {}

    /** @return array<string, mixed> */
    public function for(int $branchId, CarbonImmutable $day): array
    {
        $from = $day->startOfDay();
        $to = $day->endOfDay();
        $company = (int) CompanyContext::id();
        // ⓘ created_at অ্যাপের ঘড়িতে লেখা — শাখার দিনের সীমা সেই ঘড়িতে বদলে তবে তুলনা (Tab2-এর review, CO ১৯ ডিসেম্বর ২০২৬)
        $appTz = (string) config('app.timezone');
        $fromApp = $from->setTimezone($appTz);
        $toApp = $to->setTimezone($appTz);

        $o = $this->reports->overview($from, $to, [$branchId]);

        // ⓘ টিপের দিন = তার ভাউচারের তারিখ (posted_on, abos-64) — ধরে রাখা বিল পরের দিন নিশ্চিত হলে টিপ সেই দিনের হিসাবে
        $tips = Tip::acrossBranches()->where('branch_id', $branchId)->where('posted_on', $day->toDateString())
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(amount), 0) AS total, COALESCE(SUM(CASE WHEN professional_id IS NULL THEN amount ELSE 0 END), 0) AS pooled')->first();

        $prepaid = PrepaidSale::acrossBranches()->where('branch_id', $branchId)->whereBetween('created_at', [$fromApp, $toApp])
            ->groupBy('kind')->orderBy('kind')
            ->selectRaw('kind, COUNT(*) AS n, COALESCE(SUM(net), 0) AS net, COALESCE(SUM(vat), 0) AS vat, COALESCE(SUM(total), 0) AS total')->get();

        $expenses = Voucher::acrossBranches()->posted()->where('type', Voucher::EXPENSE)->where('branch_id', $branchId)
            ->whereDate('trx_date', $day->toDateString())->orderBy('document_no')->get(['id', 'document_no', 'narration', 'amount']);

        return [
            'service' => $o['service'], 'product' => $o['product'], 'billed' => bcadd($o['service'], $o['product'], 4),
            'bills' => $o['bills'], 'average_bill' => $o['average_bill'], 'prepaid_used' => $o['prepaid'],
            'tips' => ['n' => (int) ($tips->n ?? 0), 'total' => bcadd((string) ($tips->total ?? '0'), '0', 4), 'pooled' => bcadd((string) ($tips->pooled ?? '0'), '0', 4)],
            'prepaid_sold' => $prepaid->map(fn ($r): array => ['kind' => (string) $r->kind, 'n' => (int) $r->n,
                'net' => bcadd((string) $r->net, '0', 4), 'vat' => bcadd((string) $r->vat, '0', 4), 'total' => bcadd((string) $r->total, '0', 4)])->all(),
            'expenses' => $expenses->map(fn (Voucher $v): array => ['id' => (int) $v->id, 'no' => (string) $v->document_no,
                'narration' => (string) $v->narration, 'amount' => bcadd((string) $v->amount, '0', 4)])->all(),
            'commission' => $this->commissionOwed($branchId),
            'tills' => $this->tills($branchId, $day),
            'missed' => $this->missed($company, $branchId, $from, $to),
            'tomorrow' => $this->tomorrow($company, $branchId, $day->addDay()),
        ];
    }

    /**
     * কমিশনের দায়: শাখার কর্মীদের (বাড়ির শাখা) এখনো না-দেওয়া সারি — খোলা (অনুমোদন বাকি) আর অনুমোদিত (বেতন/নিষ্পত্তি বাকি)।
     * ⓘ চেয়ার-ভাড়া পাওনা, দায় নয় — বাদ।
     *
     * @return list<array{professional: string, open: string, approved: string, total: string}>
     */
    private function commissionOwed(int $branchId): array
    {
        $people = Professional::query()->where('home_branch_id', $branchId)->pluck('display_name', 'id');
        if ($people->isEmpty()) {
            return [];
        }

        return CommissionLine::query()->whereIn('professional_id', $people->keys())->whereIn('state', ['open', 'approved'])
            ->whereNull('payroll_ref')->where('source', '!=', 'rent')
            ->groupBy('professional_id')
            ->selectRaw("professional_id, COALESCE(SUM(CASE WHEN state = 'open' THEN amount ELSE 0 END), 0) AS open_sum,"
                ." COALESCE(SUM(CASE WHEN state = 'approved' THEN amount ELSE 0 END), 0) AS approved_sum")
            ->get()
            ->map(fn ($r): array => ['professional_id' => (int) $r->professional_id, 'professional' => (string) ($people[$r->professional_id] ?? '#'.$r->professional_id),
                'open' => bcadd((string) $r->open_sum, '0', 4), 'approved' => bcadd((string) $r->approved_sum, '0', 4),
                'total' => bcadd((string) $r->open_sum, (string) $r->approved_sum, 4)])
            ->filter(fn (array $r): bool => bccomp($r['total'], '0', 4) !== 0)
            ->sortBy('professional')->values()->all();
    }

    /**
     * নগদ ড্রয়ার: শাখার সব টিলের খাত — আগের দিন শেষের ব্যালেন্স, আজ এল (ডেবিট), আজ গেল (ক্রেডিট), এখন।
     * ⓘ দুই টিল এক খাতে বাঁধা থাকলে খাতটা একবারই গোনা (account_id ধরে unique)।
     *
     * @return list<array{till: string, opening: string, in: string, out: string, closing: string}>
     */
    private function tills(int $branchId, CarbonImmutable $day): array
    {
        $out = [];
        foreach (CashTill::acrossBranches()->with('account')->where('branch_id', $branchId)->whereNotNull('account_id')->orderBy('code')->get()->unique('account_id') as $till) {
            if ($till->account === null) {
                continue;
            }
            $opening = bcadd($till->balance($day->subDay()->toDateString()), '0', 4);
            $moves = LedgerEntry::query()->where('account_id', $till->account_id)->whereDate('trx_date', $day->toDateString())
                ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();
            $in = bcadd((string) ($moves->d ?? '0'), '0', 4);
            $gone = bcadd((string) ($moves->c ?? '0'), '0', 4);
            $out[] = ['till' => $till->name(), 'key' => (string) $till->getRouteKey(), 'opening' => $opening, 'in' => $in, 'out' => $gone, 'closing' => bcsub(bcadd($opening, $in, 4), $gone, 4)];
        }

        return $out;
    }

    /** @return list<array{time: string, customer: string, phone: string, state: string}> আসেননি আর বাতিল */
    private function missed(int $company, int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return DB::table('bw_appointments as a')
            ->leftJoin('customers as c', fn ($j) => $j->on('c.id', '=', 'a.customer_id')->where('c.company_id', '=', $company))
            ->where('a.company_id', $company)->where('a.branch_id', $branchId)
            ->whereIn('a.state', [BookingFlow::NO_SHOW, BookingFlow::CANCELLED])
            ->whereBetween('a.starts_at', [$from->utc(), $to->utc()])
            ->orderBy('a.starts_at')->get(['a.public_id', 'a.customer_id', 'a.starts_at', 'a.state', 'c.name_en', 'c.phone'])
            ->map(fn ($r): array => ['time' => CarbonImmutable::parse((string) $r->starts_at, 'UTC')->setTimezone($from->getTimezone())->format('H:i'),
                'customer' => (string) ($r->name_en ?? '—'), 'phone' => (string) ($r->phone ?? ''), 'state' => (string) $r->state,
                'appointment' => $r->public_id !== null ? (string) $r->public_id : null, 'customer_id' => $r->customer_id !== null ? (int) $r->customer_id : null])->all();
    }

    /** @return array{bookings: int, guests: int, first: ?string, last: ?string} কাল কতটা বুকিং */
    private function tomorrow(int $company, int $branchId, CarbonImmutable $day): array
    {
        $row = DB::table('bw_appointments')->where('company_id', $company)->where('branch_id', $branchId)
            ->whereNotIn('state', [BookingFlow::CANCELLED, BookingFlow::NO_SHOW, BookingFlow::RESCHEDULED])
            ->whereBetween('starts_at', [$day->startOfDay()->utc(), $day->endOfDay()->utc()])
            ->selectRaw('COUNT(*) AS n, COUNT(DISTINCT customer_id) AS guests, MIN(starts_at) AS first, MAX(ends_at) AS last')->first();
        $at = fn ($v): ?string => $v !== null ? CarbonImmutable::parse((string) $v, 'UTC')->setTimezone($day->getTimezone())->format('H:i') : null;

        return ['bookings' => (int) ($row->n ?? 0), 'guests' => (int) ($row->guests ?? 0), 'first' => $at($row->first ?? null), 'last' => $at($row->last ?? null)];
    }
}
