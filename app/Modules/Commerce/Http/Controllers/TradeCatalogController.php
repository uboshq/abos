<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\TradeCatalog;
use App\Modules\Commerce\Services\TradeCatalogs;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\PriceList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ গ্যাপ ১৩ — প্রতিষ্ঠানের নিজের ক্যাটালগ: কোন দোকানে কোন B2B গ্রাহক কোন দামের তালিকা আর কোন পণ্য দেখেন ([[TradeCatalogs]])।
 * ⓘ কেবল হেডারের শাখার দোকান; বদলাতে [[commerce.shop.manage]]।
 */
final class TradeCatalogController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly TradeCatalogs $catalogs,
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
        $shops = Storefront::query()->inViewedBranch()->where('trade_open', true)->orderBy('code')->get();
        $editing = $request->integer('edit') > 0
            ? TradeCatalog::query()->with(['customer', ...Customer::placeVia('customer')])->whereIn('storefront_id', $shops->pluck('id'))->find($request->integer('edit'))
            : null;

        return view('commerce::trade.catalogs', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => TradeCatalog::query()->with(['storefront', 'priceList', 'customer', ...Customer::placeVia('customer')])->withCount('items')
                ->whereIn('storefront_id', $shops->pluck('id'))->orderBy('storefront_id')->orderBy('customer_id')
                ->tap(Standard::on(dates: 'created_at', active: 'is_active', of: ['customer_id', 'storefront_id'], by: 'created_by', find: ['customer', 'storefront', 'priceList']))->paginate(\App\Core\Support\PerPage::of()),
            'shops' => $shops,
            'lists' => PriceList::query()->where('is_active', true)->orderBy('code')->get(),
            'editing' => $editing,
            'codes' => $editing === null ? '' : Product::query()->whereIn('id', $this->catalogs->productIds($editing))->orderBy('code')->pluck('code')->implode("\n"),
            'canManage' => $request->user()?->can('commerce.shop.manage') ?? false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'storefront_id' => ['required', 'integer'],
            'customer_code' => ['required', 'string', 'max:40'],
            'price_list_id' => ['nullable', 'integer'],
            'codes' => ['nullable', 'string', 'max:60000'],
        ]);

        $shop = Storefront::query()->inViewedBranch()->where('trade_open', true)->find((int) $data['storefront_id']);
        abort_if($shop === null, 404);

        $customer = Customer::query()->with('partyType')->where('code', trim((string) $data['customer_code']))->where('branch_id', $shop->branch_id)->first();

        if ($customer === null) {
            throw ValidationException::withMessages(['customer_code' => __('commerce::trade_catalog.refuse.not_trade')]);
        }

        try {
            $catalog = $this->catalogs->save($shop, $customer, isset($data['price_list_id']) ? (int) $data['price_list_id'] : null,
                $request->boolean('only_listed'), (string) ($data['codes'] ?? ''), $request->user()?->id);
        } catch (ValidationException $e) {
            // ⓘ সেবা গ্রাহকের ভুল বলে customer_id-তে; ফর্মের ঘর customer_code — সেখানেই দেখানো, নাহলে ঘরের পাশে কিছু আসত না (rt22b)
            $errors = $e->errors();
            if (isset($errors['customer_id'])) {
                $errors['customer_code'] = $errors['customer_id'];
                unset($errors['customer_id']);

                throw ValidationException::withMessages($errors);
            }

            throw $e;
        }

        return redirect()->route('commerce.trade_catalog.index', ['edit' => $catalog->id])->with('saved', __('commerce::trade_catalog.saved'));
    }

    public function destroy(TradeCatalog $catalog): RedirectResponse
    {
        abort_unless(Storefront::query()->inViewedBranch()->whereKey($catalog->storefront_id)->exists(), 404);
        $this->catalogs->close($catalog);

        return redirect()->route('commerce.trade_catalog.index')->with('saved', __('commerce::trade_catalog.stopped'));
    }
}
