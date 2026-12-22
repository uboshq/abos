<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\MenuCardItem;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Services\FloorBoard;
use App\Modules\Restaurant\Services\RestaurantBranch;
use App\Modules\Restaurant\Services\RestaurantOrders;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ রেস্টুরেন্টের নিজের কাউন্টার — রিটেইলের কাউন্টার নয় (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৪ ক)।
 *
 * ⓘ এক পর্দায় তিন ভাগ: বাঁয়ে টেবিলের ছক (খালি · বসা · বুকিং · পরিষ্কার বাকি) আর টেবিল-ছাড়া চলতি অর্ডার, মাঝে মেনু কার্ডের পদ
 *   টাইল, ডানে বাছা অর্ডার — রান্নাঘরে পাঠানো আর বিলে তোলা। ⛔ নিজে কিছু লেখে না: প্রতিটা বোতাম [[OrderController]]-এর পুরনো
 *   পথেই যায় (`to=counter` দিলে কাজ সেরে এখানেই ফেরে) — অর্ডার, রান্নাঘর আর বিলের ইঞ্জিন একটাই ([[RestaurantOrders]])।
 *   টাকা নেওয়া এক কাউন্টার ইঞ্জিনে (পেমেন্টের পাতা থেকে), তাই নগদ/কার্ড/বিকাশ/রসিদ দ্বিতীয়বার লেখা হয়নি।
 */
final class CounterController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly RestaurantOrders $orders) {}

    public static function middleware(): array
    {
        return [new Middleware('can:restaurant.view')];
    }

    public function index(Request $request, FloorBoard $floor): View
    {
        $branchId = RestaurantBranch::current() ?? 0;
        $states = $floor->statesFor($branchId);
        $seated = $floor->liveOrders($branchId);

        $order = null;
        if ($request->filled('order')) {
            $order = RestOrder::query()->with(['table', 'card', 'invoice', 'lines.product'])->inViewedBranch()->find((int) $request->query('order'));
            if ($order !== null) {
                $this->orders->reopenIfBillDropped($order);
                $order = $order->fresh(['table', 'card', 'invoice', 'lines.product']);
            }
        }

        $items = $order === null || $order->menu_card_id === null ? collect()
            : MenuCardItem::query()->with('product')->where('menu_card_id', $order->menu_card_id)->orderBy('section')->orderBy('sort')->get()
                ->filter(fn (MenuCardItem $i) => $i->is_available && $i->product !== null);

        return view('restaurant::counter.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tables' => DiningTable::query()->where('branch_id', $branchId)->where('is_active', true)->orderBy('area')->orderBy('code')->get(),
            'states' => $states,
            'seated' => $seated,
            // ⓘ টেবিলের ঘরে যে অর্ডার দেখা যায় না — টেবিল ছাড়া (নিয়ে যাওয়া, ডেলিভারি) আর একই টেবিলের ভাগ করা বিল
            'loose' => RestOrder::query()->with('table')->where('branch_id', $branchId)->whereIn('status', RestOrder::LIVE)
                ->whereNotIn('id', collect($seated)->pluck('id')->all())->latest('id')->limit(30)->get(),
            'moneyAccounts' => $order !== null && in_array($order->status, [RestOrder::BILLED, RestOrder::PAID], true)
                ? app(\App\Modules\Accounts\Services\VoucherService::class)->moneyAccounts() : collect(),
            'order' => $order,
            'tiles' => $items->groupBy(fn (MenuCardItem $i) => $i->section ?: '—'),
            'canManage' => (bool) $request->user()?->can('restaurant.order.manage'),
        ]);
    }
}
