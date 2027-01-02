<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\FreeDeliveryRule;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Services\FreeDelivery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ ফ্রি ডেলিভারির নিয়ম: তালিকা, নতুন নিয়ম সইয়ে পাঠানো, থামানো ([[FreeDelivery]])।
 * ⛔ হেডারের শাখার দোকান কেবল ([[Storefront::viewedIds()]]); অন্যের নিয়মে 404।
 */
final class FreeDeliveryController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly FreeDelivery $rules) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.free_delivery.manage', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        return view('commerce::free_delivery.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => FreeDeliveryRule::query()->with('storefront')->whereIn('storefront_id', Storefront::viewedIds())->latest('id')
                ->tap(Standard::on(dates: 'created_at', picks: ['status' => [__('core.list_filter.status'), 'status', 'commerce::free_delivery.status.']], of: ['storefront_id'], by: 'created_by', find: ['storefront']))->paginate(30),
            'shops' => Storefront::query()->whereIn('id', Storefront::viewedIds())->orderBy('code')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'storefront_id' => ['required', 'integer'],
            'min_goods' => ['required', 'numeric', 'gt:0', 'max:'.FreeDelivery::MAX_MIN],
        ]);
        $shop = Storefront::query()->whereIn('id', Storefront::viewedIds())->find((int) $data['storefront_id']);
        abort_if($shop === null, 404);

        $rule = $this->rules->propose($shop, (string) $data['min_goods']);

        return back()->with('saved', __('commerce::free_delivery.sent', ['code' => $rule->code()]));
    }

    public function stop(FreeDeliveryRule $rule): RedirectResponse
    {
        abort_unless(Storefront::viewedIds()->whereKey($rule->storefront_id)->exists(), 404);
        $this->rules->stop($rule);

        return back()->with('saved', __('commerce::free_delivery.stopped', ['code' => $rule->code()]));
    }
}
