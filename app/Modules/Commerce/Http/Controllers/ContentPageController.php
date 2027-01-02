<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\ContentPage;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ দোকানের নিজের পাতা — তালিকা আর ফর্ম (ছোট CMS; Shopify "Pages"-এর মতো)। হেডারের শাখার দোকানগুলোর; বদলাতে [[commerce.shop.manage]]।
 * ⓘ লেখা Markdown ([[ContentPage::html()]]), পণ্য "কোড" প্রতি লাইনে — কেবল সেই দোকানে প্রকাশিত।
 */
final class ContentPageController extends Controller implements HasMiddleware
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
        $editing = $request->integer('edit') > 0
            ? ContentPage::query()->whereIn('storefront_id', Storefront::viewedIds())->find($request->integer('edit'))
            : null;

        return view('commerce::content.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => ContentPage::query()->with('storefront')->whereIn('storefront_id', Storefront::viewedIds())
                ->orderBy('storefront_id')->orderBy('sort')->orderBy('id')
                ->tap(Standard::on(dates: 'created_at', of: ['storefront_id'], by: 'created_by', find: ['title_en', 'title_bn', 'slug', 'storefront']))->paginate(\App\Core\Support\PerPage::of()),
            'shops' => Storefront::query()->inViewedBranch()->orderBy('code')->get()->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name_en])->all(),
            'editing' => $editing,
            'codes' => $editing ? Product::query()->whereIn('id', (array) ($editing->products ?? []))->pluck('code', 'id')->all() : [],
            'canManage' => $request->user()?->can('commerce.shop.manage') ?? false,
        ]);
    }

    public function save(Request $request, ?ContentPage $page = null): RedirectResponse
    {
        abort_if($page !== null && ! Storefront::viewedIds()->whereKey($page->storefront_id)->exists(), 404);

        $shops = Storefront::query()->inViewedBranch()->pluck('id')->all();
        $data = $request->validate([
            'storefront_id' => ['required', 'integer', Rule::in($shops)],
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('commerce_content_pages', 'slug')->where('storefront_id', (int) $request->input('storefront_id'))->ignore($page?->id)],
            'title_en' => ['required', 'string', 'max:160'],
            'title_bn' => ['nullable', 'string', 'max:160'],
            'body_en' => ['nullable', 'string', 'max:'.ContentPage::MAX_BODY],
            'body_bn' => ['nullable', 'string', 'max:'.ContentPage::MAX_BODY],
            'seo_description' => ['nullable', 'string', 'max:300'],
            'products' => ['nullable', 'string', 'max:1000'],
            'sort' => ['nullable', 'integer', 'between:0,9999'],
        ]);

        $values = [...$data, 'products' => $this->products((int) $data['storefront_id'], (string) ($data['products'] ?? '')),
            'sort' => (int) ($data['sort'] ?? 0), 'is_published' => $request->boolean('is_published'), 'in_footer' => $request->boolean('in_footer')];

        $row = $page ?? new ContentPage(['company_id' => CompanyContext::id(), 'created_by' => $request->user()?->id]);
        $row->fill($values)->save();

        return redirect()->route('commerce.content.index', ['edit' => $row->id])->with('saved', __('commerce::content.saved'));
    }

    public function destroy(ContentPage $page): RedirectResponse
    {
        abort_unless(Storefront::viewedIds()->whereKey($page->storefront_id)->exists(), 404);
        $page->delete();

        return redirect()->route('commerce.content.index')->with('saved', __('commerce::content.deleted'));
    }

    /** @return list<int> কোড (বা বারকোড) প্রতি লাইনে → এই দোকানে প্রকাশিত পণ্যের id; অচেনা বা অপ্রকাশিত হলে ফেরানো */
    private function products(int $shopId, string $text): array
    {
        $published = StorefrontProduct::query()->where('storefront_id', $shopId)->where('published', true)->pluck('product_id')->all();
        $out = [];
        $bad = [];

        foreach (preg_split('/[\r\n,]+/', trim($text)) ?: [] as $code) {
            $code = trim($code);

            if ($code === '') {
                continue;
            }

            $id = Product::query()->where('code', $code)->value('id') ?? Product::query()->where('barcode', $code)->value('id');

            if ($id === null || ! in_array((int) $id, array_map('intval', $published), true)) {
                $bad[] = $code;

                continue;
            }

            $out[(int) $id] = (int) $id;
        }

        if ($bad !== [] || count($out) > ContentPage::MAX_PRODUCTS) {
            throw ValidationException::withMessages(['products' => __('commerce::content.refuse.products', ['codes' => implode(', ', array_slice($bad, 0, 5)), 'max' => ContentPage::MAX_PRODUCTS])]);
        }

        return array_values($out);
    }
}
