<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\ShopNotice;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Services\ShopNotices;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ গ্যাপ ২৩ — দোকানের ঘোষণার পট্টি: বসানো, দেখা, তোলা ([[ShopNotices]])।
 * ⓘ কেবল হেডারের শাখার দোকান; বদলাতে [[commerce.shop.manage]]।
 */
final class ShopNoticeController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly ShopNotices $notices,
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

        return view('commerce::shop_notice.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => ShopNotice::query()->with('storefront')->whereIn('storefront_id', $shops->pluck('id'))
                ->orderByDesc('is_active')->latest('id')
                ->tap(Standard::on(dates: 'created_at', active: 'is_active', of: ['storefront_id'], by: 'created_by', find: ['text_en', 'text_bn', 'storefront']))->paginate(\App\Core\Support\PerPage::of()),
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
            'text_en' => ['required', 'string', 'max:200'],
            'text_bn' => ['nullable', 'string', 'max:200'],
            'link_url' => ['nullable', 'url:https', 'max:500'],
            'tone' => ['required', Rule::in(ShopNotice::TONES)],
        ]);

        $shop = Storefront::query()->inViewedBranch()->find((int) $data['storefront_id']);
        abort_if($shop === null, 404);

        $this->notices->add($shop, [
            'starts_at' => filled($data['starts_at'] ?? null) ? CarbonImmutable::parse((string) $data['starts_at']) : CarbonImmutable::now(),
            'ends_at' => filled($data['ends_at'] ?? null) ? CarbonImmutable::parse((string) $data['ends_at']) : null,
            'text_en' => (string) $data['text_en'],
            'text_bn' => $data['text_bn'] ?? null,
            'link_url' => filled($data['link_url'] ?? null) ? (string) $data['link_url'] : null,
            'tone' => (string) $data['tone'],
        ], $request->user()?->id);

        return back()->with('saved', __('commerce::shop_notice.saved'));
    }

    public function destroy(ShopNotice $notice): RedirectResponse
    {
        abort_unless(Storefront::query()->inViewedBranch()->whereKey($notice->storefront_id)->exists(), 404);
        $this->notices->stop($notice);

        return back()->with('saved', __('commerce::shop_notice.stopped'));
    }
}
