<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Services\CardChargeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ⭐ কার্ড মেশিনের দরজা — লগইন নেই, পাহারা মেশিনের চাবির সইয়ে ([[CardChargeService::next()]], [[CardChargeService::report()]])।
 *
 * ⓘ কাউন্টারের সংযোগ-প্রোগ্রাম (তার/নেট), Android মেশিনের অ্যাপ বা ব্যাংকের ক্লাউড — সবাই এই দুই দরজায়।
 */
class CardTerminalCallbackController extends Controller
{
    public function next(Request $request, CardChargeService $cards, string $company, string $terminal): JsonResponse
    {
        $result = $cards->next($company, $terminal, $request->header('X-ABOS-Timestamp'), $request->header('X-ABOS-Signature'));

        return response()->json(['data' => $result['charge']], $result['status']);
    }

    public function report(Request $request, CardChargeService $cards, string $company, string $terminal): JsonResponse
    {
        // ⓘ ফল ছোট — বড় অনুরোধ নয়
        abort_if(strlen($request->getContent()) > 4096, 413);

        $result = $cards->report($company, $terminal, $request->getContent(), $request->header('X-ABOS-Timestamp'), $request->header('X-ABOS-Signature'));

        return response()->json(['data' => ['ok' => $result['status'] === 200]], $result['status']);
    }
}
