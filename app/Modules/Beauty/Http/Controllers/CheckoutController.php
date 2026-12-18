<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ সেবা শেষে বিল (বিউটি B0, নমুনা ট্যাব ৫) — ফর্ম পড়ে [[BeautyCheckout]]-কে দেয়; বিল কাউন্টারে ধরে রাখা থাকে।
 * ⓘ সেবার ঘরে কেবল সেবা-পণ্য; খুচরা পণ্য কোড বা বারকোডে (দোকানে হাজার পণ্য, তালিকা নয়)।
 */
final class CheckoutController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public function create(Request $request, QueueTicket $ticket): View
    {
        return view('beauty::foh.checkout.form', [
            'menu' => $this->menu->forUser($request->user()),
            'ticket' => $ticket,
            'services' => Product::query()->active()->where('is_service', true)->orderBy('name_en')->get()
                ->mapWithKeys(fn (Product $p) => [$p->id => $p->name().' · ৳'.\App\Core\Support\Money::format((string) $p->sale_price)])->all(),
            'warehouses' => Warehouse::query()->orderByDesc('is_default')->orderBy('name')->get()->mapWithKeys(fn ($w) => [$w->id => $w->name])->all(),
            'accounts' => app(VoucherService::class)->moneyAccounts()->mapWithKeys(fn ($a) => [$a->id => $a->code.' · '.$a->name()])->all(),
        ]);
    }

    public function store(Request $request, QueueTicket $ticket, BeautyCheckout $checkout): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::in(Warehouse::query()->pluck('id')->all())],
            'services' => ['array', 'max:12'],
            'services.*.product_id' => ['nullable', 'integer'],
            'services.*.rate' => ['nullable', 'numeric', 'min:0'],
            'services.*.by' => ['nullable', 'string', 'max:60'],
            'products' => ['array', 'max:12'],
            'products.*.code' => ['nullable', 'string', 'max:64'],
            'products.*.qty' => ['nullable', 'numeric', 'gt:0'],
            'products.*.rate' => ['nullable', 'numeric', 'min:0'],
            'products.*.by' => ['nullable', 'string', 'max:60'],
            'tips' => ['array', 'max:6'],
            'tips.*.name' => ['nullable', 'string', 'max:80'],
            'tips.*.amount' => ['nullable', 'numeric', 'min:0'],
            'money_account_id' => ['nullable', 'integer'],
        ]);

        // ⓘ কোড বা বারকোড → পণ্য; না মিললে ফর্মেই থামে
        $products = [];
        foreach ($data['products'] ?? [] as $i => $row) {
            $code = trim((string) ($row['code'] ?? ''));
            if ($code === '') {
                continue;
            }
            $product = Product::query()->where(fn ($q) => $q->where('code', $code)->orWhere('barcode', $code))->first();
            if ($product === null) {
                return back()->withInput()->withErrors(["products.$i.code" => __('beauty::foh.checkout.no_product')]);
            }
            $products[] = ['product_id' => $product->id, 'qty' => $row['qty'] ?? null, 'rate' => $row['rate'] ?? null, 'by' => $row['by'] ?? null];
        }

        $made = $checkout->bill($ticket, (int) $data['warehouse_id'], array_values($data['services'] ?? []), $products,
            array_values($data['tips'] ?? []), isset($data['money_account_id']) ? (int) $data['money_account_id'] : null);

        return redirect()->route('beauty.queue.index')->with('status', __('beauty::foh.checkout.billed', ['no' => $made['invoice']->document_no]));
    }
}
