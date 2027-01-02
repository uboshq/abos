<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\ShopPause;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Services\ShopPauses;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ গ্যাপ ২০ — দোকান সাময়িক বন্ধ: বসানো, দেখা, তোলা ([[ShopPauses]])।
 * ⓘ কেবল হেডারের শাখার দোকান; বদলাতে [[commerce.shop.manage]]।
 */
final class ShopPauseController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly ShopPauses $pauses,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.shop.manage', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        $shops = Storefront::query()->inViewedBranch()->orderBy('code')->get();

        return view('commerce::shop_pause.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => ShopPause::query()->with('storefront')->whereIn('storefront_id', $shops->pluck('id'))->latest('id')
                ->tap(Standard::on(dates: 'created_at', active: 'is_active', of: ['storefront_id'], by: 'created_by', find: ['message_en', 'message_bn', 'storefront']))->paginate(\App\Core\Support\PerPage::of()),
            'shops' => $shops,
            'canManage' => $request->user()?->can('commerce.shop.manage') ?? false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'storefront_id' => ['required', 'integer'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'message_en' => ['required', 'string', 'max:300'],
            'message_bn' => ['nullable', 'string', 'max:300'],
        ]);

        $shop = Storefront::query()->inViewedBranch()->find((int) $data['storefront_id']);
        abort_if($shop === null, 404);

        $this->pauses->set($shop, [
            'starts_at' => filled($data['starts_at'] ?? null) ? CarbonImmutable::parse((string) $data['starts_at']) : CarbonImmutable::now(),
            'ends_at' => filled($data['ends_at'] ?? null) ? CarbonImmutable::parse((string) $data['ends_at']) : null,
            'message_en' => (string) $data['message_en'],
            'message_bn' => $data['message_bn'] ?? null,
        ], $request->user()?->id);

        return back()->with('saved', __('commerce::shop_pause.saved'));
    }

    public function destroy(ShopPause $pause): RedirectResponse
    {
        abort_unless(Storefront::query()->inViewedBranch()->whereKey($pause->storefront_id)->exists(), 404);
        $this->pauses->stop($pause);

        return back()->with('saved', __('commerce::shop_pause.stopped'));
    }
}
