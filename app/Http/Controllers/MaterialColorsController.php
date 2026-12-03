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
        $data = $request->validate(['m3' => ['required', 'string', Rule::in(MaterialColors::ALL)]]);

        $user = $request->user();
        $user->forceFill(['look_prefs' => [...(array) ($user->look_prefs ?? []), 'm3' => $data['m3']]])->save();

        return response()->json(['m3' => MaterialColors::chosen($user)]);
    }
}
