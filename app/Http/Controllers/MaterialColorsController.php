<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Support\MaterialColors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * ⭐ Material রূপের রং জমা — প্রোফাইল মেনুর "রঙের ধাঁচ" থেকে (মালিক, ৩ ডিসেম্বর ২০২৬; [[MaterialColors]])।
 * ⓘ কেবল নিজের বাছাই, নিজের ঘরে; কাচের বাছাই (`look_prefs`-এর বাকি চাবি) অক্ষত থাকে।
 */
final class MaterialColorsController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'm3' => ['required_without:rail', 'string', Rule::in(MaterialColors::ALL)],
            // ⓘ মেনু খোলার ধরন একই জমায় (নতুন ঠিকানা নয়) — মালিক, ৩ ডিসেম্বর ২০২৬
            'rail' => ['required_without:m3', 'string', Rule::in(MaterialColors::RAIL_MODES)],
        ]);

        $user = $request->user();
        $next = (array) ($user->look_prefs ?? []);
        if (isset($data['m3'])) {
            $next['m3'] = $data['m3'];
        }
        if (isset($data['rail'])) {
            $next['m3_rail'] = $data['rail'];
        }
        $user->forceFill(['look_prefs' => $next])->save();

        return response()->json(['m3' => MaterialColors::chosen($user), 'rail' => MaterialColors::railOf($user)]);
    }
}
