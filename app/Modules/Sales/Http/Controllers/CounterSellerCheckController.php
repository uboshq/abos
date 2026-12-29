<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\TradeIn;
use App\Modules\Sales\Services\SellerRepeats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ কাউন্টারে NID লেখা বা রাখা পরিচয়ের বিক্রেতা বাছা হলে — এই মানুষ কি অল্প দিনে বারবার বেচছেন ([[SellerRepeats]])।
 * ⓘ কেবল পড়া। POST, কারণ NID ঠিকানায় (URL) গেলে সার্ভারের লগে জমত। ⛔ ফেরে কেবল সতর্কতার লেখা — কার কাগজ, কোন শাখা, কিছুই নয়।
 */
final class CounterSellerCheckController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('can:sales.pos')];
    }

    public function __invoke(Request $request, SellerRepeats $repeats): JsonResponse
    {
        $data = $request->validate([
            'nid' => ['nullable', 'string', 'max:30'],
            'customer_id' => ['nullable', 'integer'],
        ]);

        $nid = trim((string) ($data['nid'] ?? ''));
        if ($nid === '' && isset($data['customer_id'])) {
            $nid = (string) (TradeIn::keptNids([(int) $data['customer_id']])->first()?->seller_nid ?? '');
        }

        return response()->json(['warning' => $repeats->warning($nid)]);
    }
}
