<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ বদলের পর্দা (নমুনা v2 s3) — গ্রাহকের দেওয়া ফোনের IMEI আমাদের খাতায় আছে কি না: আমাদের বিক্রি হলে মূল বিল, তারিখ, দাম
 *   আর মডেল; না থাকলে "বাইরের কেনা" (মালিক, ১৮ ডিসেম্বর ২০২৬: "স্যাম্পলের সাথে প্রত্যেকটা ডিজাইন … সেম")।
 * ⓘ কেবল পড়া — কিছু লেখে না। ⛔ দাম ও নিয়মের আসল যাচাই জমার সময় সার্ভারে ([[TradeInService::assertCanTakeIn()]])।
 * ⛔ আমাদের মজুদে থাকা পিস (in_stock/in_qc …) গ্রাহকের হতে পারে না — `in_stock` সংকেত, পর্দা লাল দেখায়।
 */
final class CounterTradeLookupController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('can:sales.pos')];
    }

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['imei' => ['required', 'string', 'min:6', 'max:80']]);

        $piece = SerialNumber::query()->numbered($data['imei'])->with('product:id,name_en,name_bn,code,used_twin_of')->latest('id')->first();
        if ($piece === null) {
            return response()->json(['found' => false]);
        }

        $product = $piece->product;
        // ⓘ পুরনো-জোড়া পণ্যের পিস হলে মডেল = তার নতুন জোড়া (বদলের মডেল তালিকায় কেবল নতুন মডেল)
        $modelId = $product?->used_twin_of !== null ? (int) $product->used_twin_of : (int) $piece->product_id;

        $bill = null;
        if ($piece->status === SerialNumber::SOLD && $piece->out_source_type === SalesInvoice::drillSourceType()) {
            $invoice = SalesInvoice::query()->whereKey((int) $piece->out_source_id)->first(['id', 'document_no', 'trx_date', 'customer_id']);
            if ($invoice !== null) {
                $rate = $invoice->lines()->where('product_id', $piece->product_id)->value('rate');
                $bill = [
                    'no' => (string) $invoice->document_no,
                    'date' => $invoice->trx_date?->format('d/m/Y'),
                    'days' => $invoice->trx_date !== null ? (int) $invoice->trx_date->startOfDay()->diffInDays(now()->startOfDay()) : null,
                    'paid' => $rate !== null ? (string) $rate : null,
                    'customer_id' => (string) $invoice->customer_id,
                ];
            }
        }

        return response()->json([
            'found' => true,
            'model_id' => (string) $modelId,
            'model' => $product !== null ? $product->name() : '',
            'colour' => (string) ($piece->color ?? ''),
            'in_stock' => in_array($piece->status, [SerialNumber::IN_STOCK, SerialNumber::IN_QC, SerialNumber::IN_REPAIR, SerialNumber::IN_RMA], true),
            'bill' => $bill,
        ]);
    }
}
