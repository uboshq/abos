<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\Bundle;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ E3 (1 Jan 2028) — কিটের তালিকা আর ফর্ম: দোকান, নাম, উপাদান ("কোড পরিমাণ" প্রতি লাইনে), চালু/বন্ধ ([[Bundles]])।
 * ⓘ উপাদান কেবল সেই দোকানে প্রকাশিত পণ্য; কিটের নিজের দাম বা ছাড় নেই।
 */
final class BundleController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.listing.manage', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        $editing = $request->integer('edit') > 0
            ? Bundle::query()->with('items.product')->whereIn('storefront_id', Storefront::viewedIds())->find($request->integer('edit'))
            : null;

        return view('commerce::bundle.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => Bundle::query()->with(['storefront', 'items.product'])->whereIn('storefront_id', Storefront::viewedIds())
                ->orderBy('storefront_id')->orderBy('sort')->orderBy('id')
                ->tap(Standard::on(dates: 'created_at', active: 'is_active', of: ['storefront_id'], by: 'created_by', find: ['name_en', 'name_bn', 'storefront', 'items.product']))->paginate(\App\Core\Support\PerPage::of()),
            'shops' => Storefront::query()->inViewedBranch()->orderBy('code')->get()->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name_en])->all(),
            'editing' => $editing,
            'canManage' => $request->user()?->can('commerce.listing.manage') ?? false,
        ]);
    }

    public function save(Request $request, ?Bundle $bundle = null): RedirectResponse
    {
        abort_if($bundle !== null && ! Storefront::query()->inViewedBranch()->whereKey($bundle->storefront_id)->exists(), 404);

        $data = $request->validate([
            'storefront_id' => ['required', 'integer', Rule::in(Storefront::query()->inViewedBranch()->pluck('id')->all())],
            'name_en' => ['required', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'items' => ['required', 'string', 'max:2000'],
            'sort' => ['nullable', 'integer', 'between:0,9999'],
        ]);

        $items = $this->parse((int) $data['storefront_id'], (string) $data['items']);

        DB::transaction(function () use ($request, $bundle, $data, $items) {
            $values = ['storefront_id' => (int) $data['storefront_id'], 'name_en' => $data['name_en'], 'name_bn' => $data['name_bn'] ?? null,
                'sort' => (int) ($data['sort'] ?? 0), 'is_active' => $request->boolean('is_active')];
            $row = $bundle ?? new Bundle(['company_id' => CompanyContext::id(), 'created_by' => $request->user()?->id]);
            $row->fill($values)->save();
            $row->items()->delete();

            foreach ($items as $productId => $qty) {
                $row->items()->create(['product_id' => $productId, 'qty' => $qty]);
            }
        });

        return redirect()->route('commerce.bundle.index')->with('saved', __('commerce::bundle.saved'));
    }

    /** ⓘ কিট মোছা — পুরনো অর্ডারে কিটের নাম আর উপাদান নিজের সারিতে রাখা আছে (commerce_orders.kits), তাই কিছু হারায় না */
    public function destroy(Bundle $bundle): RedirectResponse
    {
        abort_unless(Storefront::query()->inViewedBranch()->whereKey($bundle->storefront_id)->exists(), 404);
        $bundle->delete();

        return redirect()->route('commerce.bundle.index')->with('saved', __('commerce::bundle.deleted'));
    }

    /** @return array<int, string> product_id => qty */
    private function parse(int $shopId, string $text): array
    {
        $published = StorefrontProduct::query()->where('storefront_id', $shopId)->where('published', true)->pluck('product_id')->all();
        $out = [];
        $bad = [];
        $twice = [];
        $whole = [];

        foreach (preg_split('/\R/', trim($text)) ?: [] as $row) {
            $row = trim($row);

            if ($row === '') {
                continue;
            }

            $parts = preg_split('/[\s,;]+/', $row) ?: [];
            $code = (string) ($parts[0] ?? '');
            $qty = (string) ($parts[1] ?? '1');
            // ⓘ কোড আগে; না মিললে বারকোড — একই বারকোড একাধিক পণ্যে থাকলে আটকানো (abos-64)
            $found = Product::query()->with('unit')->where('code', $code)->get();
            $found = $found->isEmpty() ? Product::query()->with('unit')->where('barcode', $code)->get() : $found;

            if ($found->count() > 1) {
                $twice[] = $row;

                continue;
            }

            $product = $found->first();
            $id = $product?->id;

            if ($id === null || ! in_array($id, $published, false) || preg_match('/^\d+(\.\d{1,4})?$/', $qty) !== 1 || bccomp($qty, '0', 4) <= 0) {
                $bad[] = $row;

                continue;
            }

            // ⓘ একক ভাঙা না গেলে পূর্ণ সংখ্যা (abos-64)
            if (! (bool) ($product->unit?->allows_fraction ?? false) && bccomp($qty, bcadd($qty, '0', 0), 4) !== 0) {
                $whole[] = $row;

                continue;
            }

            $out[(int) $id] = bcadd($out[(int) $id] ?? '0', $qty, 4);
        }

        if ($twice !== []) {
            throw ValidationException::withMessages(['items' => __('commerce::bundle.refuse.barcode_twice', ['rows' => implode(', ', array_slice($twice, 0, 5))])]);
        }

        if ($whole !== []) {
            throw ValidationException::withMessages(['items' => __('commerce::bundle.refuse.decimal', ['rows' => implode(', ', array_slice($whole, 0, 5))])]);
        }

        if ($bad !== [] || count($out) < 2 || count($out) > Bundle::MAX_ITEMS) {
            throw ValidationException::withMessages(['items' => $bad !== []
                ? __('commerce::bundle.refuse.rows', ['rows' => implode(', ', array_slice($bad, 0, 5))])
                : __('commerce::bundle.refuse.count', ['max' => Bundle::MAX_ITEMS])]);
        }

        return $out;
    }
}
