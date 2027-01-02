<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\FindBox;
use App\Core\ListFilter\Standard;
use App\Core\Security\PublicAddress;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\MarketplaceLink;
use App\Modules\Commerce\Models\MarketplaceOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ D6ঘ (28 Dec 2026) — Daraz/Shopify/WooCommerce জোড়া: যোগ/বদল, webhook-এর ঠিকানা, ফেরানো অর্ডার আর কেন ([[Marketplaces]])।
 * ⛔ চাবি পাতায় ফেরত দেখানো হয় না; ফাঁকা রাখলে আগেরটাই।
 */
final class MarketplaceController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.shop.manage', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        return view('commerce::marketplace.index', [
            'menu' => $this->menu->forUser($request->user()),
            'links' => MarketplaceLink::query()->with(['storefront', 'customer', ...Customer::placeVia('customer')])->whereIn('storefront_id', Storefront::viewedIds())->tap(fn ($q) => FindBox::offer($q, ['name', 'storefront', 'customer']))->orderBy('name')->get(),
            'recent' => MarketplaceOrder::query()->with(['link', 'onlineOrder.salesOrder'])
                ->whereIn('link_id', MarketplaceLink::query()->whereIn('storefront_id', Storefront::viewedIds())->select('id'))
                ->tap(Standard::on(dates: 'created_at', of: ['link_id']))->latest('id')->limit(50)->get(),
            'shops' => Storefront::query()->inViewedBranch()->orderBy('code')->get()->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name()])->all(),
            'edit' => $request->filled('link') ? MarketplaceLink::query()->find((int) $request->query('link')) : null,
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $row = $request->filled('id') ? MarketplaceLink::query()->findOrFail((int) $request->input('id')) : null;
        $kind = $row?->kind ?? PhoneInput::posted($request, 'kind');
        abort_unless(in_array($kind, MarketplaceLink::KINDS, true), 422);

        $rules = [
            'name' => ['required', 'string', 'max:80'],
            'storefront_id' => ['required', 'integer', Rule::exists('commerce_storefronts', 'id')->where('company_id', CompanyContext::id())],
            // ⓘ বিল যার নামে — যেমন "Daraz" নামের গ্রাহক (তার বাকির সীমা বিক্রয়ের নিয়মেই)
            'customer_code' => ['required', 'string', 'max:40', Rule::exists('customers', 'code')->where('company_id', CompanyContext::id())->whereNull('deleted_at')],
        ];

        foreach (MarketplaceLink::FIELDS[$kind] as $f) {
            $rules['cred.'.$f] = [$row === null || in_array($f, MarketplaceLink::PLAIN, true) ? 'required' : 'nullable', 'string', 'max:2000'];
        }

        $data = $request->validate($rules);
        $cred = $row?->credentials ?? [];

        foreach (MarketplaceLink::FIELDS[$kind] as $f) {
            $v = trim((string) ($data['cred'][$f] ?? ''));

            if ($v !== '') {
                $cred[$f] = $v;
            }
        }

        $this->guardAddress($kind, $cred);

        $fill = ['name' => $data['name'], 'storefront_id' => (int) $data['storefront_id'], 'customer_id' => (int) Customer::query()->inViewedBranch()->where('code', $data['customer_code'])->value('id'),
            'credentials' => $cred, 'is_active' => $request->boolean('is_active'), 'push_stock' => $request->boolean('push_stock')];

        if ($row === null) {
            MarketplaceLink::query()->create([...$fill, 'company_id' => CompanyContext::id(), 'kind' => $kind, 'hook_token' => Str::random(40)]);
        } else {
            $row->fill($fill)->save();
        }

        return redirect()->route('commerce.marketplace.index')->with('saved', __('commerce::marketplace.saved'));
    }

    /**
     * ⛔ আমাদের সার্ভার এই ঠিকানায় অনুরোধ পাঠায় — তাই কেবল Shopify-র নিজের ডোমেইন, আর Woo-র https ডোমেইন (IP বা localhost নয়)।
     *
     * @param  array<string, string>  $cred
     */
    private function guardAddress(string $kind, array $cred): void
    {
        if ($kind === 'shopify' && preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/', (string) ($cred['shop_domain'] ?? '')) !== 1) {
            throw ValidationException::withMessages(['cred.shop_domain' => __('commerce::marketplace.refuse.domain')]);
        }

        if ($kind === 'woocommerce') {
            $parts = parse_url((string) ($cred['base_url'] ?? ''));
            $host = strtolower((string) ($parts['host'] ?? ''));

            // ⛔ নিরাপত্তা-নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬ (SSRF): নামটা ভেতরের IP-তে গেলেও (10.0.0.5.nip.io) নয় — [[PublicAddress]]
            if (($parts['scheme'] ?? '') !== 'https' || $host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) !== false || ! str_contains($host, '.')
                || ! PublicAddress::ok((string) $cred['base_url'])) {
                throw ValidationException::withMessages(['cred.base_url' => __('commerce::marketplace.refuse.domain')]);
            }
        }
    }
}
