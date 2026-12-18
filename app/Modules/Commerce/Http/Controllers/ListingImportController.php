<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\ProductPage;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\ProductPages;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ⭐ গ্যাপ ১০ — দোকানে পণ্য তোলা আর পণ্যের পাতা একসাথে, CSV দিয়ে (Shopify-র "Import products"-এর মতো)।
 *
 * ⓘ কলাম: shop_code, product_code (বাধ্যতামূলক); published (1/0, খালি = নতুনটা প্রকাশিত, পুরনোটা যেমন ছিল);
 *    slug, title_en, title_bn, seo_title, seo_description, description_en, description_bn (দিলে পণ্যের পাতা)।
 * ⛔ সব-না-কিছুই-না: একটা সারিও ভুল হলে কিছুই বদলায় না, ভুলগুলো সারির নম্বরসহ ফেরে। কেবল হেডারের শাখার দোকান, কোম্পানির পণ্য;
 *    পাতার ঠিকানা কোম্পানিতে একটাই; বদলালে পুরনো ঠিকানা 301 ([[ProductPages::moved()]])। দাম বা মজুদ এখানে নয় — দামের তালিকা আর গুদামেই।
 * ⓘ "এখনকার তালিকা নামান" একই কলামে — নামিয়ে বদলে আবার তোলা যায়; ঘর `=`/`+`/`-`/`@` দিয়ে শুরু হলে আগে `'` (স্প্রেডশিটের সূত্র নয়)।
 */
final class ListingImportController extends Controller implements HasMiddleware
{
    public const COLUMNS = ['shop_code', 'product_code', 'published', 'slug', 'title_en', 'title_bn', 'seo_title', 'seo_description', 'description_en', 'description_bn'];

    public const MAX_ROWS = 2000;

    /** ⓘ ভুল দেখানো হয় প্রথম কয়টা পর্যন্ত */
    private const SHOW_ERRORS = 25;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.listing.manage'),
        ];
    }

    public function form(Request $request): View
    {
        return view('commerce::listing.import', [
            'menu' => $this->menu->forUser($request->user()),
            'columns' => self::COLUMNS,
            'max' => self::MAX_ROWS,
        ]);
    }

    /** ⓘ এখনকার তালিকা, আমদানির একই কলামে (হেডারের শাখার দোকানগুলোর) */
    public function template(): StreamedResponse
    {
        $shops = Storefront::query()->inViewedBranch()->pluck('code', 'id');
        $rows = StorefrontProduct::query()->whereIn('storefront_id', $shops->keys())->orderBy('storefront_id')->orderBy('id')->limit(self::MAX_ROWS)->get();
        $products = Product::query()->whereIn('id', $rows->pluck('product_id'))->pluck('code', 'id');
        $pages = ProductPage::query()->whereIn('product_id', $rows->pluck('product_id'))->get()->keyBy('product_id');

        return response()->streamDownload(function () use ($rows, $shops, $products, $pages) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, self::COLUMNS);

            foreach ($rows as $row) {
                $page = $pages->get($row->product_id);
                fputcsv($out, array_map(fn ($v) => $this->safe((string) $v), [
                    $shops[$row->storefront_id] ?? '', $products[$row->product_id] ?? '', $row->published ? '1' : '0',
                    $page?->slug, $page?->title_en, $page?->title_bn, $page?->seo_title, $page?->seo_description, $page?->description_en, $page?->description_bn,
                ]));
            }

            fclose($out);
        }, 'shop-listings.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $rows = $this->read((string) $request->file('file')?->getRealPath());

        $shops = Storefront::query()->inViewedBranch()->get()->keyBy(fn (Storefront $s) => mb_strtolower((string) $s->code));
        $codes = array_values(array_unique(array_filter(array_map(fn (array $r) => $r['product_code'], $rows))));
        $products = Product::query()->whereIn('code', $codes)->get()->keyBy(fn (Product $p) => (string) $p->code);
        $errors = [];
        $plan = [];
        $seenPair = [];
        $slugOwner = [];

        foreach ($rows as $n => $r) {
            $line = $n + 2;
            $shop = $shops->get(mb_strtolower($r['shop_code']));
            $product = $products->get($r['product_code']);

            if ($shop === null) {
                $errors[] = __('commerce::listing_import.bad_shop', ['line' => $line, 'code' => $r['shop_code']]);

                continue;
            }

            if ($product === null) {
                $errors[] = __('commerce::listing_import.bad_product', ['line' => $line, 'code' => $r['product_code']]);

                continue;
            }

            if (isset($seenPair[$shop->id.'|'.$product->id])) {
                $errors[] = __('commerce::listing_import.twice', ['line' => $line, 'first' => $seenPair[$shop->id.'|'.$product->id]]);

                continue;
            }

            $seenPair[$shop->id.'|'.$product->id] = $line;
            $published = match (mb_strtolower($r['published'])) {
                '' => null,
                '1', 'yes', 'y', 'true' => true,
                '0', 'no', 'n', 'false' => false,
                default => 'bad',
            };

            if ($published === 'bad') {
                $errors[] = __('commerce::listing_import.bad_published', ['line' => $line]);

                continue;
            }

            $page = $this->pageData($r, $line, $product, $errors, $slugOwner);
            $plan[] = ['shop' => $shop, 'product' => $product, 'published' => $published, 'page' => $page];
        }

        if ($rows === []) {
            $errors[] = __('commerce::listing_import.empty');
        }

        if ($errors !== []) {
            $more = count($errors) - self::SHOW_ERRORS;
            $shown = array_slice($errors, 0, self::SHOW_ERRORS);

            if ($more > 0) {
                $shown[] = __('commerce::listing_import.more', ['n' => $more]);
            }

            throw ValidationException::withMessages(['file' => $shown]);
        }

        $by = (int) $request->user()->id;
        $counts = DB::transaction(fn () => $this->apply($plan, $by));

        return redirect()->route('commerce.listing.import')->with('saved', __('commerce::listing_import.done', $counts));
    }

    /**
     * @param  list<array{shop: Storefront, product: Product, published: bool|null, page: array<string, string|null>|null}>  $plan
     * @return array{listed: int, changed: int, pages: int}
     */
    private function apply(array $plan, int $by): array
    {
        $listed = 0;
        $changed = 0;
        $pages = 0;

        foreach ($plan as $p) {
            $row = StorefrontProduct::query()->where('storefront_id', $p['shop']->id)->where('product_id', $p['product']->id)->lockForUpdate()->first();

            if ($row === null) {
                StorefrontProduct::query()->create(['storefront_id' => $p['shop']->id, 'product_id' => $p['product']->id,
                    'published' => $p['published'] ?? true, 'created_by' => $by]);
                $listed++;
            } elseif ($p['published'] !== null && (bool) $row->published !== $p['published']) {
                $row->forceFill(['published' => $p['published']])->save();
                $changed++;
            }

            if ($p['page'] !== null) {
                $page = ProductPage::query()->where('product_id', $p['product']->id)->lockForUpdate()->first()
                    ?? new ProductPage(['product_id' => $p['product']->id, 'created_by' => $by]);
                $from = $page->exists ? (string) $page->slug : '';
                $page->fill($p['page']);

                if ($page->isDirty() || ! $page->exists) {
                    $page->save();
                    app(ProductPages::class)->moved($page, $from, $by);
                    $pages++;
                }
            }
        }

        return ['listed' => $listed, 'changed' => $changed, 'pages' => $pages];
    }

    /**
     * ⓘ পাতার ঘর — কিছুই না দিলে পাতা ছোঁয়া হয় না; দিলে ঠিকানা আর ইংরেজি শিরোনাম লাগে (আগের পাতা থেকে নেওয়া যায়)
     *
     * @param  array<string, string>  $r
     * @param  list<string>  $errors
     * @param  array<string, int>  $slugOwner  ফাইলের ভেতরে কোন ঠিকানা কোন পণ্যের
     * @return array<string, string|null>|null
     */
    private function pageData(array $r, int $line, Product $product, array &$errors, array &$slugOwner): ?array
    {
        $fields = ['slug', 'title_en', 'title_bn', 'seo_title', 'seo_description', 'description_en', 'description_bn'];

        if (collect($fields)->every(fn (string $f) => $r[$f] === '')) {
            return null;
        }

        $existing = ProductPage::query()->where('product_id', $product->id)->first();
        $data = [];

        foreach ($fields as $f) {
            $data[$f] = $r[$f] !== '' ? $r[$f] : $existing?->{$f};
        }

        $limits = ['slug' => 120, 'title_en' => 255, 'title_bn' => 255, 'seo_title' => 70, 'seo_description' => 160, 'description_en' => 20000, 'description_bn' => 20000];

        foreach ($limits as $f => $max) {
            if ($data[$f] !== null && mb_strlen((string) $data[$f]) > $max) {
                $errors[] = __('commerce::listing_import.too_long', ['line' => $line, 'field' => $f, 'max' => $max]);

                return null;
            }
        }

        $slug = (string) ($data['slug'] ?? '');

        if ($slug === '' || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1 || blank($data['title_en'])) {
            $errors[] = __('commerce::listing_import.bad_page', ['line' => $line]);

            return null;
        }

        $taken = ProductPage::query()->where('slug', $slug)->where('product_id', '!=', $product->id)->exists();

        if ($taken || (isset($slugOwner[$slug]) && $slugOwner[$slug] !== (int) $product->id)) {
            $errors[] = __('commerce::listing_import.slug_taken', ['line' => $line, 'slug' => $slug]);

            return null;
        }

        $slugOwner[$slug] = (int) $product->id;

        return $data;
    }

    /** @return list<array<string, string>> */
    private function read(string $path): array
    {
        $fh = $path !== '' ? fopen($path, 'rb') : false;

        if ($fh === false) {
            throw ValidationException::withMessages(['file' => __('commerce::listing_import.unreadable')]);
        }

        $head = fgetcsv($fh, 0, ',', '"', '');

        if (! is_array($head)) {
            fclose($fh);

            throw ValidationException::withMessages(['file' => __('commerce::listing_import.empty')]);
        }

        $head = array_map(fn ($h) => mb_strtolower(trim(preg_replace('/^\x{FEFF}/u', '', (string) $h) ?? '')), $head);

        if (! in_array('shop_code', $head, true) || ! in_array('product_code', $head, true)) {
            fclose($fh);

            throw ValidationException::withMessages(['file' => __('commerce::listing_import.bad_head')]);
        }

        $rows = [];

        while (($cells = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            if ($cells === [null] || implode('', array_map('strval', $cells)) === '') {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                fclose($fh);

                throw ValidationException::withMessages(['file' => __('commerce::listing_import.too_many', ['max' => self::MAX_ROWS])]);
            }

            $row = [];

            foreach (self::COLUMNS as $col) {
                $i = array_search($col, $head, true);
                // ⓘ নামানো ফাইলের `'` (সূত্র-ঠেকানো) ফেরার পথে তুলে ফেলা
                $row[$col] = $i === false ? '' : preg_replace("/^'(?=[=+\\-@])/", '', trim((string) ($cells[$i] ?? ''))) ?? '';
            }

            $rows[] = $row;
        }

        fclose($fh);

        return $rows;
    }

    /** ⛔ স্প্রেডশিটে সূত্র হয়ে না চলে */
    private function safe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
