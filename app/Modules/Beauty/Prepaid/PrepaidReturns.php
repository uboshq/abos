<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Prepaid;

use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Engines\Prepaid\PrepaidRefused;
use App\Core\Engines\Prepaid\UseLine;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\PrepaidUse;
use App\Modules\Beauty\Models\Service;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesReturn;

/**
 * ⭐ বিল ফেরত হলে আগাম থেকে দেওয়া সেবা ফেরে (abos-64-এর review, CO ১৯ ডিসেম্বর ২০২৬) — প্যাকেজের সেশন বা ওয়ালেটের টাকা
 *   ফেরে, আয়ের ভাউচার উল্টায়: [[PrepaidEngine::reverse()]] (একবারই — একটা ব্যবহার একবারই ফেরে)।
 *
 * ⓘ বিলের লাইন ↔ বুকিংয়ের লাইন: চেকআউট সেবার লাইনগুলো বুকিংয়ের লাইনের ক্রমেই প্রথমে বসায় (`BeautyCheckout::billBooking`),
 *   তাই ক্রমে জোড়া, পণ্য মিলিয়ে; না মিললে জোড়া নয় (ভুল সেবা ফেরানোর চেয়ে না-ফেরানো ভালো, খবর ডেস্কে হাতে)।
 * ⓘ ফেরত-লাইন মূল বিলের লাইন না জানলে: সেই পণ্যের আগাম-দেওয়া লাইন, ক্রমে, ফেরতের পরিমাণ যতটা।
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
        $booked = AppointmentLine::query()->where('sales_invoice_id', $invoiceId)->orderBy('starts_at')->orderBy('id')->get(['id', 'service_id', 'prepaid_pick']);
        if ($booked->whereNotNull('prepaid_pick')->isEmpty()) {
            return 0;
        }

        $billLines = SalesInvoiceLine::query()->where('sales_invoice_id', $invoiceId)->orderBy('line_no')->orderBy('id')->get(['id', 'product_id'])->values();
        $byInvoiceLine = [];
        $productOf = [];
        foreach ($booked->values() as $i => $line) {
            $productOf[(int) $line->id] = (int) Service::query()->whereKey($line->service_id)->value('product_id');
            $row = $billLines->get($i);
            if ($row !== null && (int) $row->product_id === $productOf[(int) $line->id]) {
                $byInvoiceLine[(int) $row->id] = $line;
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
}
