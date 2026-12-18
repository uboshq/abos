<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Reports;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\UseLine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Modules\Beauty\Models\BackbarUse;
use App\Modules\Beauty\Models\BillLine;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটি B5 — রিপোর্টের সব অঙ্ক (CO, ১৯ ডিসেম্বর ২০২৬): ড্যাশবোর্ড, কর্মী ধরে, সেবা ধরে, প্যাকেজ/ওয়ালেটের দায় আর breakage।
 * ⛔ সব টাকা DB-র SUM দিয়ে, প্রতিটা প্রশ্নে company_id; শাখা = দেয়ালের ভেতরের তালিকা (`null` মানে কোম্পানির সব)।
 * ⓘ আয় = বিউটির বিল (বুকিং থেকে বিল [[\App\Modules\Beauty\Services\BeautyCheckout]] বা কর্মীসহ লাইন [[BillLine]]) — পাকা বিল
 *   (DocumentStatus::POSTED), লাইনের অঙ্ক থেকে ভ্যাট বাদ (amount − tax; ভেতরের ভ্যাটেও amount-এ ভ্যাট ভেতরে)। পণ্য/সেবা চেনা
 *   inv_products.is_service দিয়ে। প্যাকেজ-ওয়ালেট-সদস্যপদ থেকে যে আয় সেবার দিন স্বীকৃত হল ([[\App\Core\Engines\Prepaid\PrepaidEngine]]),
 *   তা আলাদা ঘরে — বিলে ওই লাইনের দর ০, তাই দুবার গোনা হয় না।
 * ⓘ শতাংশগুলো (ব্যস্ততা, না-আসা ইত্যাদি) গোনার ভাগ, টাকা নয় — বিসিম্যাথে এক দশমিকে।
 */
final class BeautyReports
{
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

        $money = $this->billLines($from, $to, $branches)->selectRaw(
            'COALESCE(SUM(CASE WHEN p.is_service = 1 THEN l.amount - l.tax ELSE 0 END), 0) AS service,'
            .' COALESCE(SUM(CASE WHEN p.is_service = 1 THEN 0 ELSE l.amount - l.tax END), 0) AS product,'
            .' COUNT(DISTINCT i.id) AS bills',
        )->first();

        $prepaid = (string) DB::table('bw_prepaid_uses')->where('company_id', $company)
            ->whereIn('reason', [UseLine::USE, UseLine::REVERSAL, UseLine::ACCRUAL])
            ->whereBetween('created_at', [$from, $to])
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
                [...self::SERVED, $from->toDateTimeString(), ...self::SERVED])
            ->first();

        $busy = $this->bookedMinutes($from, $to, $branches)->get()->sum(fn ($r) => (int) $r->minutes);
        $shift = array_sum($this->shiftMinutes($from, $to, $branches));

        $service = bcadd((string) ($money->service ?? '0'), '0', 4);
        $product = bcadd((string) ($money->product ?? '0'), '0', 4);
        $billed = bcadd($service, $product, 4);
        $bills = (int) ($money->bills ?? 0);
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

        $money = $this->billLines($from, $to, $branches)
            ->join('bw_bill_lines as bl', 'bl.sales_invoice_line_id', '=', 'l.id')
            ->where('bl.company_id', $company)
            ->groupBy('bl.professional_id')
            ->selectRaw('bl.professional_id AS pro,'
                .' COALESCE(SUM(CASE WHEN bl.kind = ? THEN l.amount - l.tax ELSE 0 END), 0) AS product,'
                .' COALESCE(SUM(CASE WHEN bl.kind = ? THEN 0 ELSE l.amount - l.tax END), 0) AS service', [BillLine::PRODUCT, BillLine::PRODUCT])
            ->get()->keyBy('pro');

        $done = $this->lines($from, $to, $branches)->whereIn('a.state', self::SERVED)->whereNotNull('l.professional_id')
            ->groupBy('l.professional_id')->selectRaw('l.professional_id AS pro, COUNT(*) AS services')->pluck('services', 'pro');

        $busy = $this->bookedMinutes($from, $to, $branches)->pluck('minutes', 'pro');
        $shift = $this->shiftMinutes($from, $to, $branches);

        $stars = DB::table('bw_reviews as r')
            ->join('bw_appointment_lines as l', 'l.appointment_id', '=', 'r.appointment_id')
            ->where('r.company_id', $company)->where('l.company_id', $company)
            ->whereNotNull('r.rating')->whereNotNull('l.professional_id')
            ->whereBetween('r.answered_at', [$from, $to])
            ->when($branches !== null, fn ($q) => $q->whereIn('r.branch_id', $branches))
            ->groupBy('l.professional_id')
            ->selectRaw('l.professional_id AS pro, AVG(r.rating) AS stars, COUNT(DISTINCT r.id) AS reviews')
            ->get()->keyBy('pro');

        $ids = collect([...$money->keys(), ...$done->keys(), ...$busy->keys(), ...array_keys($shift), ...$stars->keys()])
            ->map(fn ($id) => (int) $id)->unique()->values()->all();

        $names = DB::table('bw_professionals')->where('company_id', $company)->whereIn('id', $ids)->pluck('display_name', 'id');

        $rows = [];
        foreach ($ids as $id) {
            $service = bcadd((string) ($money[$id]->service ?? '0'), '0', 4);
            $product = bcadd((string) ($money[$id]->product ?? '0'), '0', 4);
            $total = bcadd($service, $product, 4);
            $rows[] = [
                'id' => $id,
                'name' => (string) ($names[$id] ?? '#'.$id),
                'service' => $service,
                'product' => $product,
                'revenue' => $total,
                'services' => (int) ($done[$id] ?? 0),
                'retail_ratio' => bccomp($total, '0', 4) > 0 ? bcdiv(bcmul($product, '100', 4), $total, 1) : '0.0',
                'busy_minutes' => (int) ($busy[$id] ?? 0),
                'shift_minutes' => (int) ($shift[$id] ?? 0),
                'utilisation' => self::percent((int) ($busy[$id] ?? 0), (int) ($shift[$id] ?? 0)),
                'stars' => isset($stars[$id]) ? number_format((float) $stars[$id]->stars, 1, '.', '') : null,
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

        $billed = $this->billLines($from, $to, $branches)
            ->join('bw_services as s', function ($j) use ($company): void {
                $j->on('s.product_id', '=', 'l.product_id')->where('s.company_id', '=', $company);
            })
            ->groupBy('s.id')
            ->selectRaw('s.id AS service, COALESCE(SUM(l.amount - l.tax), 0) AS revenue')
            ->pluck('revenue', 'service');

        $prepaid = DB::table('bw_prepaid_uses')->where('company_id', $company)
            ->whereIn('reason', [UseLine::USE, UseLine::REVERSAL])->whereNotNull('service_id')
            ->whereBetween('created_at', [$from, $to])
            ->when($branches !== null, fn ($q) => $q->whereIn('revenue_branch_id', $branches))
            ->groupBy('service_id')->selectRaw('service_id AS service, SUM(value) AS value')->pluck('value', 'service');

        $cost = DB::table('bw_backbar_uses as u')
            ->join('bw_appointment_lines as l', 'l.id', '=', 'u.appointment_line_id')
            ->where('u.company_id', $company)->where('l.company_id', $company)
            ->where('u.state', '<>', BackbarUse::RETURNED)
            ->whereBetween('u.created_at', [$from, $to])
            ->when($branches !== null, fn ($q) => $q->whereIn('u.branch_id', $branches))
            ->groupBy('l.service_id')
            ->selectRaw('l.service_id AS service, COALESCE(SUM(u.qty * u.unit_cost), 0) AS cost')
            ->pluck('cost', 'service');

        $ids = collect([...$done->keys(), ...$billed->keys(), ...$prepaid->keys(), ...$cost->keys()])
            ->map(fn ($id) => (int) $id)->unique()->values()->all();

        $services = DB::table('bw_services')->where('company_id', $company)->whereIn('id', $ids)->get(['id', 'name_en', 'name_bn'])->keyBy('id');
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
                'name' => $s === null ? '#'.$id : (string) (($bn && filled($s->name_bn)) ? $s->name_bn : $s->name_en),
                'done' => $count,
                'revenue' => $revenue,
                'minutes' => isset($done[$id]) ? (int) round((float) $done[$id]->minutes) : 0,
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
            ->whereBetween('created_at', [$from, $to])
            ->when($branches !== null, fn ($q) => $q->whereIn('revenue_branch_id', $branches))
            ->groupBy('holding_kind')
            ->selectRaw('holding_kind AS kind,'
                .' COALESCE(SUM(CASE WHEN reason IN (?, ?, ?) THEN value ELSE 0 END), 0) AS used,'
                .' COALESCE(SUM(CASE WHEN reason = ? THEN value ELSE 0 END), 0) AS breakage',
                [UseLine::USE, UseLine::REVERSAL, UseLine::ACCRUAL, UseLine::BREAKAGE])
            ->get()->keyBy('kind');

        $sold = DB::table('bw_prepaid_sales')->where('company_id', $company)
            ->whereBetween('created_at', [$from, $to])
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
        $byDay = $this->billLines($from, $to, $branches)->groupBy('i.trx_date')
            ->selectRaw('i.trx_date AS day,'
                .' COALESCE(SUM(CASE WHEN p.is_service = 1 THEN l.amount - l.tax ELSE 0 END), 0) AS service,'
                .' COALESCE(SUM(CASE WHEN p.is_service = 1 THEN 0 ELSE l.amount - l.tax END), 0) AS product')
            ->get()->keyBy(fn ($r) => substr((string) $r->day, 0, 10));

        $out = [];
        for ($d = $from->copy()->startOfDay(); $d->lte($to); $d = $d->addDay()) {
            $row = $byDay[$d->toDateString()] ?? null;
            $out[$d->toDateString()] = [
                'service' => bcadd((string) ($row->service ?? '0'), '0', 4),
                'product' => bcadd((string) ($row->product ?? '0'), '0', 4),
            ];
        }

        return $out;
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

    private function company(): int
    {
        return (int) CompanyContext::id();
    }

    /** @param list<int>|null $branches */
    private function appointments(CarbonInterface $from, CarbonInterface $to, ?array $branches): Builder
    {
        return DB::table('bw_appointments as a')->where('a.company_id', $this->company())
            ->whereBetween('a.starts_at', [$from, $to])
            ->when($branches !== null, fn ($q) => $q->whereIn('a.branch_id', $branches));
    }

    /** @param list<int>|null $branches */
    private function lines(CarbonInterface $from, CarbonInterface $to, ?array $branches): Builder
    {
        return DB::table('bw_appointment_lines as l')
            ->join('bw_appointments as a', 'a.id', '=', 'l.appointment_id')
            ->where('l.company_id', $this->company())->where('a.company_id', $this->company())
            ->whereBetween('l.starts_at', [$from, $to])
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
     * বিউটির বিলের লাইন — পাকা বিল, তারিখ আর শাখার ভেতরে; বিলটা বুকিং থেকে বা কর্মীসহ লাইনে বিউটির।
     *
     * @param  list<int>|null  $branches
     */
    private function billLines(CarbonInterface $from, CarbonInterface $to, ?array $branches): Builder
    {
        $company = $this->company();
        // ⓘ UNION নয় — `IN ((…) UNION (…))` সব MySQL-এ চলে না; দুটো IN, OR দিয়ে
        $fromBookings = DB::table('bw_appointments')->where('company_id', $company)->whereNotNull('sales_invoice_id')->select('sales_invoice_id');
        $withStaff = DB::table('bw_bill_lines')->where('company_id', $company)->select('sales_invoice_id');

        return DB::table('sal_invoice_lines as l')
            ->join('sal_invoices as i', 'i.id', '=', 'l.sales_invoice_id')
            ->join('inv_products as p', 'p.id', '=', 'l.product_id')
            ->where('i.company_id', $company)
            ->whereIn('i.status', DocumentStatus::POSTED)
            ->whereBetween('i.trx_date', [$from->toDateString(), $to->toDateString()])
            ->where(fn ($q) => $q->whereIn('i.id', $fromBookings)->orWhereIn('i.id', $withStaff))
            ->when($branches !== null, fn ($q) => $q->whereIn('i.branch_id', $branches));
    }
}
