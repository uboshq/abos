<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Reports;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\UseLine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Modules\Beauty\Commission\BeautyCommissionFeed;
use App\Modules\Beauty\Models\BackbarUse;
use App\Modules\Beauty\Models\BillLine;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটি B5 — রিপোর্টের সব অঙ্ক (CO, ১৯ ডিসেম্বর ২০২৬): ড্যাশবোর্ড, কর্মী ধরে, সেবা ধরে, প্যাকেজ/ওয়ালেটের দায় আর breakage।
 * ⛔ সব টাকা DB-র SUM দিয়ে, প্রতিটা প্রশ্নে company_id; শাখা = দেয়ালের ভেতরের তালিকা (`null` মানে কোম্পানির সব)।
 * ⓘ আয় = বিউটির পাকা বিল (DocumentStatus::POSTED) — বুকিং, দলের বুকিং, ওয়াক-ইন টোকেন বা কর্মীসহ লাইন, যেকোনো পথে ([[billed()]]);
 *   লাইনের অঙ্ক থেকে ভ্যাট বাদ, বিলের মাথার ছাড় লাইনে ভাগ। প্যাকেজ-ওয়ালেট-সদস্যপদ থেকে যে আয় সেবার দিন স্বীকৃত হল
 *   ([[\App\Core\Engines\Prepaid\PrepaidEngine]]), তা আলাদা ঘরে — বিলে ওই লাইনের দর ০, তাই দুবার গোনা হয় না।
 * ⓘ শতাংশগুলো (ব্যস্ততা, না-আসা ইত্যাদি) গোনার ভাগ, টাকা নয় — বিসিম্যাথে এক দশমিকে।
 */
final class BeautyReports
{
    /** @var array<string, array<string, mixed>> একই অনুরোধে একবারই পড়া ([[billed()]]) */
    private array $billedMemo = [];

    /** ⓘ অনলাইন বুকিং — ওয়েবসাইট, অ্যাপ, গুগল ([[\App\Modules\Beauty\Resources\lang]] calendar.channel) */
    public const ONLINE = ['web', 'app', 'google'];

    /** ⓘ সেবা হয়েছে */
    public const SERVED = [BookingFlow::COMPLETED, BookingFlow::PARTLY_DONE];

    /** ⓘ ধরে রাখার জানালা — ৯০ দিনে আবার এলেন কিনা */
    public const RETURN_DAYS = 90;

    /** ⓘ বুকিং হিসেবে গোনা নয় — বাতিল, আর সরানো বুকিংয়ের পুরনো সারি (নতুনটা আলাদা সারি) */
    private const NOT_BOOKED = [BookingFlow::CANCELLED, BookingFlow::RESCHEDULED];

    /** ⓘ চেয়ারের সময় নেয়নি — ব্যস্ততায় গোনা নয় */
    private const NOT_BUSY = [BookingFlow::CANCELLED, BookingFlow::NO_SHOW, BookingFlow::RESCHEDULED];

    /**
     * ① ড্যাশবোর্ডের অঙ্ক।
     *
     * @param  list<int>|null  $branches
     * @return array<string, string|int>
     */
    public function overview(CarbonInterface $from, CarbonInterface $to, ?array $branches): array
    {
        $company = $this->company();

        $b = $this->appointments($from, $to, $branches)->selectRaw(
            'SUM(CASE WHEN a.state NOT IN (?, ?) THEN 1 ELSE 0 END) AS booked,'
            .' SUM(CASE WHEN a.state = ? THEN 1 ELSE 0 END) AS no_show,'
            .' SUM(CASE WHEN a.state <> ? THEN 1 ELSE 0 END) AS made,'
            .' SUM(CASE WHEN a.state <> ? AND a.channel IN (?, ?, ?) THEN 1 ELSE 0 END) AS online',
            [...self::NOT_BOOKED, BookingFlow::NO_SHOW, BookingFlow::RESCHEDULED, BookingFlow::RESCHEDULED, ...self::ONLINE],
        )->first();

        $money = $this->billed($from, $to, $branches);

        $prepaid = (string) DB::table('bw_prepaid_uses')->where('company_id', $company)
            ->whereIn('reason', [UseLine::USE, UseLine::REVERSAL, UseLine::ACCRUAL])
            ->whereBetween('created_at', [self::local($from), self::local($to)])
            ->when($branches !== null, fn ($q) => $q->whereIn('revenue_branch_id', $branches))
            ->sum('value');

        // ⓘ আবার-বুকিং: সেবা নেওয়া বুকিংয়ের দিনের শেষের আগে পরের বুকিং করা হয়েছিল কিনা
        $rebook = $this->appointments($from, $to, $branches)->whereIn('a.state', self::SERVED)->whereNotNull('a.customer_id')
            ->selectRaw('COUNT(*) AS served, SUM(CASE WHEN EXISTS (SELECT 1 FROM bw_appointments n WHERE n.company_id = a.company_id'
                .' AND n.customer_id = a.customer_id AND n.starts_at > a.starts_at AND n.state <> ?'
                .' AND n.created_at < DATE_ADD(DATE(a.starts_at), INTERVAL 1 DAY)) THEN 1 ELSE 0 END) AS rebooked', [BookingFlow::CANCELLED])
            ->first();

        // ⓘ গ্রাহক: সময়ের ভেতরে সেবা নেওয়া — কে নতুন (আগে কখনো সেবা নেননি, কোম্পানির যেকোনো শাখায়), কে ৯০ দিনে আবার এলেন
        $guests = $this->appointments($from, $to, $branches)->whereIn('a.state', self::SERVED)->whereNotNull('a.customer_id')
            ->selectRaw('COUNT(DISTINCT a.customer_id) AS guests,'
                .' COUNT(DISTINCT CASE WHEN NOT EXISTS (SELECT 1 FROM bw_appointments o WHERE o.company_id = a.company_id'
                .' AND o.customer_id = a.customer_id AND o.state IN (?, ?) AND o.starts_at < ?) THEN a.customer_id END) AS new_guests,'
                .' COUNT(DISTINCT CASE WHEN EXISTS (SELECT 1 FROM bw_appointments r WHERE r.company_id = a.company_id'
                .' AND r.customer_id = a.customer_id AND r.state IN (?, ?) AND r.starts_at > a.starts_at'
                .' AND r.starts_at <= DATE_ADD(a.starts_at, INTERVAL '.self::RETURN_DAYS.' DAY)) THEN a.customer_id END) AS came_back',
                [...self::SERVED, self::utc($from)->toDateTimeString(), ...self::SERVED])
            ->first();

        $busy = $this->bookedMinutes($from, $to, $branches)->get()->sum(fn ($r) => (int) $r->minutes);
        $shift = array_sum($this->shiftMinutes($from, $to, $branches));

        $service = $money['service'];
        $product = $money['product'];
        $billed = bcadd($service, $product, 4);
        $bills = $money['bills'];
        $guestCount = (int) ($guests->guests ?? 0);
        $newGuests = (int) ($guests->new_guests ?? 0);

        return [
            'service' => $service,
            'product' => $product,
            'prepaid' => bcadd($prepaid, '0', 4),
            'revenue' => bcadd($billed, $prepaid, 4),
            'bills' => $bills,
            'average_bill' => $bills > 0 ? bcdiv($billed, (string) $bills, 4) : '0.0000',
            'busy_minutes' => (int) $busy,
            'shift_minutes' => $shift,
            'utilisation' => self::percent((int) $busy, $shift),
            'booked' => (int) ($b->booked ?? 0),
            'no_show' => (int) ($b->no_show ?? 0),
            'no_show_rate' => self::percent((int) ($b->no_show ?? 0), (int) ($b->booked ?? 0)),
            'online' => (int) ($b->online ?? 0),
            'online_share' => self::percent((int) ($b->online ?? 0), (int) ($b->made ?? 0)),
            'served' => (int) ($rebook->served ?? 0),
            'rebooked' => (int) ($rebook->rebooked ?? 0),
            'rebook_rate' => self::percent((int) ($rebook->rebooked ?? 0), (int) ($rebook->served ?? 0)),
            'guests' => $guestCount,
            'new_guests' => $newGuests,
            'returning_guests' => $guestCount - $newGuests,
            'came_back' => (int) ($guests->came_back ?? 0),
            'retention_rate' => self::percent((int) ($guests->came_back ?? 0), $guestCount),
        ];
    }

    /**
     * ② কর্মী ধরে — আয় (সেবা/পণ্য), সেবার সংখ্যা, পণ্য-বিক্রির অনুপাত, ব্যস্ততা, গড় তারা।
     *
     * @param  list<int>|null  $branches
     * @return list<array<string, mixed>>
     */
    public function staff(CarbonInterface $from, CarbonInterface $to, ?array $branches): array
    {
        $company = $this->company();

        // ⓘ কর্মী ছাড়া লাইন (ওয়াক-ইন, সার্ভিস চার্জ) চাবি ০-তে — "কর্মী অজানা" সারি, যাতে কর্মীর সারিগুলোর যোগ পুরো আয় হয়
        $money = $this->billed($from, $to, $branches)['staff'];

        $done = $this->lines($from, $to, $branches)->whereIn('a.state', self::SERVED)->whereNotNull('l.professional_id')
            ->groupBy('l.professional_id')->selectRaw('l.professional_id AS pro, COUNT(*) AS services')->pluck('services', 'pro');

        $busy = $this->bookedMinutes($from, $to, $branches)->pluck('minutes', 'pro');
        $shift = $this->shiftMinutes($from, $to, $branches);

        $stars = DB::table('bw_reviews as r')
            ->join('bw_appointment_lines as l', 'l.appointment_id', '=', 'r.appointment_id')
            ->where('r.company_id', $company)->where('l.company_id', $company)
            ->whereNotNull('r.rating')->whereNotNull('l.professional_id')
            ->whereBetween('r.answered_at', [self::local($from), self::local($to)])
            ->when($branches !== null, fn ($q) => $q->whereIn('r.branch_id', $branches))
            ->groupBy('l.professional_id')
            ->selectRaw('l.professional_id AS pro, AVG(r.rating) AS stars, COUNT(DISTINCT r.id) AS reviews')
            ->get()->keyBy('pro');

        $ids = collect([...array_keys($money), ...$done->keys(), ...$busy->keys(), ...array_keys($shift), ...$stars->keys()])
            ->map(fn ($id) => (int) $id)->unique()->values()->all();

        $names = DB::table('bw_professionals')->where('company_id', $company)->whereIn('id', $ids)->pluck('display_name', 'id');

        $rows = [];
        foreach ($ids as $id) {
            $service = $money[$id]['service'] ?? '0.0000';
            $product = $money[$id]['product'] ?? '0.0000';
            $total = bcadd($service, $product, 4);
            $rows[] = [
                'id' => $id,
                'name' => $id === 0 ? (string) __('beauty::report.unknown_staff') : (string) ($names[$id] ?? '#'.$id),
                'service' => $service,
                'product' => $product,
                'revenue' => $total,
                'services' => (int) ($done[$id] ?? 0),
                'retail_ratio' => bccomp($total, '0', 4) > 0 ? bcdiv(bcmul($product, '100', 4), $total, 1) : '0.0',
                'busy_minutes' => (int) ($busy[$id] ?? 0),
                'shift_minutes' => (int) ($shift[$id] ?? 0),
                'utilisation' => self::percent((int) ($busy[$id] ?? 0), (int) ($shift[$id] ?? 0)),
                'stars' => isset($stars[$id]) ? bcadd((string) $stars[$id]->stars, '0.05', 1) : null,
                'reviews' => (int) ($stars[$id]->reviews ?? 0),
            ];
        }

        usort($rows, fn (array $a, array $b): int => bccomp($b['revenue'], $a['revenue'], 4) ?: strcmp($a['name'], $b['name']));

        return $rows;
    }

    /**
     * ③ সেবা ধরে — সংখ্যা, আয় (বিল + প্যাকেজ/ওয়ালেট থেকে স্বীকৃত), গড় সময়, ব্যাকবারের খরচ, সেবাপ্রতি লাভ।
     *
     * @param  list<int>|null  $branches
     * @return list<array<string, mixed>>
     */
    public function services(CarbonInterface $from, CarbonInterface $to, ?array $branches): array
    {
        $company = $this->company();

        $done = $this->lines($from, $to, $branches)->whereIn('a.state', self::SERVED)
            ->groupBy('l.service_id')
            ->selectRaw('l.service_id AS service, COUNT(*) AS done, AVG(TIMESTAMPDIFF(MINUTE, l.starts_at, l.ends_at)) AS minutes')
            ->get()->keyBy('service');

        // ⓘ বিলের লাইন পণ্য ধরে (মাথার ছাড় ভাগ করে) → সেই পণ্যের সেবা
        $byProduct = $this->billed($from, $to, $branches)['products'];
        $serviceOf = DB::table('bw_services')->where('company_id', $company)->whereNotNull('product_id')
            ->whereIn('product_id', array_keys($byProduct) ?: [0])->orderBy('id')->get(['id', 'product_id'])
            ->unique('product_id')->pluck('id', 'product_id');
        $billed = [];
        foreach ($serviceOf as $productId => $serviceId) {
            $billed[(int) $serviceId] = bcadd($billed[(int) $serviceId] ?? '0', $byProduct[(int) $productId], 4);
        }

        $prepaid = DB::table('bw_prepaid_uses')->where('company_id', $company)
            ->whereIn('reason', [UseLine::USE, UseLine::REVERSAL])->whereNotNull('service_id')
            ->whereBetween('created_at', [self::local($from), self::local($to)])
            ->when($branches !== null, fn ($q) => $q->whereIn('revenue_branch_id', $branches))
            ->groupBy('service_id')->selectRaw('service_id AS service, SUM(value) AS value')->pluck('value', 'service');

        $cost = DB::table('bw_backbar_uses as u')
            ->join('bw_appointment_lines as l', 'l.id', '=', 'u.appointment_line_id')
            ->where('u.company_id', $company)->where('l.company_id', $company)
            ->where('u.state', '<>', BackbarUse::RETURNED)
            ->whereBetween('u.created_at', [self::local($from), self::local($to)])
            ->when($branches !== null, fn ($q) => $q->whereIn('u.branch_id', $branches))
            ->groupBy('l.service_id')
            ->selectRaw('l.service_id AS service, COALESCE(SUM(u.qty * u.unit_cost), 0) AS cost')
            ->pluck('cost', 'service');

        $ids = collect([...$done->keys(), ...array_keys($billed), ...$prepaid->keys(), ...$cost->keys()])
            ->map(fn ($id) => (int) $id)->unique()->values()->all();

        $services = DB::table('bw_services')->where('company_id', $company)->whereIn('id', $ids)->get(['id', 'public_id', 'name_en', 'name_bn'])->keyBy('id');
        $bn = app()->getLocale() === 'bn';

        $rows = [];
        foreach ($ids as $id) {
            $s = $services[$id] ?? null;
            $revenue = bcadd(bcadd((string) ($billed[$id] ?? '0'), '0', 4), (string) ($prepaid[$id] ?? '0'), 4);
            $spent = bcadd((string) ($cost[$id] ?? '0'), '0', 4);
            $count = (int) ($done[$id]->done ?? 0);
            $profit = bcsub($revenue, $spent, 4);
            $rows[] = [
                'id' => $id,
                'key' => $s?->public_id,
                'name' => $s === null ? '#'.$id : (string) (($bn && filled($s->name_bn)) ? $s->name_bn : $s->name_en),
                'done' => $count,
                'revenue' => $revenue,
                'minutes' => isset($done[$id]) ? (int) bcadd((string) $done[$id]->minutes, '0.5', 0) : 0,
                'cost' => $spent,
                'profit' => $profit,
                'profit_each' => $count > 0 ? bcdiv($profit, (string) $count, 4) : '0.0000',
            ];
        }

        usort($rows, fn (array $a, array $b): int => bccomp($b['revenue'], $a['revenue'], 4) ?: strcmp($a['name'], $b['name']));

        return $rows;
    }

    /**
     * ④ প্যাকেজ, সদস্যপদ আর ওয়ালেটের দায়ের জের (আজ চালু যা) আর সময়ের ভেতরে বিক্রি, সেবায় খরচ, মেয়াদ পেরোনো breakage।
     *
     * @param  list<int>|null  $branches
     * @return list<array{kind: string, holdings: int, balance: string, sold: string, used: string, breakage: string}>
     */
    public function prepaid(CarbonInterface $from, CarbonInterface $to, ?array $branches): array
    {
        $company = $this->company();
        $owed = [
            Holding::PACKAGE => ['bw_packages', 'price'],
            Holding::MEMBERSHIP => ['bw_memberships', 'price'],
            Holding::WALLET => ['bw_wallets', 'loaded'],
        ];

        $flows = DB::table('bw_prepaid_uses')->where('company_id', $company)
            ->whereBetween('created_at', [self::local($from), self::local($to)])
            ->when($branches !== null, fn ($q) => $q->whereIn('revenue_branch_id', $branches))
            ->groupBy('holding_kind')
            ->selectRaw('holding_kind AS kind,'
                .' COALESCE(SUM(CASE WHEN reason IN (?, ?, ?) THEN value ELSE 0 END), 0) AS used,'
                .' COALESCE(SUM(CASE WHEN reason = ? THEN value ELSE 0 END), 0) AS breakage',
                [UseLine::USE, UseLine::REVERSAL, UseLine::ACCRUAL, UseLine::BREAKAGE])
            ->get()->keyBy('kind');

        $sold = DB::table('bw_prepaid_sales')->where('company_id', $company)
            ->whereBetween('created_at', [self::local($from), self::local($to)])
            ->when($branches !== null, fn ($q) => $q->whereIn('branch_id', $branches))
            ->groupBy('kind')->selectRaw('kind, COALESCE(SUM(net), 0) AS net')->pluck('net', 'kind');

        $rows = [];
        foreach ($owed as $kind => [$table, $column]) {
            $balance = DB::table($table)->where('company_id', $company)->where('state', Holding::ACTIVE)
                ->when($branches !== null, fn ($q) => $q->whereIn('sold_branch_id', $branches))
                ->selectRaw('COUNT(*) AS holdings, COALESCE(SUM('.$column.' - released), 0) AS balance')->first();

            $rows[] = [
                'kind' => $kind,
                'holdings' => (int) ($balance->holdings ?? 0),
                'balance' => bcadd((string) ($balance->balance ?? '0'), '0', 4),
                'sold' => bcadd((string) ($sold[$kind] ?? '0'), '0', 4),
                'used' => bcadd((string) ($flows[$kind]->used ?? '0'), '0', 4),
                'breakage' => bcadd((string) ($flows[$kind]->breakage ?? '0'), '0', 4),
            ];
        }

        return $rows;
    }

    /**
     * দিনে দিনে আয় (বিল, ভ্যাট বাদ), সেবা আর পণ্য আলাদা — ড্যাশবোর্ডের দুই রেখা; ফাঁকা দিনও একটা বিন্দু।
     *
     * @param  list<int>|null  $branches
     * @return array<string, array{service: string, product: string}> Y-m-d => টাকা
     */
    public function daily(CarbonInterface $from, CarbonInterface $to, ?array $branches): array
    {
        $byDay = $this->billed($from, $to, $branches)['daily'];

        $out = [];
        for ($d = $from->copy()->startOfDay(); $d->lte($to); $d = $d->addDay()) {
            $out[$d->toDateString()] = $byDay[$d->toDateString()] ?? ['service' => '0.0000', 'product' => '0.0000'];
        }

        return $out;
    }

    /** ⑤ অতিথির জীবনভর মূল্য — তালিকায় কতজন, সবচেয়ে বেশি যিনি দিয়েছেন তিনি আগে */
    public const GUEST_ROWS = 200;

    /**
     * ⑤ অতিথির জীবনভর মূল্য (CLV, পরিকল্পনার সারি ৭৯) — `$to` দিন পর্যন্ত সব সময়ের, শাখা দেয়ালের ভেতরের।
     * ⓘ মূল্য = বিউটির পাকা বিল (total − tax; বিলের মাথার ছাড় total-এ আগেই বাদ) − সেই বিলের পাকা ফেরত (total − tax)
     *   + প্যাকেজ/সদস্যপদ/ওয়ালেট কেনা (bw_prepaid_sales.net, ভ্যাট বাদ)। প্যাকেজ বিক্রি রসিদে হয়, বিলে নয়
     *   ([[\App\Modules\Beauty\Http\Controllers\PrepaidSaleController]], [[\App\Modules\Beauty\Services\Digital\WebOrders]]),
     *   আর প্যাকেজে মেটানো সেবার লাইনের দর ০ — তাই একই টাকা দুবার গোনা হয় না। গিফট কার্ড কেনা গোনা নয় — কিনলেন একজন, খরচ করেন আরেকজন।
     * ⓘ আসা = সেবা হওয়া বুকিং ([[SERVED]]) + শেষ হওয়া ওয়াক-ইন টোকেন; গড় = মূল্য ÷ আসা।
     *
     * @param  list<int>|null  $branches
     * @return list<array{customer_id: int, visits: int, first: ?string, last: ?string, bills: string, returns: string, prepaid: string, value: string, average: string}>
     */
    public function guests(CarbonInterface $to, ?array $branches, ?int $customerId = null, int $limit = self::GUEST_ROWS): array
    {
        $company = $this->company();
        $day = $to->toDateString();
        $one = fn ($q, string $col) => $q->when($customerId !== null, fn ($w) => $w->where($col, $customerId));

        $bills = $one(DB::table('sal_invoices as i')->where('i.company_id', $company)
            ->whereIn('i.status', DocumentStatus::POSTED)->where('i.trx_date', '<=', $day)->whereNull('i.deleted_at')
            ->where(fn ($q) => $this->onlyBeautyBills($q, $company))
            ->when($branches !== null, fn ($q) => $q->whereIn('i.branch_id', $branches)), 'i.customer_id')
            ->groupBy('i.customer_id')
            ->selectRaw('i.customer_id AS c, COALESCE(SUM(i.total - i.tax), 0) AS v')->pluck('v', 'c');

        $returns = $one(DB::table('sal_returns as r')->join('sal_invoices as i', 'i.id', '=', 'r.sales_invoice_id')
            ->where('r.company_id', $company)->where('i.company_id', $company)
            ->whereIn('r.status', DocumentStatus::POSTED)->where('r.trx_date', '<=', $day)->whereNull('r.deleted_at')
            ->where(fn ($q) => $this->onlyBeautyBills($q, $company))
            ->when($branches !== null, fn ($q) => $q->whereIn('i.branch_id', $branches)), 'r.customer_id')
            ->groupBy('r.customer_id')
            ->selectRaw('r.customer_id AS c, COALESCE(SUM(r.total - r.tax), 0) AS v')->pluck('v', 'c');

        $prepaid = $one(DB::table('bw_prepaid_sales as s')->where('s.company_id', $company)
            ->where('s.created_at', '<=', self::local($to))
            ->when($branches !== null, fn ($q) => $q->whereIn('s.branch_id', $branches)), 's.customer_id')
            ->groupBy('s.customer_id')
            ->selectRaw('s.customer_id AS c, COALESCE(SUM(s.net), 0) AS v')->pluck('v', 'c');

        $visits = [];
        $booked = $one(DB::table('bw_appointments as a')->where('a.company_id', $company)
            ->whereIn('a.state', self::SERVED)->whereNotNull('a.customer_id')->where('a.starts_at', '<=', self::utc($to))
            ->when($branches !== null, fn ($q) => $q->whereIn('a.branch_id', $branches)), 'a.customer_id')
            ->groupBy('a.customer_id')
            ->selectRaw('a.customer_id AS c, COUNT(*) AS n, MIN(a.starts_at) AS first, MAX(a.starts_at) AS last')->get();
        foreach ($booked as $r) {
            $visits[(int) $r->c] = ['n' => (int) $r->n,
                'first' => self::local(CarbonImmutable::parse((string) $r->first, 'UTC'))->toDateString(),
                'last' => self::local(CarbonImmutable::parse((string) $r->last, 'UTC'))->toDateString()];
        }
        $walked = $one(DB::table('bw_queue_tickets as t')->where('t.company_id', $company)
            ->where('t.state', \App\Modules\Beauty\Models\QueueTicket::DONE)->whereNotNull('t.customer_id')->where('t.day', '<=', $day)
            ->when($branches !== null, fn ($q) => $q->whereIn('t.branch_id', $branches)), 't.customer_id')
            ->groupBy('t.customer_id')
            ->selectRaw('t.customer_id AS c, COUNT(*) AS n, MIN(t.day) AS first, MAX(t.day) AS last')->get();
        foreach ($walked as $r) {
            $c = (int) $r->c;
            $first = substr((string) $r->first, 0, 10);
            $last = substr((string) $r->last, 0, 10);
            $had = $visits[$c] ?? null;
            $visits[$c] = ['n' => ($had['n'] ?? 0) + (int) $r->n,
                'first' => $had !== null && $had['first'] < $first ? $had['first'] : $first,
                'last' => $had !== null && $had['last'] > $last ? $had['last'] : $last];
        }

        $rows = [];
        $ids = array_unique([...array_map('intval', $bills->keys()->all()), ...array_map('intval', $prepaid->keys()->all()), ...array_keys($visits)]);
        foreach ($ids as $c) {
            $b = bcadd((string) ($bills[$c] ?? '0'), '0', 4);
            $r = bcadd((string) ($returns[$c] ?? '0'), '0', 4);
            $p = bcadd((string) ($prepaid[$c] ?? '0'), '0', 4);
            $value = bcadd(bcsub($b, $r, 4), $p, 4);
            $n = $visits[$c]['n'] ?? 0;
            $rows[] = ['customer_id' => $c, 'visits' => $n, 'first' => $visits[$c]['first'] ?? null, 'last' => $visits[$c]['last'] ?? null,
                'bills' => $b, 'returns' => $r, 'prepaid' => $p, 'value' => $value,
                'average' => $n > 0 ? bcdiv($value, (string) $n, 4) : '0.0000'];
        }

        usort($rows, fn (array $x, array $y): int => bccomp($y['value'], $x['value'], 4) ?: $x['customer_id'] <=> $y['customer_id']);

        return array_slice($rows, 0, max(1, $limit));
    }

    /**
     * ⭐ জীবনভর মূল্য অন্তত `$amount` যাঁদের — [[guests()]]-এর একই অঙ্ক (বিল − ফেরত + আগাম কেনা, ভ্যাট বাদে), SQL-এ, CRM-এর ভাগের জন্য
     *   ([[\App\Modules\Beauty\Customers\BeautySegmentRules]]; পরিকল্পনা ৭১)। ফেরত = `customer_id`-এর প্রশ্ন।
     */
    public function spentAtLeast(string $amount): Builder
    {
        $company = $this->company();
        $bills = DB::table('sal_invoices as i')->where('i.company_id', $company)->whereIn('i.status', DocumentStatus::POSTED)->whereNull('i.deleted_at')
            ->where(fn ($q) => $this->onlyBeautyBills($q, $company))
            ->selectRaw('i.customer_id AS c, (i.total - i.tax) AS v');
        $returns = DB::table('sal_returns as r')->join('sal_invoices as i', 'i.id', '=', 'r.sales_invoice_id')
            ->where('r.company_id', $company)->where('i.company_id', $company)->whereIn('r.status', DocumentStatus::POSTED)->whereNull('r.deleted_at')
            ->where(fn ($q) => $this->onlyBeautyBills($q, $company))
            ->selectRaw('r.customer_id AS c, (r.tax - r.total) AS v');
        $prepaid = DB::table('bw_prepaid_sales as s')->where('s.company_id', $company)->selectRaw('s.customer_id AS c, s.net AS v');

        return DB::query()->fromSub($bills->unionAll($returns)->unionAll($prepaid), 'clv')
            ->groupBy('clv.c')->havingRaw('SUM(clv.v) >= ?', [bcadd($amount, '0', 4)])->select('clv.c');
    }

    /** বিউটির বিল — বুকিং, দলের বুকিংয়ের লাইন, ওয়াক-ইন টোকেন বা কর্মীসহ লাইন ([[billed()]]-এর একই চার পথ); `i` = sal_invoices */
    /** ⓘ তাগিদের পরে কত দিনের মধ্যে বুকিং বা টোকেন হলে "ফিরলেন" ধরা */
    public const NUDGE_RETURN_DAYS = 30;

    /**
     * ⭐ B4 — তাগিদের ফল: কোন ধরনে কতজনকে গেল, কতজন বাদ (সম্মতি/ফোন নেই, সীমা, আগেই), আর পাঠানোর পরের
     *   [[NUDGE_RETURN_DAYS]] দিনে কতজন বুকিং করলেন বা টোকেন নিলেন (বাতিল বুকিং বাদ)।
     * ⓘ শাখা বাছলে অতিথির নিজের শাখা (`customers.home_branch_id`) ধরে; তাগিদ কোম্পানির, শাখার নয়।
     *
     * @param  list<int>|null  $branches
     * @return list<array{kind: string, sent: int, no_consent: int, skipped: int, guests: int, came_back: int, rate: string}>
     */
    public function nudges(CarbonInterface $from, CarbonInterface $to, ?array $branches): array
    {
        $company = $this->company();
        $base = fn (): Builder => DB::table('bw_retention_sends as s')->where('s.company_id', $company)
            ->whereBetween('s.created_at', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')])
            ->when($branches !== null, fn (Builder $q) => $q->whereIn('s.customer_id', DB::table('customers')->where('company_id', $company)
                ->whereIn('home_branch_id', $branches)->select('id')));

        $counts = $base()->groupBy('s.kind')->selectRaw("s.kind, SUM(CASE WHEN s.outcome = 'sent' THEN 1 ELSE 0 END) AS sent,"
            ." SUM(CASE WHEN s.outcome = 'no_consent' THEN 1 ELSE 0 END) AS no_consent,"
            ." SUM(CASE WHEN s.outcome NOT IN ('sent', 'no_consent') THEN 1 ELSE 0 END) AS skipped,"
            ." COUNT(DISTINCT CASE WHEN s.outcome = 'sent' THEN s.customer_id END) AS guests")->get()->keyBy('kind');

        $within = 'DATE_ADD(s.created_at, INTERVAL '.self::NUDGE_RETURN_DAYS.' DAY)';
        $back = $base()->where('s.outcome', 'sent')
            ->where(fn (Builder $q) => $q->whereExists(fn (Builder $e) => $e->from('bw_appointments as a')->where('a.company_id', $company)
                ->whereColumn('a.customer_id', 's.customer_id')->whereColumn('a.created_at', '>', 's.created_at')->whereRaw('a.created_at <= '.$within)
                ->whereNotIn('a.state', [BookingFlow::CANCELLED])->selectRaw('1'))
                ->orWhereExists(fn (Builder $e) => $e->from('bw_queue_tickets as t')->where('t.company_id', $company)
                    ->whereColumn('t.customer_id', 's.customer_id')->whereColumn('t.created_at', '>', 's.created_at')->whereRaw('t.created_at <= '.$within)
                    ->selectRaw('1')))
            ->groupBy('s.kind')->selectRaw('s.kind, COUNT(DISTINCT s.customer_id) AS came_back')->pluck('came_back', 'kind');

        $rows = [];
        foreach ($counts as $kind => $c) {
            $guests = (int) $c->guests;
            $came = (int) ($back[$kind] ?? 0);
            $rows[] = ['kind' => (string) $kind, 'sent' => (int) $c->sent, 'no_consent' => (int) $c->no_consent, 'skipped' => (int) $c->skipped,
                'guests' => $guests, 'came_back' => $came, 'rate' => self::percent($came, $guests)];
        }
        usort($rows, fn (array $a, array $b): int => $b['sent'] <=> $a['sent'] ?: strcmp($a['kind'], $b['kind']));

        return $rows;
    }

    private function onlyBeautyBills(Builder $q, int $company): void
    {
        $q->whereIn('i.id', DB::table('bw_appointments')->where('company_id', $company)->whereNotNull('sales_invoice_id')->select('sales_invoice_id'))
            ->orWhereIn('i.id', DB::table('bw_appointment_lines')->where('company_id', $company)->whereNotNull('sales_invoice_id')->select('sales_invoice_id'))
            ->orWhereIn('i.id', DB::table('bw_queue_tickets')->where('company_id', $company)->whereNotNull('sales_invoice_id')->select('sales_invoice_id'))
            ->orWhereIn('i.id', DB::table('bw_bill_lines')->where('company_id', $company)->select('sales_invoice_id'));
    }

    /** গোনার ভাগ, শতাংশে এক দশমিক — ভাজক শূন্য হলে ০ */
    public static function percent(int $part, int $whole): string
    {
        return $whole > 0 ? bcdiv(bcmul((string) $part, '100', 4), (string) $whole, 1) : '0.0';
    }

    /**
     * শিফটের বিরতির মিনিট — `breaks` = [["13:00","14:00"], …] ([[\App\Modules\Beauty\Booking\BeautyWorkingTime]])।
     */
    public static function breakMinutes(?string $json): int
    {
        $minutes = 0;
        foreach ((json_decode((string) $json, true) ?: []) as $pair) {
            if (! is_array($pair) || count($pair) < 2) {
                continue;
            }
            $start = self::clock((string) $pair[0]);
            $end = self::clock((string) $pair[1]);
            if ($start !== null && $end !== null && $end > $start) {
                $minutes += $end - $start;
            }
        }

        return $minutes;
    }

    private static function clock(string $time): ?int
    {
        return preg_match('/^(\d{1,2}):(\d{2})/', trim($time), $m) === 1 ? ((int) $m[1]) * 60 + (int) $m[2] : null;
    }

    /**
     * ⭐ সময়ের দুই ঘড়ি (Tab2-এর review, CO ১৯ ডিসেম্বর ২০২৬): বুকিংয়ের starts_at UTC-তে রাখা, আর created_at/answered_at
     *   অ্যাপের ঘড়িতে (config app.timezone) — সীমা দুটোকে যার যার ঘড়িতে বদলে তবে তুলনা; নাহলে ঢাকার শাখাতেও ৬ ঘণ্টা সরে থাকে।
     */
    private static function utc(CarbonInterface $t): CarbonImmutable
    {
        return CarbonImmutable::instance($t)->utc();
    }

    private static function local(CarbonInterface $t): CarbonImmutable
    {
        return CarbonImmutable::instance($t)->setTimezone((string) config('app.timezone'));
    }

    /**
     * The guest report's rows with the guest's name and public key, read once for the page (company wall).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function named(array $rows): array
    {
        $people = \App\Modules\Customer\Models\Customer::query()->where('company_id', $this->company())
            ->whereIn('id', array_column($rows, 'customer_id'))->get()->keyBy('id');

        return array_map(fn (array $r): array => [...$r,
            'customer' => ($p = $people->get($r['customer_id'])) !== null ? $p->name() : '—',
            'customer_key' => $p?->public_id,
        ], $rows);
    }

    private function company(): int
    {
        return (int) CompanyContext::id();
    }

    /** @param list<int>|null $branches */
    private function appointments(CarbonInterface $from, CarbonInterface $to, ?array $branches): Builder
    {
        return DB::table('bw_appointments as a')->where('a.company_id', $this->company())
            ->whereBetween('a.starts_at', [self::utc($from), self::utc($to)])
            ->when($branches !== null, fn ($q) => $q->whereIn('a.branch_id', $branches));
    }

    /** @param list<int>|null $branches */
    private function lines(CarbonInterface $from, CarbonInterface $to, ?array $branches): Builder
    {
        return DB::table('bw_appointment_lines as l')
            ->join('bw_appointments as a', 'a.id', '=', 'l.appointment_id')
            ->where('l.company_id', $this->company())->where('a.company_id', $this->company())
            ->whereBetween('l.starts_at', [self::utc($from), self::utc($to)])
            ->when($branches !== null, fn ($q) => $q->whereIn('a.branch_id', $branches));
    }

    /**
     * কর্মীর বুকিং-মিনিট — বাতিল/না-আসা/সরানো বাদে।
     *
     * @param  list<int>|null  $branches
     */
    private function bookedMinutes(CarbonInterface $from, CarbonInterface $to, ?array $branches): Builder
    {
        return $this->lines($from, $to, $branches)->whereNotIn('a.state', self::NOT_BUSY)->whereNotNull('l.professional_id')
            ->groupBy('l.professional_id')
            ->selectRaw('l.professional_id AS pro, COALESCE(SUM(TIMESTAMPDIFF(MINUTE, l.starts_at, l.ends_at)), 0) AS minutes');
    }

    /**
     * কর্মীর শিফটের মিনিট, বিরতি বাদে — শিফট DB-র SUM-এ, বিরতি (JSON) প্রতিটা শিফটে গুনে বাদ।
     *
     * @param  list<int>|null  $branches
     * @return array<int, int> professional_id => মিনিট
     */
    private function shiftMinutes(CarbonInterface $from, CarbonInterface $to, ?array $branches): array
    {
        $base = fn () => DB::table('bw_shifts')->where('company_id', $this->company())
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->when($branches !== null, fn ($q) => $q->whereIn('branch_id', $branches));

        $out = $base()->groupBy('professional_id')
            ->selectRaw('professional_id AS pro, COALESCE(SUM(GREATEST(TIME_TO_SEC(TIMEDIFF(`end`, `start`)), 0)), 0) DIV 60 AS minutes')
            ->pluck('minutes', 'pro')->map(fn ($m) => (int) $m)->all();

        foreach ($base()->whereNotNull('breaks')->get(['professional_id', 'breaks']) as $s) {
            $pro = (int) $s->professional_id;
            $out[$pro] = max(0, ($out[$pro] ?? 0) - self::breakMinutes((string) $s->breaks));
        }

        return $out;
    }

    /**
     * বিউটির বিলের আয়, একবারে — সেবা/পণ্য, বিলের সংখ্যা, দিন, কর্মী আর পণ্য ধরে (CO, ১৯ ডিসেম্বর ২০২৬: রিপোর্ট পুরো আয় দেখাবে)।
     * ⓘ বিউটির বিল = বুকিং থেকে, দলের বুকিংয়ের লাইন থেকে, ওয়াক-ইন টোকেন থেকে বা কর্মীসহ লাইন ([[BillLine]]) — কাউন্টারের
     *   প্রতিটা পথ ([[\App\Modules\Beauty\Services\BeautyCheckout]]) এর কোনো একটায় বিল বাঁধে।
     * ⓘ লাইনের আয় = amount − tax, তারপর বিলের মাথার ছাড় (`bill_discount`) লাইনে ভাগ — ভ্যাটের আগের অঙ্কের অনুপাতে, পয়সার বাকি
     *   শেষ লাইনে ([[\App\Modules\Beauty\Commission\BeautyCommissionFeed::spread()]], কমিশনের একই ভাগ)। ভাগটা SQL-এ পয়সা মেলে না,
     *   তাই লাইনগুলো DB থেকে বিল ধরে সারিতে পড়ে (cursor) bcmath-এ।
     * ⓘ কর্মী = লাইনের [[BillLine]]; না থাকলে ০ ("কর্মী অজানা")। সেবা না পণ্য: BillLine-এর kind, না থাকলে inv_products.is_service।
     *
     * @param  list<int>|null  $branches
     * @return array{service: string, product: string, bills: int, daily: array<string, array{service: string, product: string}>,
     *               staff: array<int, array{service: string, product: string}>, products: array<int, string>}
     */
    private function billed(CarbonInterface $from, CarbonInterface $to, ?array $branches): array
    {
        $key = $from->toDateTimeString().'|'.$to->toDateTimeString().'|'.json_encode($branches);
        if (isset($this->billedMemo[$key])) {
            return $this->billedMemo[$key];
        }

        $company = $this->company();
        $out = ['service' => '0.0000', 'product' => '0.0000', 'bills' => 0, 'daily' => [], 'staff' => [], 'products' => []];

        $rows = DB::table('sal_invoice_lines as l')
            ->join('sal_invoices as i', 'i.id', '=', 'l.sales_invoice_id')
            ->join('inv_products as p', 'p.id', '=', 'l.product_id')
            ->leftJoin('bw_bill_lines as bl', function ($j) use ($company): void {
                $j->on('bl.sales_invoice_line_id', '=', 'l.id')->where('bl.company_id', '=', $company);
            })
            ->where('i.company_id', $company)
            ->whereIn('i.status', DocumentStatus::POSTED)
            ->whereBetween('i.trx_date', [$from->toDateString(), $to->toDateString()])
            ->where(fn ($q) => $q
                ->whereIn('i.id', DB::table('bw_appointments')->where('company_id', $company)->whereNotNull('sales_invoice_id')->select('sales_invoice_id'))
                ->orWhereIn('i.id', DB::table('bw_appointment_lines')->where('company_id', $company)->whereNotNull('sales_invoice_id')->select('sales_invoice_id'))
                ->orWhereIn('i.id', DB::table('bw_queue_tickets')->where('company_id', $company)->whereNotNull('sales_invoice_id')->select('sales_invoice_id'))
                ->orWhereIn('i.id', DB::table('bw_bill_lines')->where('company_id', $company)->select('sales_invoice_id')))
            ->when($branches !== null, fn ($q) => $q->whereIn('i.branch_id', $branches))
            ->orderBy('l.sales_invoice_id')->orderBy('l.id')
            ->select(['l.id', 'l.sales_invoice_id', 'l.product_id', 'l.amount', 'l.tax', 'i.trx_date', 'i.bill_discount', 'p.is_service', 'bl.kind', 'bl.professional_id'])
            ->cursor();

        $bill = [];
        $take = function (array $bill) use (&$out): void {
            if ($bill === []) {
                return;
            }
            $cut = BeautyCommissionFeed::spread(bcadd((string) ($bill[0]->bill_discount ?? '0'), '0', 4),
                collect($bill)->mapWithKeys(fn ($l): array => [(int) $l->id => bcsub((string) $l->amount, (string) $l->tax, 4)])->all());
            $out['bills']++;
            foreach ($bill as $l) {
                $net = bcsub(bcsub((string) $l->amount, (string) $l->tax, 4), $cut[(int) $l->id] ?? '0', 4);
                $side = $l->kind === BillLine::PRODUCT ? 'product' : ($l->kind === BillLine::SERVICE ? 'service' : ((int) $l->is_service === 1 ? 'service' : 'product'));
                $day = substr((string) $l->trx_date, 0, 10);
                $pro = $l->professional_id !== null ? (int) $l->professional_id : 0;
                $out[$side] = bcadd($out[$side], $net, 4);
                $out['daily'][$day] ??= ['service' => '0.0000', 'product' => '0.0000'];
                $out['daily'][$day][$side] = bcadd($out['daily'][$day][$side], $net, 4);
                $out['staff'][$pro] ??= ['service' => '0.0000', 'product' => '0.0000'];
                $out['staff'][$pro][$side] = bcadd($out['staff'][$pro][$side], $net, 4);
                $out['products'][(int) $l->product_id] = bcadd($out['products'][(int) $l->product_id] ?? '0', $net, 4);
            }
        };
        foreach ($rows as $row) {
            if ($bill !== [] && (int) $bill[0]->sales_invoice_id !== (int) $row->sales_invoice_id) {
                $take($bill);
                $bill = [];
            }
            $bill[] = $row;
        }
        $take($bill);

        return $this->billedMemo[$key] = $out;
    }
}
