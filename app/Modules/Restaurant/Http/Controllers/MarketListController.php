<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Modules\Restaurant\Services\MarketList;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ বাজারের তালিকা — ক্রয়ের রেস্টুরেন্ট ভাগের পাতা (মালিক, ২২ ডিসেম্বর ২০২৬; [[MarketList]])। কেবল দেখানো আর ছাপা।
 */
final class MarketListController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:restaurant.view')];
    }

    public function index(Request $request, MarketList $list): View
    {
        $days = (int) $request->integer('days', 7);
        $for = (int) $request->integer('for', 1);

        return view('restaurant::market.index', [
            'menu' => $this->menu->forUser($request->user()),
            'list' => $list->forTomorrow($days, $for),
            'days' => max(1, min(60, $days)),
            'for' => max(1, min(14, $for)),
        ]);
    }
}
