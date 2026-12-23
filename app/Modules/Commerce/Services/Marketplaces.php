<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Modules\Commerce\Models\MarketplaceLink;
use App\Modules\Commerce\Models\MarketplaceOrder;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\Fulfilment;
use App\Modules\Commerce\Support\ShelfState;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * ⭐ D6ঘ (28 Dec 2026) — Daraz, Shopify, WooCommerce।
 *
 * ── ভেতরে: অর্ডার ([[import()]]) ────────────────────────────────
 * - Shopify আর WooCommerce নিজেরা পাঠায় (webhook, HMAC-SHA256 সই মিলিয়ে — [[verifyHook()]]); Daraz-এ আমরা টানি ([[pullDaraz()]])।
 * - বাইরের নম্বর একবারই (ইউনিক সারি আগে বসে) — একই অর্ডার দুবার এলে দ্বিতীয়টা কিছুই করে না।
 * - পণ্য মেলে SKU = পণ্যের কোড, কেবল জোড়ার দোকানে প্রকাশিত হলে; না মিললে বা মজুদ না থাকলে অর্ডার বসে না — সারিতে "কেন" লেখা থাকে, কর্মী দেখেন।
 * - ⛔ এক ইঞ্জিন: অর্ডার বসে [[OnlineOrders::place()]] দিয়ে — দাম জোড়ার দোকানের তাকের, মাল ধরা, বিক্রয় আদেশ; বিল জোড়ার গ্রাহকে (বাকিতে) —
 *   টাকা ওরা তোলে আর পরে দেয়; ক্রেতার নাম/ঠিকানা অর্ডারের ঘরে, গ্রাহকের খাতায় নয়।
 *
 * ── বাইরে: মজুদ আর দাম ([[pushStock()]]) ──────────────────────
 * - জোড়ার দোকানের তাক থেকে (বিক্রিযোগ্য পরিমাণ, দাম) — একই SKU; বন্ধ/অপ্রকাশিত = 0।
 */
final class Marketplaces
{
    public const DARAZ_API = 'https://api.daraz.com.bd/rest';

    public const SHOPIFY_VERSION = '2024-10';

    public function __construct(private readonly OnlineOrders $orders, private readonly ShopShelf $shelf) {}

    /** ⓘ Shopify: X-Shopify-Hmac-Sha256; WooCommerce: X-WC-Webhook-Signature — দুটোই base64(HMAC-SHA256(দেহ, গোপন)) */
    public function verifyHook(MarketplaceLink $link, string $body, ?string $signature): bool
    {
        $secret = $link->secret('webhook_secret');

        if ($secret === '' || $signature === null || $signature === '') {
            return false;
        }

        return hash_equals(base64_encode(hash_hmac('sha256', $body, $secret, true)), $signature);
    }

    /**
     * ⓘ webhook-এর দেহ → [বাইরের নম্বর, সারি, পাঠানোর তথ্য]; চেনা না গেলে null
     *
     * @param  array<string, mixed>  $p
     * @return array{0: string, 1: list<array{sku: string, qty: string}>, 2: array<string, string|null>}|null
     */
    public function parseHook(MarketplaceLink $link, array $p): ?array
    {
        $id = (string) ($p['id'] ?? '');

        if ($id === '' || ! is_array($p['line_items'] ?? null)) {
            return null;
        }

        $lines = [];

        foreach ($p['line_items'] as $item) {
            $lines[] = ['sku' => trim((string) ($item['sku'] ?? '')), 'qty' => (string) (int) ($item['quantity'] ?? 0)];
        }

        if ($link->kind === 'shopify') {
            $a = (array) ($p['shipping_address'] ?? []);
            $ship = ['name' => $a['name'] ?? null, 'phone' => $a['phone'] ?? ($p['phone'] ?? null),
                'address' => trim(($a['address1'] ?? '').' '.($a['address2'] ?? '')), 'area' => $a['city'] ?? null];
        } else {
            $a = (array) ($p['shipping'] ?? []);
            $b = (array) ($p['billing'] ?? []);
            $ship = ['name' => trim(($a['first_name'] ?? '').' '.($a['last_name'] ?? '')), 'phone' => $a['phone'] ?? ($b['phone'] ?? null),
                'address' => trim(($a['address_1'] ?? '').' '.($a['address_2'] ?? '')), 'area' => $a['city'] ?? null];
        }

        return [$id, $lines, $ship];
    }

    /**
     * @param  list<array{sku: string, qty: string}>  $lines
     * @param  array<string, string|null>  $ship
     */
    public function import(MarketplaceLink $link, string $externalId, array $lines, array $ship): MarketplaceOrder
    {
        $externalId = mb_substr($externalId, 0, 64);

        // ⓘ আগে সারি — একই নম্বর একসাথে দুবার এলেও একটাই জেতে
        try {
            $row = MarketplaceOrder::query()->create(['company_id' => CompanyContext::id(), 'link_id' => $link->id, 'external_id' => $externalId,
                'status' => MarketplaceOrder::REFUSED, 'reason' => 'working', 'lines' => $lines]);
        } catch (QueryException) {
            return MarketplaceOrder::query()->where('link_id', $link->id)->where('external_id', $externalId)->firstOrFail();
        }

        try {
            $byCode = $this->productsBySku($link, array_column($lines, 'sku'));
            $want = [];

            foreach ($lines as $l) {
                $product = $byCode[$l['sku']] ?? null;

                if ($product === null) {
                    throw ValidationException::withMessages(['sku' => __('commerce::marketplace.refuse.sku', ['sku' => $l['sku']])]);
                }

                $want[] = ['product_id' => (int) $product->id, 'qty' => $l['qty']];
            }

            $order = $this->orders->place($link->storefront, [
                'customer_id' => $link->customer_id,
                'fulfilment' => Fulfilment::PICKUP->value,
                'pickup_branch_id' => (int) $link->storefront->branch_id,
                'channel' => 'marketplace',
                'source' => $link->kind,
                'via_link' => true,
                'pay_mode' => OnlineOrder::ON_ACCOUNT,
                'ship_name' => $ship['name'] ?? null,
                'ship_phone' => $ship['phone'] ?? null,
                'ship_address' => $ship['address'] ?? null,
                'ship_area' => $ship['area'] ?? null,
                'note' => __('commerce::marketplace.order_note', ['kind' => __('commerce::marketplace.kind.'.$link->kind), 'id' => $externalId]),
            ], $want);

            $row->forceFill(['status' => MarketplaceOrder::IMPORTED, 'reason' => null, 'online_order_id' => $order->id])->save();
        } catch (ValidationException $e) {
            $row->forceFill(['reason' => mb_substr(collect($e->errors())->flatten()->first() ?? 'refused', 0, 255)])->save();
        } catch (Throwable $e) {
            // ⓘ ফেরানো নয়, ভাঙা (ডাটাবেস, সংযোগ) — সারি সরে, পরের বার আবার চেষ্টা
            $row->delete();

            throw $e;
        }

        return $row;
    }

    /** @return array<string, Product> */
    private function productsBySku(MarketplaceLink $link, array $skus): array
    {
        $ids = StorefrontProduct::query()->where('storefront_id', $link->storefront_id)->where('published', true)->pluck('product_id');

        return Product::query()->whereIn('id', $ids)->whereIn('code', array_filter($skus))->get()->keyBy('code')->all();
    }

    // ── Daraz: টেনে আনা ──────────────────────────────────────────

    /** ⓘ শেষ টানার পর থেকে নতুন অর্ডার (pending); ফেরত: কতটা দেখা হলো */
    public function pullDaraz(MarketplaceLink $link): int
    {
        $since = $link->pulled_until ?? now()->subDay();
        $seen = 0;
        $answer = $this->daraz($link, '/orders/get', ['created_after' => $since->toIso8601String(), 'status' => 'pending', 'limit' => '100', 'sort_direction' => 'ASC']);

        foreach ((array) ($answer['data']['orders'] ?? []) as $o) {
            $id = (string) ($o['order_id'] ?? $o['order_number'] ?? '');

            if ($id === '') {
                continue;
            }

            $items = $this->daraz($link, '/order/items/get', ['order_id' => $id]);
            $lines = [];

            // ⓘ Daraz-এ প্রতিটা একক আলাদা সারি — SKU ধরে যোগ
            foreach ((array) ($items['data'] ?? []) as $item) {
                $sku = trim((string) ($item['sku'] ?? $item['seller_sku'] ?? ''));
                $lines[$sku] = ['sku' => $sku, 'qty' => (string) ((int) ($lines[$sku]['qty'] ?? 0) + 1)];
            }

            $a = (array) ($o['address_shipping'] ?? []);
            $this->import($link, $id, array_values($lines), [
                'name' => trim(($a['first_name'] ?? '').' '.($a['last_name'] ?? '')) ?: null,
                'phone' => null,
                'address' => trim(($a['address1'] ?? '').' '.($a['address2'] ?? '')) ?: null,
                'area' => $a['city'] ?? null,
            ]);
            $seen++;
        }

        $link->forceFill(['pulled_until' => now()->subMinutes(5), 'last_error' => null])->save();

        return $seen;
    }

    /**
     * ⓘ Daraz Open Platform-এর সই: API-পথ + সাজানো (নাম+মান) → HMAC-SHA256(app_secret), বড় হাতের hex
     *
     * @param  array<string, string>  $params
     * @return array<string, mixed>
     */
    public function daraz(MarketplaceLink $link, string $path, array $params): array
    {
        $all = [...$params, 'app_key' => $link->secret('app_key'), 'timestamp' => (string) (int) (microtime(true) * 1000),
            'sign_method' => 'sha256', 'access_token' => $link->secret('access_token')];
        $all['sign'] = self::darazSign($path, $all, $link->secret('app_secret'));

        // ⛔ সবসময় POST-এর দেহে — চাবি ঠিকানায় (লগে) ওঠে না
        $response = Http::timeout(20)->asForm()->post(self::DARAZ_API.$path, $all);

        if (! $response->successful() || (string) $response->json('code', '0') !== '0') {
            throw new \RuntimeException('Daraz '.$path.': '.$response->status().' '.mb_substr((string) $response->json('message', ''), 0, 150));
        }

        return (array) $response->json();
    }

    /** @param array<string, string> $params */
    public static function darazSign(string $path, array $params, string $secret): string
    {
        unset($params['sign']);
        ksort($params);
        $base = $path;

        foreach ($params as $k => $v) {
            $base .= $k.$v;
        }

        return strtoupper(hash_hmac('sha256', $base, $secret));
    }

    // ── বাইরে: মজুদ আর দাম ───────────────────────────────────────

    /** ⓘ ফেরত: কতটা SKU পাঠানো হলো */
    public function pushStock(MarketplaceLink $link): int
    {
        $shop = $link->storefront;
        $ids = StorefrontProduct::query()->where('storefront_id', $shop->id)->pluck('product_id');
        $products = Product::query()->whereIn('id', $ids)->get();
        $shelf = $this->shelf->linesFor($shop, $products->all());
        $rows = [];

        foreach ($products as $p) {
            $line = $shelf[$p->id] ?? null;
            $open = $line !== null && $line->price !== null && in_array($line->state, [ShelfState::ON_SALE, ShelfState::LOW, ShelfState::SOLD_OUT, ShelfState::SOLD_OUT_HIDDEN], true);
            $rows[] = ['sku' => (string) $p->code, 'qty' => $open ? max(0, (int) bcadd(Money::of($line->sellable), '0', 0)) : 0, 'price' => $open ? Money::round($line->shownPrice(), 2) : null];
        }

        $sent = match ($link->kind) {
            'woocommerce' => $this->pushWoo($link, $rows),
            'shopify' => $this->pushShopify($link, $rows),
            default => $this->pushDaraz($link, $rows),
        };

        $link->forceFill(['last_push_at' => now(), 'last_error' => null])->save();

        return $sent;
    }

    /** @param list<array{sku: string, qty: int, price: string|null}> $rows */
    private function pushWoo(MarketplaceLink $link, array $rows): int
    {
        // ⛔ পাঠানোর ঠিক আগে আবার — নামের IP পরে ভেতরে সরলে (DNS rebinding) আমাদের সার্ভার ভেতরের ঠিকানা ডাকে না
        if (! \App\Core\Security\PublicAddress::ok((string) $link->secret('base_url'))) {
            throw new \RuntimeException('woocommerce address is not a public internet address');
        }
        $http = $this->woo($link)->withOptions(['allow_redirects' => false]);
        $base = rtrim($link->secret('base_url'), '/').'/wp-json/wc/v3/products';
        $sent = 0;

        foreach ($rows as $r) {
            $found = $http->get($base, ['sku' => $r['sku']])->json();
            $id = is_array($found) ? ($found[0]['id'] ?? null) : null;

            if ($id === null) {
                continue;
            }

            $http->put($base.'/'.(int) $id, array_filter(['manage_stock' => true, 'stock_quantity' => $r['qty'], 'regular_price' => $r['price']], fn ($v) => $v !== null))->throw();
            $sent++;
        }

        return $sent;
    }

    private function woo(MarketplaceLink $link): PendingRequest
    {
        return Http::timeout(20)->withBasicAuth($link->secret('consumer_key'), $link->secret('consumer_secret'));
    }

    /** @param list<array{sku: string, qty: int, price: string|null}> $rows */
    private function pushShopify(MarketplaceLink $link, array $rows): int
    {
        $url = 'https://'.$link->secret('shop_domain').'/admin/api/'.self::SHOPIFY_VERSION.'/graphql.json';
        $http = Http::timeout(20)->withHeaders(['X-Shopify-Access-Token' => $link->secret('admin_token')]);
        $location = 'gid://shopify/Location/'.preg_replace('/\D+/', '', $link->secret('location_id'));
        $sent = 0;

        foreach ($rows as $r) {
            $found = $http->post($url, ['query' => 'query($q:String!){productVariants(first:1,query:$q){nodes{id product{id} inventoryItem{id}}}}',
                'variables' => ['q' => 'sku:'.$r['sku']]])->throw()->json('data.productVariants.nodes.0');

            if (! is_array($found)) {
                continue;
            }

            $http->post($url, ['query' => 'mutation($i:InventorySetQuantitiesInput!){inventorySetQuantities(input:$i){userErrors{message}}}',
                'variables' => ['i' => ['name' => 'available', 'reason' => 'correction', 'ignoreCompareQuantity' => true,
                    'quantities' => [['inventoryItemId' => $found['inventoryItem']['id'], 'locationId' => $location, 'quantity' => $r['qty']]]]]])->throw();

            if ($r['price'] !== null) {
                $http->post($url, ['query' => 'mutation($p:ID!,$v:[ProductVariantsBulkInput!]!){productVariantsBulkUpdate(productId:$p,variants:$v){userErrors{message}}}',
                    'variables' => ['p' => $found['product']['id'], 'v' => [['id' => $found['id'], 'price' => $r['price']]]]])->throw();
            }

            $sent++;
        }

        return $sent;
    }

    /** @param list<array{sku: string, qty: int, price: string|null}> $rows */
    private function pushDaraz(MarketplaceLink $link, array $rows): int
    {
        $sent = 0;

        foreach (array_chunk($rows, 50) as $chunk) {
            $xml = '<Request><Product><Skus>';

            foreach ($chunk as $r) {
                $xml .= '<Sku><SellerSku>'.htmlspecialchars($r['sku'], ENT_XML1).'</SellerSku><Quantity>'.$r['qty'].'</Quantity>'
                    .($r['price'] !== null ? '<Price>'.$r['price'].'</Price>' : '').'</Sku>';
            }

            $this->daraz($link, '/product/price_quantity/update', ['payload' => $xml.'</Skus></Product></Request>']);
            $sent += count($chunk);
        }

        return $sent;
    }

    /** ⓘ রাতের/১৫ মিনিটের কাজ: এই কোম্পানির চালু জোড়া — Daraz টানা, তারপর মজুদ পাঠানো; একটার ভুল অন্যটাকে থামায় না */
    public function syncAll(): int
    {
        $done = 0;

        foreach (MarketplaceLink::query()->with('storefront')->where('is_active', true)->get() as $link) {
            try {
                if ($link->kind === 'daraz') {
                    $this->pullDaraz($link);
                }

                if ($link->push_stock) {
                    $this->pushStock($link);
                }

                $done++;
            } catch (Throwable $e) {
                $link->forceFill(['last_error' => mb_substr(class_basename($e).': '.$e->getMessage(), 0, 255)])->save();
            }
        }

        return $done;
    }
}
