<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\PmsLink;
use App\Modules\Beauty\Pms\Drivers\HttpPmsDriver;
use App\Modules\Beauty\Pms\RoomCharges;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ⭐ PMS-এর ফিরতি খবর (পরিকল্পনার সারি 95): POST {"key": "...", "status": "accepted"|"rejected", "ref": "...", "message": "..."},
 *   শিরোনামে `X-Signature: sha256=<hex>` — কাঁচা বডির HMAC, শাখার গোপন চাবিতে ([[HttpPmsDriver::sign()]])।
 * ⛔ HMAC না মিললে 401, কিছুই বদলায় না; অচেনা চাবি 404; একই খবর দুবার = একই ফল ([[RoomCharges::heard()]])।
 */
final class PmsCallbackController extends Controller
{
    public function __invoke(Request $request, RoomCharges $charges, HttpPmsDriver $driver): JsonResponse
    {
        // ⓘ দরজা কোম্পানি বসিয়েছে ([[\App\Modules\Beauty\TokenDoors\PmsCallbackDoor]]); সংযোগটা এখানে আবার খোঁজা, তার ভেতরেই
        $door = $request->attributes->get('token_door');
        $thing = $door instanceof \App\Core\Support\TokenDoorKey ? $door->thing : null;
        $link = $thing instanceof PmsLink ? PmsLink::query()->where('enabled', true)->find($thing->id) : null;
        abort_if($link === null || blank($link->secret), 404);

        $body = (string) $request->getContent();
        if (! hash_equals($driver->sign($link, $body), (string) $request->header('X-Signature', ''))) {
            return response()->json(['ok' => false, 'message' => 'bad signature'], 401);
        }
        $data = json_decode($body, true);
        if (! is_array($data) || ! is_string($data['key'] ?? null) || ! in_array($data['status'] ?? null, ['accepted', 'rejected'], true)) {
            return response()->json(['ok' => false, 'message' => 'key and status (accepted|rejected) needed'], 422);
        }
        $ref = is_scalar($data['ref'] ?? null) ? (string) $data['ref'] : null;
        $message = is_scalar($data['message'] ?? null) ? mb_substr((string) $data['message'], 0, 250) : null;
        try {
            $known = $charges->heard($link, mb_substr($data['key'], 0, 80), $data['status'], $ref, $message);
        } catch (\Illuminate\Validation\ValidationException) {
            // ⓘ আগেই ঠিক হয়ে যাওয়া চার্জ (যেমন হাতে "ব্যর্থ") — খবর নেওয়া হলো, অবস্থা বদলায় না
            $known = true;
        }

        return $known ? response()->json(['ok' => true]) : response()->json(['ok' => false, 'message' => 'unknown key'], 404);
    }
}
