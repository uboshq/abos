<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\SalesIntel\Models\Distributor;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * একজন ডিস্ট্রিবিউটর, কেবল দেখা — সারাংশ রিপোর্টের "শুরুর বকেয়া"-র উৎস (দেখার চাবি sales_intel.view, রুটের দলে)।
 *
 * ⓘ মাস্টারের তালিকা আর লেখার পাতা মাস্টারের চাবিতে ([[DistributorController]]); রিপোর্টের পাঠকের হাতে সে চাবি থাকে না।
 * ⓘ নিচে এই ডিস্ট্রিবিউটরের পাঁচ ধরনের এন্ট্রির তালিকায় যাওয়ার লিংক — রিপোর্টের একই ছাঁকনিতে।
 */
final class DistributorViewController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public function show(Request $request, Distributor $distributor): View
    {
        return view('sales_intel::distributor.show', [
            'menu' => $this->menu->forUser($request->user()),
            'distributor' => $distributor->load('territory'),
            'canEdit' => (bool) $request->user()?->can('sales_intel.master.manage'),
        ]);
    }
}
