<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\SalesIntel\Models\Entry;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * একটা এন্ট্রি, কেবল দেখা — রিপোর্টের অঙ্কে চাপলে এখানে আসে (দেখার চাবি sales_intel.view, রুটের দলে)।
 *
 * ⓘ লেখার পাতা ([[EntryController::edit()]]) কেবল যিনি লিখেছেন আর যিনি অনুমোদন দেন তাঁদের; রিপোর্টের পাঠকের হাতে লেখার চাবি থাকে না —
 *   আগে দৈনিক IMS-এর অঙ্ক ঐ লেখার পাতা খুলত, আর পাঠক ৪০৩ পেতেন ([[EveryReportFigureOpensItsSourceTest]], ২ ডিসেম্বর ২০২৬)।
 * ⓘ কোম্পানির দেয়াল মডেলের নিজের ([[BelongsToCompany]]); লেখা বদলানো যায় এমন হলে আর লেখক নিজে হলে "সংশোধন" বোতাম।
 */
final class EntryViewController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public function show(Request $request, Entry $entry): View
    {
        $entry->load(['lines.product', 'distributor', 'sr']);
        $user = $request->user();

        return view('sales_intel::entry.show', [
            'menu' => $this->menu->forUser($user),
            'entry' => $entry,
            'canEdit' => $entry->isEditable() && in_array($entry->kind, EntryController::SCREEN_KINDS, true)
                && $user?->can('sales_intel.entry.create') && (int) $entry->getAttribute('created_by') === (int) $user->getKey(),
        ]);
    }
}
