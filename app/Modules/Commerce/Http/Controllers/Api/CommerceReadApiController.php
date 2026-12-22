<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers\Api;

use App\Core\Licence\LicensedModules;
use App\Core\Module\ModuleRegistry;
use App\Core\Platform\Models\CompanyApiKey;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\ShopShelf;
use App\Modules\Commerce\Services\Webhooks;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\ShelfLine;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Commerce gap 62: read API for online orders and shop stock (Shopify Admin API "orders" + "inventory levels", read only).
 *
 * - Door: the company's own API key with the `commerce` scope ([[AuthenticatesCompanyKey]]: 401 unknown/revoked key,
 *   403 no scope or company closed, 404 platform off, per-key limit), plus the route's own named throttle
 *   (`commerce.api.v1`) and `picks_its_company` (suspended/closed company = 404).
 * - The company comes from the key only; every query also names the key's company in so many words (two walls).
 * - Commerce switched off for the company, or not in the licence = 404, the same answer the shop door gives.
 * - An order looks exactly like the webhook letter ([[Webhooks::payload()]]) plus its lines; secrets
 *   (pay link token, pickup code) are never in it ($hidden on the model).
 * - Stock is what the shop can sell: only the warehouses that feed that shop (gap 84), only published products.
 * - GET only; nothing is written.
 */
final class CommerceReadApiController extends Controller
{
    public const PER_PAGE = 50;

    public const MAX_PER_PAGE = 100;

    /** Most products one stock answer walks (the same cap as the headless shop) */
    public const MAX_ITEMS = 500;

    public function __construct(
        private readonly Webhooks $hooks,
        private readonly ShopShelf $shelf,
    ) {}

    public function shops(Request $request): JsonResponse
    {
        $company = $this->open($request);

        $rows = Storefront::acrossBranches()->where('company_id', $company)->orderBy('id')->get()
            ->map(fn (Storefront $s) => [
                'id' => $s->public_id,
                'code' => $s->code,
                'name_en' => $s->name_en,
                'name_bn' => $s->name_bn,
                'status' => $s->status->value,
                'currency' => $s->currency,
            ])->values();

        return $this->json(['data' => $rows]);
    }

    public function orders(Request $request): JsonResponse
    {
        $company = $this->open($request);
        $data = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'updated_since' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(array_map(fn (OnlineOrderStatus $s) => $s->value, OnlineOrderStatus::cases()))],
            'shop' => ['nullable', 'string', 'max:36'],
        ]);

        $query = OnlineOrder::query()->where('commerce_orders.company_id', $company)
            ->with('salesOrder', 'storefront', 'customer');

        if (filled($data['updated_since'] ?? null)) {
            $query->where('commerce_orders.updated_at', '>=', Carbon::parse((string) $data['updated_since']));
        }

        if (filled($data['status'] ?? null)) {
            $query->where('commerce_orders.status', (string) $data['status']);
        }

        if (filled($data['shop'] ?? null)) {
            $shopId = Storefront::acrossBranches()->where('company_id', $company)->where('public_id', (string) $data['shop'])->value('id');
            // An unknown shop is an empty answer, never another company's orders
            $query->where('commerce_orders.storefront_id', $shopId ?? 0);
        }

        $page = $query->orderBy('commerce_orders.id')->paginate((int) ($data['per_page'] ?? self::PER_PAGE));

        return $this->json([
            'data' => collect($page->items())->map(fn (OnlineOrder $o) => $this->hooks->payload($o) + [
                'updated_at' => $o->updated_at?->toIso8601String(),
            ])->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function order(Request $request, string $order): JsonResponse
    {
        $company = $this->open($request);
        abort_unless(preg_match('/^[0-9a-f-]{36}$/i', $order) === 1, 404);

        $row = OnlineOrder::query()->where('commerce_orders.company_id', $company)->where('public_id', $order)->first();
        abort_if($row === null, 404);

        $row->loadMissing('salesOrder.lines.product');
        $lines = $row->salesOrder === null ? [] : $row->salesOrder->lines->sortBy('line_no')->map(fn ($l) => [
            'product' => $l->product?->code,
            'name_en' => $l->product?->name_en,
            'name_bn' => $l->product?->name_bn,
            'qty' => (string) $l->ordered_qty,
            'rate' => (string) $l->rate,
            'discount' => (string) $l->discount,
            'tax' => (string) $l->tax,
            'amount' => (string) $l->amount,
        ])->values()->all();

        return $this->json(['data' => $this->hooks->payload($row) + [
            'updated_at' => $row->updated_at?->toIso8601String(),
            'lines' => $lines,
        ]]);
    }

    public function stock(Request $request): JsonResponse
    {
        $company = $this->open($request);
        $data = $request->validate([
            'shop' => ['required', 'string', 'max:36'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        $shop = Storefront::acrossBranches()->where('company_id', $company)->where('public_id', (string) $data['shop'])->first();
        abort_if($shop === null, 404);

        $ids = StorefrontProduct::query()->where('storefront_id', $shop->id)->where('published', true)->pluck('product_id');
        $products = Product::query()->where('company_id', $company)->whereIn('id', $ids)->where('is_active', true)
            ->orderBy('id')->limit(self::MAX_ITEMS)->get();
        // Stock from the shop's own warehouses only (gap 84); guest prices, never trade prices
        $lines = $this->shelf->linesFor($shop, $products->all(), null, false);
        $items = [];

        foreach ($products as $product) {
            $line = $lines[$product->id] ?? null;

            if (! $line instanceof ShelfLine) {
                continue;
            }

            $items[] = [
                'product' => (string) $product->code,
                'name_en' => $product->name_en,
                'name_bn' => $product->name_bn,
                'sellable' => $line->sellable,
                'state' => $line->state->value,
                'available_on' => $line->availableOn,
            ];
        }

        $per = (int) ($data['per_page'] ?? self::PER_PAGE);
        $page = (int) ($data['page'] ?? 1);

        return $this->json([
            'shop' => $shop->public_id,
            'data' => array_slice($items, ($page - 1) * $per, $per),
            'meta' => ['page' => $page, 'per_page' => $per, 'total' => count($items), 'last_page' => max(1, (int) ceil(count($items) / $per))],
        ]);
    }

    /** The key's company, once Commerce is on for it and in the licence (else 404, like the shop door) */
    private function open(Request $request): int
    {
        /** @var CompanyApiKey $key */
        $key = $request->attributes->get('company_api_key');
        $module = app(ModuleRegistry::class)->get('commerce');
        abort_if($module === null || ! app(MenuSwitches::class)->moduleIsOn(app(SettingsService::class), $module), 404);
        abort_unless(app(LicensedModules::class)->covers('commerce'), 404);

        return (int) $key->company_id;
    }

    /** @param array<string, mixed> $body */
    private function json(array $body): JsonResponse
    {
        return response()->json($body, 200, ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
