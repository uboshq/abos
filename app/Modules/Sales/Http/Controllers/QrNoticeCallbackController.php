<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Services\QrPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ⭐ ব্যাংকের বাংলা QR "টাকা এল" খবরের দরজা — লগইন নেই, পাহারা উৎসের চাবির সইয়ে ([[QrPaymentService::report()]])।
 */
class QrNoticeCallbackController extends Controller
{
    public function report(Request $request, QrPaymentService $qr, string $company, string $source): JsonResponse
    {
        // ⓘ খবর ছোট — বড় অনুরোধ নয়
        abort_if(strlen($request->getContent()) > 4096, 413);

        $result = $qr->report($company, $source, $request->getContent(), $request->header('X-ABOS-Timestamp'), $request->header('X-ABOS-Signature'));

        return response()->json(['data' => ['ok' => in_array($result['status'], [200, 202], true)]], $result['status']);
    }
}
