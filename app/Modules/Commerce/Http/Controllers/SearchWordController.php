<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\SearchWord;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Services\SearchWords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ গ্যাপ ১৫ — দোকানের খোঁজের সমার্থক শব্দ ([[SearchWords]])।
 * ⓘ কেবল হেডারের শাখার দোকান; বদলাতে [[commerce.shop.manage]]।
 */
final class SearchWordController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly SearchWords $words,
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

        return view('commerce::search_words.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => SearchWord::query()->with('storefront')->whereIn('storefront_id', $shops->pluck('id'))->where('is_active', true)
                ->orderBy('storefront_id')->orderBy('words')
                ->tap(Standard::on(dates: 'created_at', active: 'is_active', of: ['storefront_id'], by: 'created_by', find: ['words', 'storefront']))->paginate(\App\Core\Support\PerPage::of()),
            'shops' => $shops,
            'canManage' => $request->user()?->can('commerce.shop.manage') ?? false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'storefront_id' => ['required', 'integer'],
            'words' => ['required', 'string', 'max:500'],
        ]);

        $shop = Storefront::query()->inViewedBranch()->find((int) $data['storefront_id']);
        abort_if($shop === null, 404);

        $this->words->add($shop, (string) $data['words'], $request->user()?->id);

        return back()->with('saved', __('commerce::search_words.saved'));
    }

    public function destroy(SearchWord $word): RedirectResponse
    {
        abort_unless(Storefront::query()->inViewedBranch()->whereKey($word->storefront_id)->exists(), 404);
        $this->words->stop($word);

        return back()->with('saved', __('commerce::search_words.stopped'));
    }
}
