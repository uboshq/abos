<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Commission;

use App\Core\Engines\Commission\CommissionEngine;
use App\Core\Engines\Commission\SaleFacts;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServiceRecipe;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesReturn;

/**
 * ⭐ বিল থেকে কমিশন ইঞ্জিনে ([[CommissionEngine::accrueSale()]]) — বিল পাকা হলেই প্রতিটা সেবার লাইনের পাওনা, ফেরতে উল্টো।
 *   কে করলেন: বুকিংয়ের লাইন (সেবা ধরে, ক্রমে) বা লাইনের টোকেনের কর্মী। ভিত্তি = লাইনের অঙ্ক (ছাড়ের পরে) − ভ্যাট;
 *   মালের খরচ = সেবার রেসিপি × পণ্যের ক্রয়মূল্য (পরিকল্পনায় চালু থাকলে ইঞ্জিন কাটে)।
 * ⓘ খুচরা পণ্যের লাইনে কর্মীর কেবল নাম লেখা থাকে (নম্বর নয়) — সেগুলো এখনো কমিশনে আসে না।
 */
final class BeautyCommissionFeed
{
    public function __construct(private readonly CommissionEngine $engine) {}

    public static function ref(int $invoiceLineId): string
    {
        return 'inv-line:'.$invoiceLineId;
    }

    /** @return int কয়টা সারি বসল */
    public function invoice(SalesInvoice $invoice): int
    {
        $who = $this->whoDidWhat((int) $invoice->id);
        if ($who === []) {
            return 0;
        }
        $made = 0;
        $period = $invoice->trx_date->format('Y-m');
        foreach (SalesInvoiceLine::query()->where('sales_invoice_id', $invoice->id)->orderBy('id')->get() as $line) {
            $next = array_shift($who[(int) $line->product_id]) ?? null;
            if ($next === null || $next['professional_id'] === null) {
                continue;
            }
            $made += $this->engine->accrueSale(new SaleFacts(self::ref((int) $line->id), $invoice->branch_id !== null ? (int) $invoice->branch_id : null, $period,
                'service', $next['service_id'], bcadd((string) $line->amount, '0', 4), '0', bcadd((string) $line->tax, '0', 4),
                [$next['professional_id'] => '100'], $this->materialCost($next['service_id'], (string) $line->qty), bcadd((string) $line->qty, '0', 4)));
        }

        return $made;
    }

    /** ফেরত: প্রতিটা ফেরত লাইনের মূল বিল-লাইনের কমিশন উল্টো, ফেরতের অংশ ধরে। @return int */
    public function salesReturn(SalesReturn $return): int
    {
        $made = 0;
        foreach ($return->lines()->whereNotNull('sales_invoice_line_id')->get() as $r) {
            $original = SalesInvoiceLine::query()->find($r->sales_invoice_line_id);
            if ($original === null || bccomp((string) $original->qty, '0', 4) <= 0) {
                continue;
            }
            $made += $this->engine->reverseSale(self::ref((int) $original->id), 'ret:'.$return->id, bcdiv((string) $r->qty, (string) $original->qty, 6), $return->trx_date->format('Y-m'));
        }

        return $made;
    }

    /** পণ্যের id => [{service_id, professional_id}] — বুকিংয়ের লাইন, নইলে টোকেনের কর্মী। @return array<int, list<array{service_id: int, professional_id: ?int}>> */
    private function whoDidWhat(int $invoiceId): array
    {
        $out = [];
        $booking = Appointment::query()->where('sales_invoice_id', $invoiceId)->first();
        if ($booking !== null) {
            foreach (AppointmentLine::query()->where('appointment_id', $booking->id)->orderBy('starts_at')->get() as $l) {
                $service = Service::query()->find($l->service_id);
                if ($service?->product_id !== null) {
                    $out[(int) $service->product_id][] = ['service_id' => (int) $service->id, 'professional_id' => $l->professional_id !== null ? (int) $l->professional_id : null];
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
                $out[(int) $service->product_id][] = ['service_id' => (int) $service->id, 'professional_id' => (int) $ticket->professional_id];
            }
        }

        return $out;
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
