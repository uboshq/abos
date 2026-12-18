<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Print\PaperSize;
use App\Core\Engines\Print\PrintEngine;
use App\Core\Engines\Print\PrintsInItsBranch;
use App\Core\Services\SettingsService;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BillLine;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Services\BeautyReceipt;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * ⭐ বিউটির রসিদ (abos-64) — কাগজ POS-এর নিয়মে: `pos.receipt.paper` (৫৮/৮০ মিমি রোল, বা A5/A4), ঠিকানায় `?paper=` দিলে সেটা;
 *   অচেনা মান → 80mm। শাখার মাথায় ছাপা ([[PrintsInItsBranch]])। ⛔ বিউটির বিল না হলে ৪০৪ (দোকানের অন্য বিল এখানে নয়)।
 */
final class ReceiptController extends Controller
{
    use PrintsInItsBranch;

    public function show(Request $request, SalesInvoice $invoice, PrintEngine $print, SettingsService $settings, BeautyReceipt $receipt): Response
    {
        $id = (int) $invoice->id;
        abort_unless(BillLine::query()->where('sales_invoice_id', $id)->exists() || Appointment::query()->where('sales_invoice_id', $id)->exists()
            || AppointmentLine::query()->where('sales_invoice_id', $id)->exists()
            || QueueTicket::query()->withoutGlobalScope('user-branch')->where('sales_invoice_id', $id)->exists(), 404);

        $own = (string) $settings->get('pos.receipt.paper', PaperSize::THERMAL_80);
        $own = in_array($own, [...PaperSize::receiptRolls(), PaperSize::A5, PaperSize::A4], true) ? $own : PaperSize::THERMAL_80;
        $paper = PaperSize::chosen(PaperSize::fromQuery($request), $own);

        $pdf = $print->render(
            template: 'beauty::print.receipt',
            data: ['title' => __('beauty::foh.receipt.title').' '.$invoice->document_no, ...$receipt->data($invoice)],
            paper: $paper,
        );

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$invoice->document_no.'.pdf"']);
    }
}
