<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Engines\Print\PaperSize;
use App\Core\Engines\Print\PrintEngine;
use App\Modules\Commerce\Models\OnlineOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * ⭐ E7 (4 Jan 2028) — উপহারের রসিদ: দাম ছাড়া, পণ্য, পরিমাণ আর বার্তা (Shopify/Amazon "gift receipt"-এর মতো)।
 * কর্মী অর্ডারের পাতা থেকে ছাপেন; অনুমতি commerce.view (রুটের গোষ্ঠী)।
 * ⛔ হেডারের শাখার বাইরের অর্ডার নয় ([[OnlineOrder::scopeInViewedBranch()]]); উপহার নয় এমন অর্ডারেও নয়।
 */
final class GiftReceiptController
{
    public function show(Request $request, OnlineOrder $order, PrintEngine $print): Response
    {
        abort_unless(OnlineOrder::query()->inViewedBranch()->whereKey($order->id)->exists(), 404);
        abort_unless($order->is_gift, 404);

        $order->load(['storefront', 'salesOrder.lines.product']);
        $no = (string) ($order->salesOrder?->document_no ?? $order->id);

        $pdf = $print->render(
            template: 'commerce::order.gift-receipt',
            data: ['title' => __('commerce::gift.receipt').' '.$no, 'order' => $order, 'no' => $no],
            paper: PaperSize::chosen(PaperSize::fromQuery($request), PaperSize::A5),
        );

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="gift-'.$no.'.pdf"']);
    }
}
