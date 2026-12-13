<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ একটা মডেলের রং — 12 Dec 2026, মালিকের "ওকে" দেওয়া ক্রয় কাউন্টার (নমুনা পর্দা 2: সারিতে রঙের ফিতা, "+ রং")।
 *
 * ⓘ প্রতিটা রং নিজেই একটা পণ্য ([[Product]]-এর `variant_of_id`): নিজের কোড, নিজের EAN-13, নিজের স্টক। ⭐ তাই IMEI/সিরিয়াল
 *   সেই রং-পণ্যের সাথেই বাঁধা — পিসটা যে বিল-লাইনে ঢোকে, লাইনের পণ্যটাই রং।
 * ⓘ নতুন রং [[ProductService::create()]] দিয়েই তৈরি হয় — একই নাম, কোড আর বারকোডের পাহারা, একই শাখা; আলাদা কোনো পথ নয়।
 *
 * ⛔ রঙের রং হয় না (এক ধাপ): "Redmi Note 14 › নীল › গাঢ় নীল" কেউ খুঁজে পেত না, আর স্টক তিন জায়গায় ছড়াত।
 * ⓘ মডেলের নিজের স্টক থাকলে সেটা থাকে ("রং লেখা নেই") — পুরনো দোকানের পুরনো মাল হারায় না, শুধু নতুন মাল রঙে ওঠে।
 */
final class ProductVariants
{
    public const MAX_LABEL = 40;

    /** ⓘ ফিতার রং: #rrggbb — লেখা রং (CSS-এর যেকোনো কিছু) নয়, পাতায় সরাসরি বসে বলে */
    public const SWATCH = '/^#[0-9a-fA-F]{6}$/';

    public function __construct(private readonly ProductService $products) {}

    /** মডেলের রংগুলো, নাম ধরে @return Collection<int, Product> */
    public function colours(Product $model): Collection
    {
        return $model->variants()->get();
    }

    /** মডেলের নিজের জায়গা — রং হলে তার মডেল, নাহলে নিজেই */
    public function modelOf(Product $product): Product
    {
        return $product->variant_of_id !== null ? ($product->variantOf ?? $product) : $product;
    }

    /**
     * নতুন রং — মডেলের সব কিছু নিয়ে (শ্রেণি, ব্র্যান্ড, একক, কর, সিরিয়াল/লট ধরা, দাম), নিজের কোড আর নামে।
     *
     * ⛔ বারকোড নেওয়া হয় না: বাক্সের EAN-13 প্রতিটা রঙে আলাদা — স্ক্যান করে বা "বারকোড তৈরি" (F5) দিয়ে বসে।
     */
    public function addColour(Product $model, string $label, ?string $swatch = null): Product
    {
        $label = trim(preg_replace('/\s+/u', ' ', $label) ?? '');
        $swatch = $swatch !== null && trim($swatch) !== '' ? trim($swatch) : null;

        if ($model->variant_of_id !== null) {
            throw ValidationException::withMessages(['label' => __('inventory::variant.no_colour_of_a_colour')]);
        }
        if ($label === '' || mb_strlen($label) > self::MAX_LABEL) {
            throw ValidationException::withMessages(['label' => __('inventory::variant.label_needed', ['max' => self::MAX_LABEL])]);
        }
        if ($swatch !== null && preg_match(self::SWATCH, $swatch) !== 1) {
            throw ValidationException::withMessages(['swatch' => __('inventory::variant.swatch_bad')]);
        }

        /*
         * ⛔ মজুদ-থাকা পণ্যে রং নয় — রং যোগ হলে মডেল আর বিক্রি হয় না ([[refuseModels()]]), তাই তাকের মাল, অর্ডারে
         *   ধরা, আটকানো বা ফ্রি মাল আটকে যেত। আগে মালটা বেচে/সরিয়ে শূন্য করতে হয়, নয়তো নতুন মডেল খুলে রং দিতে হয়।
         */
        $states = app(StockService::class)->statesFor($model);
        foreach (['floor', 'reserved', 'hold', 'free', 'free_reserved', 'unplaced', 'unplaced_free'] as $state) {
            if (bccomp((string) ($states[$state] ?? '0'), '0', 4) !== 0) {
                throw ValidationException::withMessages(['label' => __('inventory::variant.model_has_stock', ['product' => $model->name()])]);
            }
        }
        $taken = $model->variants()->get(['variant_label'])
            ->contains(fn (Product $v) => mb_strtolower((string) $v->variant_label) === mb_strtolower($label));
        if ($taken) {
            throw ValidationException::withMessages(['label' => __('inventory::variant.label_taken', ['label' => $label])]);
        }

        $branchIds = $model->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();

        return $this->products->create([
            'code' => $this->nextCode($model),
            'name_en' => trim($model->name_en.' · '.$label),
            'name_bn' => $model->name_bn !== null && $model->name_bn !== '' ? trim($model->name_bn.' · '.$label) : null,
            'brand_id' => $model->brand_id,
            'category_id' => $model->category_id,
            'brand' => $model->getAttribute('brand'),
            'category' => $model->getAttribute('category'),
            'unit_id' => $model->unit_id,
            'tax_id' => $model->tax_id,
            'track_batch' => (bool) $model->getAttribute('track_batch'),
            'qc_required' => (bool) $model->getAttribute('qc_required'),
            'track_serial' => $model->getAttribute('track_serial'),
            'purchase_price' => $model->purchase_price,
            'sale_price' => $model->sale_price,
            'pricing_anchor' => $model->getAttribute('pricing_anchor'),
            'pricing_pct' => $model->getAttribute('pricing_pct'),
            // ⓘ মডেলটা সদ্য তৈরি হলে ডাটাবেজের ডিফল্ট (০) মেমোরিতে নেই — null পাঠালে NOT NULL ঘরে সংরক্ষণ ভাঙত
            'reorder_level' => $model->getAttribute('reorder_level') ?? '0',
            'variant_of_id' => $model->id,
            'variant_label' => $label,
            'variant_swatch' => $swatch,
            ...($branchIds !== [] ? ['branch_table' => '1', 'branch_ids' => $branchIds] : []),
        ]);
    }

    /** মডেলের কোড-1, -2 … — প্রথম যেটা খালি (মোছা রঙের কোডও আর ফেরে না) */
    private function nextCode(Product $model): string
    {
        $n = Product::withTrashed()->where('variant_of_id', $model->id)->count();

        do {
            $n++;
            $code = $model->code.'-'.$n;
        } while (Product::withTrashed()->where('code', $code)->exists());

        return $code;
    }

    /**
     * ⛔ রঙ-আছে মূল মডেল কোনো বিক্রির কাগজে নয় — POS, সরাসরি বিক্রি, ইনভয়েস, সেলস অর্ডার, ডেলিভারি অর্ডার আর চালান
     *   সবাই এটা ডাকে (CO, ১২ ডিসেম্বর ২০২৬)। মডেলের নিজের মজুদ থাকে না (ক্রয় ঢোকে রং ধরে), তাই মডেলের লাইন স্টকে
     *   বসলে খাতায় ভূতুড়ে মাল আর কোন রঙের IMEI গেল তার অজানা থাকত। ⓘ মুছে ফেলা রং গোনা হয় না
     *   ([[Product::scopeNotAColourModel()]])।
     *
     * @param  array<int|string, array<string, mixed>>  $lines
     */
    public function refuseModels(array $lines, string $field = 'lines'): void
    {
        $ids = array_values(array_unique(array_filter(array_map(fn ($l) => (int) (is_array($l) ? ($l['product_id'] ?? 0) : 0), $lines))));

        if ($ids === []) {
            return;
        }

        $models = Product::query()->whereKey($ids)->whereHas('variants')->with('variants')->get()->keyBy('id');

        if ($models->isEmpty()) {
            return;
        }

        foreach ($lines as $i => $line) {
            $model = $models->get((int) (is_array($line) ? ($line['product_id'] ?? 0) : 0));

            if ($model !== null) {
                throw ValidationException::withMessages(["{$field}.{$i}.product_id" => self::pickAColour($model)]);
            }
        }
    }

    /** ⓘ "… রং ধরে বেচা হয় — রংটা বাছুন (কালো, নীল)" — কাগজের পাহারা আর কাউন্টারের "কোন রং?" একই কথা বলে */
    public static function pickAColour(Product $model): string
    {
        return __('inventory::variant.pick_a_colour', [
            'product' => $model->name(),
            'colours' => $model->variants->pluck('variant_label')->implode(', '),
        ]);
    }
}
