<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Support\GlassPrefs;
use App\Core\Support\GlassWalls;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * ⭐ লিকুইড গ্লাসের নিজের বাছাই জমা — প্রোফাইল মেনুর "কাচ" অংশ থেকে (মালিক, ২ ডিসেম্বর ২০২৬)।
 * ⓘ কেবল নিজের বাছাই, নিজের ঘরে; আর কারো নয়। মান সীমার ভিতরে টেনে রাখা হয় ([[GlassPrefs::clean()]])।
 */
final class GlassPrefsController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'wall' => ['sometimes', 'string', Rule::in(array_keys(GlassWalls::all()))],
            'ga' => ['sometimes', 'numeric'],
            'gs' => ['sometimes', 'numeric'],
            'gb' => ['sometimes', 'numeric'],
            'lens' => ['sometimes', 'numeric'],
        ]);

        $user = $request->user();
        $saved = (array) ($user->look_prefs ?? []);
        // ⓘ `...$saved` আগে — Material-এর রং (`m3`) ইত্যাদি অন্য চাবি হারায় না
        $next = [...$saved, ...GlassPrefs::clean([...$saved, ...$data]), 'wall' => (string) ($data['wall'] ?? $saved['wall'] ?? GlassWalls::DEFAULT)];
        $user->forceFill(['look_prefs' => $next])->save();

        $wall = GlassWalls::chosen($user);

        return response()->json(['saved' => $next, 'light' => $wall['light'], 'file' => asset('looks/glass/'.$wall['file'])]);
    }
}
