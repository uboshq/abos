<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Core\Platform\Catalog\CatalogVersion;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductAttributeValue;
use App\Modules\MasterData\Models\ProductAttribute;

/**
 * ⭐ পণ্যের বৈশিষ্ট্যের মান বসানো — ফর্ম/ইম্পোর্ট ([[sync()]]) আর প্ল্যাটফর্মের ক্যাটালগ থেকে ([[fromCatalog()]])।
 *   নমুনা-v2 s7-এর ছাঁকনি "RAM / স্টোরেজ" এগুলো দিয়েই (CO, ১৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ ক্যাটালগের সংস্করণের নাম "8GB/256GB" ঠিক RAM / স্টোরেজ — কপি হওয়া পণ্যে মানটা নিজে বসে, বৈশিষ্ট্যটা না থাকলে তৈরি হয়
 *   (`ram_storage`)। ক্যাটালগে 5G বা সিমের তথ্য নেই — সেগুলো হাতে বা ইম্পোর্টে।
 */
final class ProductAttributeValues
{
    public const RAM_STORAGE = 'ram_storage';

    /** `8GB/256GB`, `12GB/1TB` — ক্যাটালগের সংস্করণের নামের ধাঁচ ([[StartingVariants::label()]]) */
    /** "8GB/256GB", "8/256", "12GB/1TB" — ডেস্কে হাতে লেখা "6/128"-ও এই ধাঁচ */
    public const RAM_STORAGE_LABEL = '#^(\d{1,2})(?:GB)?/(\d{2,4})(GB|TB)?$#i';

    /**
     * এক পণ্যের মানগুলো — [বৈশিষ্ট্যের id => মান]; ফাঁকা মান মানে মুছে দেওয়া। কেবল এই কোম্পানির চালু বৈশিষ্ট্য।
     *
     * @param  array<int|string, mixed>  $values
     */
    public function sync(Product $product, array $values): void
    {
        $known = ProductAttribute::query()->where('is_active', true)->whereIn('id', array_map('intval', array_keys($values)))->pluck('id')->all();

        foreach ($known as $attributeId) {
            $raw = $values[$attributeId] ?? $values[(string) $attributeId] ?? null;
            $value = is_scalar($raw) ? mb_substr(trim((string) $raw), 0, 60) : '';

            $this->put($product, (int) $attributeId, $value);
        }
    }

    /** ক্যাটালগ থেকে কপি হওয়া পণ্য — সংস্করণের নাম RAM / স্টোরেজের ধাঁচে হলে মানটা বসে (আগে বসানো থাকলে হাত দেয় না) */
    public function fromCatalog(Product $product, CatalogVersion $version): bool
    {
        if (preg_match(self::RAM_STORAGE_LABEL, str_replace(' ', '', (string) $version->label), $m) !== 1) {
            return false;
        }
        // ⓘ এক রূপে বসে — "6/128" আর "6GB/128GB" ছাঁকনিতে দুই চিপ না হয়ে একটাই
        $label = $m[1].'GB/'.$m[2].strtoupper($m[3] !== '' ? $m[3] : 'GB');

        $attribute = $this->ramStorage((int) $product->company_id);
        if (ProductAttributeValue::query()->where('product_id', $product->id)->where('attribute_id', $attribute->id)->exists()) {
            return false;
        }

        $this->put($product, (int) $attribute->id, $label);

        return true;
    }

    /** কোম্পানির "RAM / স্টোরেজ" বৈশিষ্ট্য — না থাকলে তৈরি */
    public function ramStorage(int $companyId): ProductAttribute
    {
        return ProductAttribute::query()->withTrashed()->firstOrCreate(
            ['company_id' => $companyId, 'code' => self::RAM_STORAGE],
            ['name_en' => 'RAM / Storage', 'name_bn' => 'RAM / স্টোরেজ', 'is_active' => true, 'created_by' => auth()->id()],
        );
    }

    private function put(Product $product, int $attributeId, string $value): void
    {
        $row = ProductAttributeValue::query()->where('product_id', $product->id)->where('attribute_id', $attributeId)->first();

        if ($value === '') {
            $row?->delete();

            return;
        }

        if ($row === null) {
            ProductAttributeValue::query()->create([
                'company_id' => $product->company_id, 'product_id' => $product->id, 'attribute_id' => $attributeId,
                'value' => $value, 'created_by' => auth()->id(),
            ]);
        } elseif ($row->value !== $value) {
            $row->update(['value' => $value]);
        }
    }
}
