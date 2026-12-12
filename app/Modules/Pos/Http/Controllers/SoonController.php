<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Services\MenuBuilder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ POS কাউন্টার — "শীঘ্রই আসছে" (সেলস ইন্টেলিজেন্সের একই ধাঁচ; মালিক ২৮ নভেম্বর ২০২৬: প্রতিটা মেনু দেখা যাবে, পাতায় "শীঘ্রই আসছে")।
 * ⓘ কিছু লেখে না, কিছু পড়ে না; আসল পর্দা (নমুনায় মালিকের "ok"-এর পর) এলে সারিটা সেই পর্দায় যায়।
 * পাতা => [শব্দের চাবি, পরিকল্পনার ধাপ]
 */
final class SoonController
{
    public const PAGES = [
        'counter' => ['counter', 3],
        'shift' => ['shift', 2],
        'kinds' => ['kinds', 1],
        'settings' => ['settings', 1],
        // ⓘ Managio-র রিটেইল ম্যানেজমেন্ট (মালিক, ১২ ডিসেম্বর ২০২৬) — নমুনা ২ ok, পর্দা তৈরি হচ্ছে
        'dashboard' => ['dashboard', 2],
        'reports' => ['reports', 2],
    ];

    public function __invoke(Request $request, string $page, MenuBuilder $menu): View
    {
        abort_unless(isset(self::PAGES[$page]), 404);

        [$key, $step] = self::PAGES[$page];

        return view('pos::soon', [
            'menu' => $menu->forUser($request->user()),
            'title' => __('pos::menu.'.$key),
            'what' => __('pos::soon.'.$key),
            'step' => $step,
        ]);
    }
}
