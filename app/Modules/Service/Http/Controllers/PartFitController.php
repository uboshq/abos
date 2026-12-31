<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Product;
use App\Modules\Service\Models\PartFit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪১ — কোন যন্ত্রাংশ কোন মডেলে লাগে: দেখা (service.job.view), যোগ আর সরানো (service.price.manage); সব বদল খাতায়।
 */
final class PartFitController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:service.job.view'),
            new Middleware('can:service.price.manage', only: ['store', 'destroy']),
        ];
    }

    public function index(Request $request): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        $rows = PartFit::query()->with('product')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('brand', 'like', '%'.$q.'%')->orWhere('model', 'like', '%'.$q.'%')
                ->orWhereHas('product', fn ($p) => $p->where('code', 'like', '%'.$q.'%')->orWhere('name_en', 'like', '%'.$q.'%')->orWhere('name_bn', 'like', '%'.$q.'%'))))
            ->orderBy('brand')->orderBy('model')
            ->tap(Standard::on(dates: 'created_at', of: ['product_id'], by: 'created_by'))->paginate(PerPage::of())->withQueryString();

        return view('service::partfit.index', ['menu' => $this->menu->forUser($request->user()), 'rows' => $rows, 'q' => $q]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'part_code' => ['required', 'string', 'max:60'],
            'brand' => ['required', 'string', 'max:60'],
            'model' => ['nullable', 'string', 'max:80'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $code = trim($data['part_code']);
        $product = Product::query()->where('code', $code)->orWhere('barcode', $code)->first();
        $brand = trim($data['brand']);
        $model = trim((string) ($data['model'] ?? '')) ?: null;
        $request->validate(['part_code' => [function (string $a, $v, \Closure $fail) use ($product, $code, $brand, $model): void {
            if ($product === null) {
                $fail(__('service::validation.part_unknown', ['code' => $code]));
            } elseif (PartFit::query()->where('product_id', $product->id)->whereRaw('LOWER(brand) = ?', [mb_strtolower($brand)])
                ->when($model === null, fn ($q) => $q->whereNull('model'), fn ($q) => $q->whereRaw('LOWER(model) = ?', [mb_strtolower((string) $model)]))->exists()) {
                $fail(__('service::validation.fit_exists'));
            }
        }]]);
        PartFit::query()->create(['product_id' => $product->id, 'brand' => $brand, 'model' => $model, 'note' => $data['note'] ?? null, 'created_by' => $request->user()?->id]);

        return redirect()->route('service.fit.index')->with('saved', __('service::message.fit_added'));
    }

    public function destroy(PartFit $fit): RedirectResponse
    {
        $fit->delete();

        return redirect()->route('service.fit.index')->with('saved', __('service::message.fit_removed'));
    }
}
