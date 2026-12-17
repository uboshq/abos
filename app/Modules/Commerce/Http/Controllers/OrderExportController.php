<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ⭐ গ্যাপ ১৯ — অনলাইন অর্ডার CSV-তে নামানো (Shopify/BigCommerce-এর "Export orders"-এর মতো)।
 *
 * ⓘ হেডারের শাখার অর্ডার; তারিখ (সর্বোচ্চ MAX_DAYS দিন), দোকান আর অবস্থা দিয়ে ছাঁকা; সর্বোচ্চ MAX_ROWS সারি, টুকরো টুকরো পড়া।
 *    টাকা = বিক্রয় আদেশের মোট + ডেলিভারি চার্জ, অর্ডারের দিনের হিসাব — খাতার প্রতিবেদন নয় (সেটা হিসাবের পর্দায়)।
 * ⛔ কিছু বদলায় না; লেখার ঘর `=`/`+`/`-`/`@` দিয়ে শুরু হলে আগে `'` (স্প্রেডশিটের সূত্র নয়); চাবি `commerce.order.manage`।
 */
final class OrderExportController extends Controller implements HasMiddleware
{
    public const MAX_ROWS = 10000;

    public const MAX_DAYS = 366;

    public const COLUMNS = ['order_no', 'date', 'shop', 'status', 'fulfilment', 'pay_mode', 'payment_state', 'customer_code', 'customer',
        'ship_area', 'source', 'coupon', 'lines', 'total', 'delivery_charge', 'grand_total'];

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.order.manage'),
        ];
    }

    public function form(Request $request): View
    {
        return view('commerce::order.export', [
            'menu' => $this->menu->forUser($request->user()),
            'shops' => Storefront::query()->inViewedBranch()->orderBy('code')->get(),
            'filters' => $this->filters($request),
            'max' => self::MAX_ROWS,
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $f = $this->filters($request);

        $query = OnlineOrder::query()->inViewedBranch()
            ->with(['storefront', 'salesOrder' => fn ($q) => $q->withCount('lines'), 'customer', ...Customer::placeVia('customer')])
            ->whereBetween('created_at', [$f['from']->startOfDay(), $f['to']->endOfDay()])
            ->when($f['shop'], fn ($q, int $id) => $q->where('storefront_id', $id))
            ->when($f['status'], fn ($q, string $s) => $q->where('status', $s))
            ->orderBy('id');

        $name = 'online-orders-'.$f['from']->format('Ymd').'-'.$f['to']->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, self::COLUMNS);
            $left = self::MAX_ROWS;

            $query->chunkById(500, function ($orders) use ($out, &$left) {
                foreach ($orders as $o) {
                    if ($left-- <= 0) {
                        return false;
                    }

                    $total = (string) ($o->salesOrder?->total ?? '0');
                    $charge = (string) ($o->delivery_charge ?? '0');
                    fputcsv($out, [
                        $this->safe((string) ($o->salesOrder?->document_no ?? '#'.$o->id)),
                        $o->created_at?->format('Y-m-d H:i'),
                        $this->safe((string) $o->storefront?->code),
                        $o->status->value,
                        $o->fulfilment->value,
                        $o->pay_mode,
                        $o->payment_state,
                        $this->safe((string) $o->customer?->code),
                        $this->safe((string) $o->customer?->nameWithPoint()),
                        $this->safe((string) $o->ship_area),
                        $this->safe((string) $o->source),
                        $this->safe((string) $o->coupon_code),
                        (int) ($o->salesOrder?->lines_count ?? 0),
                        number_format((float) $total, 2, '.', ''),
                        number_format((float) $charge, 2, '.', ''),
                        number_format((float) bcadd($total, $charge, 4), 2, '.', ''),
                    ]);
                }

                return true;
            });

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{from: CarbonImmutable, to: CarbonImmutable, shop: ?int, status: ?string} */
    private function filters(Request $request): array
    {
        $date = function (string $key, CarbonImmutable $fallback) use ($request): CarbonImmutable {
            $v = $request->query($key);

            return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 ? (CarbonImmutable::createFromFormat('Y-m-d', $v) ?: $fallback) : $fallback;
        };

        $to = $date('to', CarbonImmutable::today());
        $from = $date('from', $to->subDays(29));

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        // ⛔ এক বছরের বেশি একবারে নয়
        if ($from->diffInDays($to) > self::MAX_DAYS) {
            $from = $to->subDays(self::MAX_DAYS);
        }

        $shop = $request->integer('shop') > 0 && Storefront::query()->inViewedBranch()->whereKey($request->integer('shop'))->exists() ? $request->integer('shop') : null;

        return ['from' => $from, 'to' => $to, 'shop' => $shop, 'status' => OnlineOrderStatus::tryFrom((string) $request->query('status'))?->value];
    }

    private function safe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
