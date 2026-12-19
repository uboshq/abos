<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Prepaid;

use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Engines\Prepaid\PrepaidRefused;
use App\Core\Engines\Prepaid\UseLine;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BillLine;
use App\Modules\Beauty\Models\PrepaidUse;
use App\Modules\Sales\Models\SalesReturn;

/**
 * ⭐ বিল ফেরত হলে আগাম থেকে দেওয়া সেবা ফেরে (abos-64-এর review, CO ১৯ ডিসেম্বর ২০২৬) — প্যাকেজের সেশন বা ওয়ালেটের টাকা
 *   ফেরে, আয়ের ভাউচার উল্টায়: [[PrepaidEngine::reverse()]] (একবারই — একটা ব্যবহার একবারই ফেরে)।
 *
 * ⓘ বিলের লাইন ↔ বুকিংয়ের লাইন: `bw_bill_lines.appointment_line_id` — চেকআউট প্রতিটা বুকিং-লাইনের নিজের সারি রাখে
 *   (abos-64-এর 255238e5d)। ⛔ আগে ক্রমে জোড়া হত — কাউন্টারে লাইনের ক্রম বদলালে ভুল সেশন ফিরত (CO, ১৯ ডিসেম্বর ২০২৬)।
 *   সারি না থাকলে (পুরনো বিল) জোড়া নয় — ভুল সেবা ফেরানোর চেয়ে না-ফেরানো ভালো, খবর ডেস্কে হাতে।
 * ⓘ ফেরত-লাইন মূল বিলের লাইন না জানলে: সেই পণ্যের আগাম-দেওয়া লাইন (পণ্য বিলের সারি থেকে), ফেরতের পরিমাণ যতটা।
 * ⓘ জিনিস বন্ধ বা মেয়াদ-পেরোনো হলে ইঞ্জিন নিজে টাকা অন্যান্য আয়ে নেয়, জিনিস খোলে না।
 */
final class PrepaidReturns
{
    public const SOURCE = 'beauty_appointment_line';

    public function __construct(private readonly PrepaidEngine $engine) {}

    /** @return int কয়টা ব্যবহার ফিরল */
    public function salesReturn(SalesReturn $return): int
    {
        if ($return->sales_invoice_id === null) {
            return 0;
        }

        $invoiceId = (int) $return->sales_invoice_id;
        $booked = AppointmentLine::query()->where('sales_invoice_id', $invoiceId)->orderBy('starts_at')->orderBy('id')
            ->get(['id', 'service_id', 'prepaid_pick'])->keyBy('id');
        if ($booked->whereNotNull('prepaid_pick')->isEmpty()) {
            return 0;
        }

        // ⭐ বিলের সারি থেকে সরাসরি — বিলের লাইন => বুকিংয়ের লাইন, আর বুকিংয়ের লাইনের পণ্য
        $byInvoiceLine = [];
        $productOf = [];
        foreach (BillLine::query()->where('sales_invoice_id', $invoiceId)->whereNotNull('appointment_line_id')
            ->get(['sales_invoice_line_id', 'appointment_line_id', 'product_id']) as $row) {
            $line = $booked->get((int) $row->appointment_line_id);
            if ($line !== null) {
                $byInvoiceLine[(int) $row->sales_invoice_line_id] = $line;
                $productOf[(int) $line->id] = (int) $row->product_id;
            }
        }

        $targets = [];
        $loose = $booked->whereNotNull('prepaid_pick')->values()->all();
        foreach ($return->lines()->get() as $r) {
            if ($r->sales_invoice_line_id !== null) {
                $line = $byInvoiceLine[(int) $r->sales_invoice_line_id] ?? null;
                if ($line !== null && $line->prepaid_pick !== null) {
                    $targets[(int) $line->id] = $line;
                }

                continue;
            }
            $want = max(0, (int) bcadd((string) $r->qty, '0', 0));
            foreach ($loose as $k => $line) {
                if ($want > 0 && ! isset($targets[(int) $line->id]) && ($productOf[(int) $line->id] ?? 0) === (int) $r->product_id) {
                    $targets[(int) $line->id] = $line;
                    unset($loose[$k]);
                    $want--;
                }
            }
        }

        $made = 0;
        $why = __('beauty::prepaid.returned_with', ['no' => (string) $return->document_no]);
        foreach (array_keys($targets) as $lineId) {
            $use = PrepaidUse::query()->where('source_type', self::SOURCE)->where('source_id', $lineId)->where('reason', UseLine::USE)->orderBy('id')->value('id');
            if ($use === null) {
                continue;
            }
            try {
                $this->engine->reverse((int) $use, $why, auth()->id());
                $made++;
            } catch (PrepaidRefused $e) {
                // ⓘ already_reversed — একই ফেরত দুবার এলে (বা আগেই হাতে ফেরানো) দ্বিতীয়বার কিছু নয়
                if ($e->reason !== 'already_reversed') {
                    throw $e;
                }
            }
        }

        return $made;
    }

    /**
     * The whole bill was cancelled: every session or wallet amount it took comes back - the booking lines' picks and the
     * products taken from a package on their own bill rows - each once ([[PrepaidEngine::reverse()]]).
     *
     * @return int how many uses came back
     */
    public function cancelled(int $invoiceId, string $paperNo): int
    {
        $lines = AppointmentLine::query()->where('sales_invoice_id', $invoiceId)->whereNotNull('prepaid_pick')->pluck('id')->all();
        $rows = BillLine::query()->where('sales_invoice_id', $invoiceId)->whereNotNull('prepaid_pick')->pluck('id')->all();
        $uses = PrepaidUse::query()->where('reason', UseLine::USE)
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('source_type', self::SOURCE)->whereIn('source_id', $lines ?: [0]))
                ->orWhere(fn ($q) => $q->where('source_type', 'beauty_bill_line')->whereIn('source_id', $rows ?: [0])))
            ->orderBy('id')->pluck('id');

        $made = 0;
        $why = __('beauty::prepaid.returned_with', ['no' => $paperNo]);
        foreach ($uses as $use) {
            try {
                $this->engine->reverse((int) $use, $why, auth()->id());
                $made++;
            } catch (PrepaidRefused $e) {
                if ($e->reason !== 'already_reversed') {
                    throw $e;
                }
            }
        }

        return $made;
    }
}
