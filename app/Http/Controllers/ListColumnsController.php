<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Support\ListColumns;
use App\Core\Support\ScreenAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ "এই কলামগুলোই সবার জন্য রাখুন" — তালিকার কলাম মেনু থেকে (মালিক, ২০ ডিসেম্বর ২০২৬)।
 *
 * <p>⛔ কেবল যিনি কোম্পানির সেটিং বদলাতে পারেন (রুটের `can:system_admin.settings.manage`); পর্দাটা সত্যিকারের ঠিকানা হতে হয়
 *   ([[ScreenAddress::url()]]) — যেকোনো লেখা চাবি হয়ে সেটিংয়ে বসে না।
 */
final class ListColumnsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'screen' => ['required', 'string', 'max:120'],
            'hide' => ['present', 'array', 'max:60'],
            'hide.*' => ['string', 'max:60', 'regex:/^[a-z0-9_.]+$/'],
        ]);

        if (ScreenAddress::url($data['screen']) === null) {
            throw ValidationException::withMessages(['screen' => __('validation.exists', ['attribute' => 'screen'])]);
        }

        ListColumns::save($data['screen'], $data['hide']);

        return response()->json(['ok' => true]);
    }
}
