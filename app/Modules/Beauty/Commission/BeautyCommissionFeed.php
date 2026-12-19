<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Commission;

use App\Core\Engines\Commission\CommissionEngine;
use App\Core\Engines\Commission\SaleFacts;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BillLine;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\PrepaidUse;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServiceRecipe;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesReturn;

/**
 * ⭐ বিল থেকে কমিশন ইঞ্জিনে ([[CommissionEngine::accrueSale()]]) — বিল পাকা হলেই প্রতিটা সেবার লাইনের পাওনা, ফেরতে উল্টো।
 *   কে করলেন: বুকিংয়ের লাইন (সেবা ধরে, ক্রমে; দুজন হলে bw_appointment_line_staff-এর ভাগ) বা লাইনের টোকেনের কর্মী।
 *   ভিত্তি = লাইনের অঙ্ক (লাইনের ছাড়ের পরে) − ভ্যাট − পুরো বিলের ছাড়ের এই লাইনের ভাগ (ভ্যাটের আগের অঙ্কের অনুপাতে, শেষ লাইনে পয়সার বাকি);
 *   মালের খরচ = সেবার রেসিপি × পণ্যের ক্রয়মূল্য (পরিকল্পনায় চালু থাকলে ইঞ্জিন কাটে)।
 * ⓘ পণ্যের লাইনের কর্মী [[BillLine]] থেকে (abos-64, কাউন্টার লেখে) — পণ্যের কমিশনও বিল থেকে।
 */
final class BeautyCommissionFeed
{
    public function __construct(private readonly CommissionEngine $engine) {}

    /** ⓘ এক লাইনের "না" (ভাগ ১০০ নয় ইত্যাদি) বাকি লাইন থামায় না, বিলও নয় — খবর লগে */
    private function quietly(callable $call): int
    {
        try {
            return (int) $call();
        } catch (\App\Core\Engines\Commission\CommissionRefused $e) {
            report($e);

            return 0;
        }
    }

        private const SESSION = 'bwline:';

    private const PACKAGE_PRODUCT = 'bwbill:';

    /**
     * প্যাকেজ থেকে দেওয়া পণ্যের একটা একক উল্টানো হলো — সেই লাইনের কমিশন সেই অংশে উল্টো (উল্টানো মূল্য ÷ মোট কাটা মূল্য), এই মাসে।
     *
     * @return int
     */
    public function packageProductReversed(int $billLineId, int $reversalId, string $value): int
    {
        $total = $this->productPackageValue($billLineId, true);
        if ($total === null) {
            return 0;
        }
        $ratio = bcdiv(ltrim($value, '-'), $total, 6);
        $made = 0;
        foreach (CommissionLine::query()->where('note', self::PACKAGE_PRODUCT.$billLineId)->where('source_ref', 'like', 'inv-line:%')->distinct()->pluck('source_ref') as $ref) {
            if ($this->takenBack((string) $ref, 'ret:') || $this->takenBack((string) $ref, 'cxl:')) {
                continue;
            }
            $made += $this->quietly(fn (): int => $this->engine->reverseSale((string) $ref, 'prepaid-rev:'.$reversalId, $ratio, now()->format('Y-m')));
        }

        return $made;
    }

    /** প্যাকেজ/ওয়ালেটের ব্যবহার উল্টানো হলো — সেই সেশনের কমিশন উল্টো সারিতে, এই মাসে। @return int */
    public function sessionReversed(int $appointmentLineId, int $reversalId): int
    {
        $refs = CommissionLine::query()->where('note', self::SESSION.$appointmentLineId)->where('source_ref', 'like', 'inv-line:%')->distinct()->pluck('source_ref');
        $made = 0;
        foreach ($refs as $ref) {
            // ⓘ বিল ফেরতেই কমিশন আগে ফিরে থাকলে (ফেরত → আগাম উল্টানো → এই ঘোষণা) দ্বিতীয়বার নয়
            if ($this->takenBack((string) $ref, 'ret:') || $this->takenBack((string) $ref, 'cxl:')) {
                continue;
            }
            $made += $this->quietly(fn (): int => $this->engine->reverseSale((string) $ref, 'prepaid-rev:'.$reversalId, '1', now()->format('Y-m')));
        }

        return $made;
    }

    /** এই লাইনের কমিশন `$prefix`-এর পথে আগেই উল্টেছে কি (ফেরত আর আগাম-উল্টানো একই সেশনের কমিশন দুবার কাটে না) */
    private function takenBack(string $ref, string $prefix): bool
    {
        return CommissionLine::query()->where('source_ref', 'like', $prefix.'%@'.$ref)->exists();
    }

    public static function ref(int $invoiceLineId): string
    {
        return 'inv-line:'.$invoiceLineId;
    }

    /**
     * @param  bool  $recount  correction: rows written at nothing are counted again from the same facts, nothing new is added
     *                         ([[CommissionEngine::recountSale()]])
     * @return int কয়টা সারি বসল
     */
    public function invoice(SalesInvoice $invoice, bool $recount = false): int
    {
        $write = fn (SaleFacts $facts): int => $recount ? $this->engine->recountSale($facts) : $this->engine->accrueSale($facts);
        $freeTaken = [];
        // ⓘ কাউন্টার বিলের লাইন নতুন করে লিখলে "কে করলেন" খোলা পড়ে থাকে — আগে আবার বাঁধা (abos-64, idempotent; listener-এর ক্রম যা-ই হোক)
        BillLine::rebind((int) $invoice->id);
        $who = $this->whoDidWhat((int) $invoice->id);
        // ⓘ বিলের লাইন → কর্মী (abos-64-এর [[BillLine]], কাউন্টার লেখে) — সেবা আর পণ্য দুটোই; না থাকলে (পুরনো বিল) বুকিং/টোকেন থেকে
        $owners = BillLine::query()->where('sales_invoice_id', $invoice->id)->get()->keyBy('sales_invoice_line_id');
        if ($who === [] && $owners->isEmpty()) {
            return 0;
        }
        $made = 0;
        $period = $invoice->trx_date->format('Y-m');
        $lines = SalesInvoiceLine::query()->where('sales_invoice_id', $invoice->id)->orderBy('id')->get();
        $billCut = self::spread((string) ($invoice->bill_discount ?? '0'),
            $lines->mapWithKeys(fn (SalesInvoiceLine $l): array => [(int) $l->id => bcsub((string) $l->amount, (string) $l->tax, 4)])->all());
        foreach ($lines as $line) {
            // ⓘ বুকিংয়ের লাইন (সেবা ধরে, ক্রমে) — দুজনের ভাগ এখান থেকে
            $booked = isset($who[(int) $line->product_id]) && $who[(int) $line->product_id] !== [] ? array_shift($who[(int) $line->product_id]) : null;
            $owner = $owners->get($line->id);
            if ($owner !== null && $owner->kind === BillLine::PRODUCT) {
                if ($owner->professional_id !== null) {
                    [$gross, $cut, $vat] = [bcadd((string) $line->amount, '0', 4), $billCut[(int) $line->id] ?? '0', bcadd((string) $line->tax, '0', 4)];
                    // ⭐ প্যাকেজের পণ্য-সারি থেকে দেওয়া (CO ২০ ডিসেম্বর) — সেবার মতোই: বিলের লাইন শূন্য, কমিশন বিক্রির দিনের প্রতি-একক মূল্যে
                    //   (প্যাকেজের খাতায় কাটা অঙ্ক, যেদিন দেওয়া হলো); কাটা না হলে শূন্যে বসানো নয় — "আবার চালাও"-এ কাটলে তখন
                    $package = $owner->prepaid_pick !== null && bccomp($gross, '0', 4) === 0 ? $this->productPackageValue((int) $owner->id) : null;
                    if ($owner->prepaid_pick !== null && bccomp($gross, '0', 4) === 0 && $package === null) {
                        continue;
                    }
                    if ($package !== null) {
                        [$gross, $cut, $vat] = [$package, '0', '0'];
                    }
                    $made += $this->quietly(fn (): int => $write(new SaleFacts(self::ref((int) $line->id), $invoice->branch_id !== null ? (int) $invoice->branch_id : null,
                        $period, 'product', (int) $line->product_id, $gross, $cut, $vat,
                        [(int) $owner->professional_id => '100'], '0', bcadd((string) $line->qty, '0', 4), $package !== null)));
                    if ($package !== null) {
                        // ⓘ চিহ্ন — একটা একক উল্টালে ([[packageProductReversed()]]) এই সারিগুলো খুঁজে উল্টো সারি
                        CommissionLine::query()->where('source_ref', self::ref((int) $line->id))->whereNull('note')->update(['note' => self::PACKAGE_PRODUCT.$owner->id]);
                    }
                }

                continue;
            }
            $shares = $booked['shares'] ?? [];
            if ($shares === [] && $owner?->professional_id !== null) {
                $shares = [(int) $owner->professional_id => '100'];
            }
            $serviceId = $booked['service_id'] ?? (int) (Service::query()->where('product_id', $line->product_id)->value('id') ?? 0);
            // ⓘ সেবা নয় (সার্ভিস চার্জ) বা কারো কাজ নয় — কমিশন নেই
            if ($shares === [] || $serviceId === 0) {
                continue;
            }
            // ⓘ প্যাকেজ/ওয়ালেট থেকে দেওয়া সেবা — বিলের লাইন শূন্য, কমিশন সেশনের মূল্যে (CO ১৯ ডিসেম্বর; ভ্যাট প্যাকেজ বিক্রিতেই)
            [$gross, $vat] = [bcadd((string) $line->amount, '0', 4), bcadd((string) $line->tax, '0', 4)];
            $session = bccomp($gross, '0', 4) === 0 && isset($booked['appointment_line_id']) ? $this->sessionValue($booked['appointment_line_id']) : null;
            if ($session !== null) {
                [$gross, $vat] = [$session, '0'];
            } elseif (bccomp($gross, '0', 4) === 0 && ($booked['prepaid'] ?? false)) {
                // ⓘ প্যাকেজ/ওয়ালেট বাছা কিন্তু কাটা হয়নি (বিলের লাইন মেলেনি বা ইঞ্জিন দেয়নি) — শূন্যে কমিশন বসানো নয়; "আবার চালাও"-এ
                //   কাটা হলে [[\App\Modules\Beauty\Services\BeautyCheckout::retry()]] আবার ডাকে, তখন সেশনের মূল্যে (Tab2-এর review)
                continue;
            }
            // a member's free session: the bill line is nothing, the commission is on what the membership gave (the service's
            // price, or the plan's member rate) - the person did the work (Abos CO, 19 Dec 2026)
            $free = $session === null && bccomp($gross, '0', 4) === 0 ? $this->freeSessionValue((int) $invoice->id, $serviceId, $booked['appointment_line_id'] ?? null, $freeTaken) : null;
            if ($free !== null) {
                [$gross, $vat] = [$free, '0'];
            }
            $made += $this->quietly(fn (): int => $write(new SaleFacts(self::ref((int) $line->id), $invoice->branch_id !== null ? (int) $invoice->branch_id : null, $period,
                'service', $serviceId, $gross, $billCut[(int) $line->id] ?? '0', $vat,
                $shares, $this->materialCost($serviceId, (string) $line->qty), bcadd((string) $line->qty, '0', 4), $session !== null || $free !== null)));
            if ($session !== null) {
                // ⓘ সেশনের চিহ্ন — প্যাকেজের ব্যবহার উল্টালে ([[sessionReversed()]]) এই সারিগুলো খুঁজে উল্টো সারি
                CommissionLine::query()->where('source_ref', self::ref((int) $line->id))->whereNull('note')->update(['note' => self::SESSION.$booked['appointment_line_id']]);
            }
        }

        return $made;
    }

    /** ফেরত: প্রতিটা ফেরত লাইনের মূল বিল-লাইনের কমিশন উল্টো, ফেরতের অংশ ধরে। @return int */
    public function salesReturn(SalesReturn $return): int
    {
        $made = 0;
        foreach ($return->lines()->whereNotNull('sales_invoice_line_id')->get() as $r) {
            $original = SalesInvoiceLine::query()->find($r->sales_invoice_line_id);
            if ($original === null || bccomp((string) $original->qty, '0', 4) <= 0 || $this->takenBack(self::ref((int) $original->id), 'prepaid-rev:')) {
                continue;
            }
            $made += $this->engine->reverseSale(self::ref((int) $original->id), 'ret:'.$return->id, bcdiv((string) $r->qty, (string) $original->qty, 6), $return->trx_date->format('Y-m'));
        }

        return $made;
    }

    /**
     * The whole bill was cancelled: every line's commission is turned back in full, once ('cxl:' rows); a line already
     * turned back by a package reversal is left alone (Abos CO, 19 Dec 2026). @return int
     */
    public function cancelled(int $invoiceId, string $period): int
    {
        $made = 0;
        foreach (SalesInvoiceLine::query()->where('sales_invoice_id', $invoiceId)->orderBy('id')->pluck('id') as $lineId) {
            $ref = self::ref((int) $lineId);
            if ($this->takenBack($ref, 'cxl:') || $this->takenBack($ref, 'prepaid-rev:')) {
                continue;
            }
            $made += $this->engine->reverseSale($ref, 'cxl:'.$invoiceId, '1', $period);
        }

        return $made;
    }

    /**
     * পুরো বিলের ছাড় লাইনে ভাগ — ভারের অনুপাতে, bcmath, শেষ লাইনে পয়সার বাকি (যোগ ঠিক ছাড়ের সমান)।
     *
     * @param  array<int, string>  $weights  লাইন id => ভার (ভ্যাটের আগের অঙ্ক)
     * @return array<int, string>
     */
    public static function spread(string $amount, array $weights): array
    {
        $weights = array_filter($weights, fn (string $w): bool => bccomp($w, '0', 4) > 0);
        $all = array_reduce($weights, fn (string $s, string $w): string => bcadd($s, $w, 4), '0');
        if (bccomp($amount, '0', 4) <= 0 || bccomp($all, '0', 4) <= 0) {
            return [];
        }
        $out = [];
        $left = bcadd($amount, '0', 4);
        $ids = array_keys($weights);
        foreach ($ids as $i => $id) {
            $share = $i === count($ids) - 1 ? $left : bcadd(bcdiv(bcmul($amount, $weights[$id], 8), $all, 8), '0', 2);
            $left = bcsub($left, $share, 4);
            $out[$id] = $share;
        }

        return $out;
    }

    /** পণ্যের id => [{service_id, shares}] — বুকিংয়ের লাইন, নইলে টোকেনের কর্মী। @return array<int, list<array{service_id: int, shares: array<int, string>}>> */
    private function whoDidWhat(int $invoiceId): array
    {
        $out = [];
        // ⓘ দলের বুকিংয়ে অতিথি ধরে ভাগ করা বিল (abos-64): লাইন নিজের বিল জানে; না জানলে পুরোনো পথ — বুকিংয়ের বিল
        $billed = AppointmentLine::query()->where('sales_invoice_id', $invoiceId)->orderBy('starts_at')->get();
        $booking = $billed->isEmpty() ? Appointment::query()->where('sales_invoice_id', $invoiceId)->first() : null;
        if ($booking !== null || $billed->isNotEmpty()) {
            foreach ($billed->isNotEmpty() ? $billed : AppointmentLine::query()->where('appointment_id', $booking->id)->orderBy('starts_at')->get() as $l) {
                $service = Service::query()->find($l->service_id);
                if ($service?->product_id !== null) {
                    $out[(int) $service->product_id][] = ['service_id' => (int) $service->id, 'appointment_line_id' => (int) $l->id, 'prepaid' => $l->prepaid_pick !== null, 'shares' => collect($l->shares())->mapWithKeys(fn (array $x): array => [$x['professional_id'] => bcadd($x['share_percent'], '0', 4)])->all()];
                }
            }

            return $out;
        }
        $ticket = QueueTicket::acrossBranches()->where('sales_invoice_id', $invoiceId)->first();
        if ($ticket === null || $ticket->professional_id === null) {
            return [];
        }
        $products = SalesInvoiceLine::query()->where('sales_invoice_id', $invoiceId)->pluck('product_id')->map(fn ($id): int => (int) $id)->unique()->all();
        foreach (Service::query()->whereIn('product_id', $products)->get(['id', 'product_id']) as $service) {
            $count = SalesInvoiceLine::query()->where('sales_invoice_id', $invoiceId)->where('product_id', $service->product_id)->count();
            for ($i = 0; $i < $count; $i++) {
                $out[(int) $service->product_id][] = ['service_id' => (int) $service->id, 'shares' => [(int) $ticket->professional_id => '100']];
            }
        }

        return $out;
    }

    /**
     * The value a membership's free session gave on this bill (amount_off of its FREE use): by the booking line, or for a
     * walk-in the next unused FREE use of that service on the bill; null when none. @param list<int> $taken uses already counted
     */
    private function freeSessionValue(int $invoiceId, int $serviceId, ?int $appointmentLineId, array &$taken): ?string
    {
        $use = \App\Modules\Beauty\Models\MembershipBenefitUse::query()->where('kind', \App\Modules\Beauty\Models\MembershipBenefitUse::FREE)
            ->when($appointmentLineId !== null, fn ($q) => $q->where('appointment_line_id', $appointmentLineId),
                fn ($q) => $q->where('sales_invoice_id', $invoiceId)->where('service_id', $serviceId)->whereNotIn('id', $taken === [] ? [0] : $taken))
            ->orderBy('id')->first(['id', 'amount_off']);
        if ($use === null) {
            return null;
        }
        $taken[] = (int) $use->id;
        $value = bcadd((string) $use->amount_off, '0', 4);

        return bccomp($value, '0', 4) > 0 ? $value : null;
    }

    /** বুকিং-লাইনের আগাম ব্যবহারের মূল্য (PrepaidEngine লাইন ধরে একবারই লেখে, চাবি bwline:<id>); উল্টানো হলে বা না থাকলে null */
    private function sessionValue(int $appointmentLineId): ?string
    {
        $use = PrepaidUse::query()->where('source_type', 'beauty_appointment_line')->where('source_id', $appointmentLineId)
            ->whereNull('reversal_of')->where('reason', \App\Core\Engines\Prepaid\UseLine::USE)->orderBy('id')->first(['id', 'value']);
        if ($use === null || PrepaidUse::query()->where('reversal_of', $use->id)->exists()) {
            return null;
        }
        $value = bcadd(ltrim((string) $use->value, '-'), '0', 4);

        return bccomp($value, '0', 4) > 0 ? $value : null;
    }

    /**
     * প্যাকেজ থেকে দেওয়া পণ্যের লাইনের কাটা মূল্য — এককপ্রতি ব্যবহারের যোগ (চাবি `bwbill:<সারি>:<k>`, [[\App\Modules\Beauty\Services\BeautyCheckout::settle()]]);
     *   উল্টানো একক বাদ (`$withReversed` দিলে বাদ নয় — উল্টানোর অনুপাতের জন্য); কিছু না থাকলে null.
     */
    private function productPackageValue(int $billLineId, bool $withReversed = false): ?string
    {
        $uses = PrepaidUse::query()->where('source_type', 'beauty_bill_line')->where('source_id', $billLineId)
            ->where('reason', \App\Core\Engines\Prepaid\UseLine::USE)->whereNull('reversal_of')->get(['id', 'value']);
        $sum = '0';
        foreach ($uses as $use) {
            if (! $withReversed && PrepaidUse::query()->where('reversal_of', $use->id)->exists()) {
                continue;
            }
            $sum = bcadd($sum, ltrim((string) $use->value, '-'), 4);
        }

        return bccomp($sum, '0', 4) > 0 ? $sum : null;
    }

    /** রেসিপির মাল × ক্রয়মূল্য × কয়টা কাজ */
    private function materialCost(int $serviceId, string $qty): string
    {
        $cost = '0';
        foreach (ServiceRecipe::query()->where('service_id', $serviceId)->get(['product_id', 'qty']) as $r) {
            $price = (string) (Product::query()->whereKey($r->product_id)->value('purchase_price') ?? '0');
            $cost = bcadd($cost, bcmul((string) $r->qty, $price, 4), 4);
        }

        return bcmul($cost, is_numeric($qty) ? $qty : '1', 4);
    }
}
