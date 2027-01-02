<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\Cart;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ গ্যাপ ৪৯ — ছেড়ে যাওয়া চেকআউট (Shopify abandoned checkouts, BigCommerce abandoned cart report, Magento abandoned carts):
 *    চেকআউটে লেখা অথচ অর্ডার হয়নি এমন কার্ট, অবস্থা ধরে ছাঁকা, আর গত ৩০ দিনে কতগুলো পরে অর্ডার হলো।
 * ⓘ কেবল দেখা — মনে করানো আগের মতো সম্মতিতেই ([[CartReminders]])।
 * ⛔ ফোন পুরো দেখায় কেবল ক্রেতা "মনে করিয়ে দিন"-এ টিক দিলে; নইলে শেষ তিন অঙ্ক বাদে ঢাকা।
 * ⛔ হেডারের শাখার দোকান কেবল ([[Storefront::viewedIds()]])।
 */
final class AbandonedCartController extends Controller implements HasMiddleware
{
    public const STATUSES = [Cart::OPEN, Cart::CONVERTED, Cart::STOPPED, Cart::EXPIRED];

    /** ⓘ এর কম পুরনো খোলা কার্ট এখনো চেকআউট চলছে ধরা — তালিকায় নয় */
    public const QUIET_MINUTES = 60;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:commerce.view')];
    }

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), self::STATUSES, true) ? PhoneInput::text($request, 'status') : Cart::OPEN;
        $shopIds = Storefront::viewedIds();

        $rows = Cart::query()->with(['storefront', 'customer'])->whereIn('storefront_id', $shopIds)->where('status', $status)
            ->when($status === Cart::OPEN, fn ($q) => $q->where('updated_at', '<=', now()->subMinutes(self::QUIET_MINUTES)))
            ->latest('updated_at')->latest('id')
            ->tap(Standard::on(dates: 'created_at', of: ['customer_id', 'storefront_id'], find: ['name', 'phone', 'customer', 'storefront']))->paginate(PerPage::of())->withQueryString();

        $recent = Cart::query()->whereIn('storefront_id', $shopIds)->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n);
        $ids = $rows->getCollection()->flatMap(fn (Cart $c) => array_map(fn ($l) => (int) ($l['product_id'] ?? 0), (array) $c->lines))->unique()->all();

        return view('commerce::abandoned.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'status' => $status,
            'names' => Product::query()->whereIn('id', $ids)->pluck('name_en', 'id'),
            'recent' => ['all' => $recent->sum(), 'converted' => (int) ($recent[Cart::CONVERTED] ?? 0)],
        ]);
    }

    /** ⓘ "01712345678" → "••••••••678" */
    public static function masked(?string $phone): string
    {
        $digits = (string) preg_replace('/\D+/', '', (string) $phone);

        return $digits === '' ? '—' : str_repeat('•', max(0, strlen($digits) - 3)).substr($digits, -3);
    }
}
