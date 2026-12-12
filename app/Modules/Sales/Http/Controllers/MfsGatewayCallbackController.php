<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Services\MfsPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ⭐ বিকাশ/নগদের ফেরত-খবরের দরজা — লগইন নেই, পাহারা পথের চাবির সইয়ে ([[MfsPaymentService::report()]])।
 */
class MfsGatewayCallbackController extends Controller
{
    public function report(Request $request, MfsPaymentService $mfs, string $company, string $gateway): JsonResponse
    {
        // ⓘ ফল ছোট — বড় অনুরোধ নয়
        abort_if(strlen($request->getContent()) > 4096, 413);

        $result = $mfs->report($company, $gateway, $request->getContent(), $request->header('X-ABOS-Timestamp'), $request->header('X-ABOS-Signature'));

        return response()->json(['data' => ['ok' => $result['status'] === 200]], $result['status']);
    }
}
