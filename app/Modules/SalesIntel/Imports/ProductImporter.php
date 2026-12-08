<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Imports;

use App\Core\Contracts\Importer;
use App\Core\Contracts\ImportNeedsKeys;
use App\Core\Contracts\RefusesAPartialImport;
use App\Modules\Inventory\Imports\ProductImporter as InventoryProducts;
use App\Modules\Inventory\Models\Product;

/**
 * ⭐ পণ্য তোলা সেলস ইন্টেলিজেন্সের ভেতর থেকে — পরিকল্পনার নতুন কাজ ১৩ (মালিক, ৭ ডিসেম্বর ২০২৬: "শুধু সেলস ইন্টেলিজেন্স" সংস্করণে
 *   Inventory-র মেনু বন্ধ থাকে, তখন নতুন পণ্য তোলার কোনো পথ থাকত না)।
 *
 * ⛔ পণ্যের টেবিল একটাই — নিজের নিয়ম নয়: Inventory-র আসল আমদানিই চলে ([[InventoryProducts]]: একক বাধ্যতামূলক, বারকোড আর নাম
 *   দুবার নয়, ব্র্যান্ড/শ্রেণি/কর কোড ধরে, শাখা), তাই ABOS-এর ভিতরে আর আলাদা সংস্করণে একই পণ্য, একই নিয়ম।
 * ⓘ সেলস ইন্টেলিজেন্সের আমদানির একই কথা: একটা সারিতে ভুল থাকলে কিছুই বসে না (RefusesAPartialImport)।
 * ⓘ চাবি দুটোই: সেলস ইন্টেলিজেন্সের মাস্টার আর পণ্য বানানোর — পণ্য বানানো Inventory-র ক্ষমতা, এখানে ঘুরপথে খোলে না।
 */
final class ProductImporter implements Importer, ImportNeedsKeys, RefusesAPartialImport
{
    public function __construct(private readonly InventoryProducts $inner) {}

    public static function requiredPermissions(): array
    {
        return ['sales_intel.master.manage', ...InventoryProducts::requiredPermissions()];
    }

    public static function label(): string
    {
        return 'sales_intel::import.kind.products';
    }

    public static function columns(): array
    {
        return InventoryProducts::columns();
    }

    public function check(array $row): array
    {
        return $this->inner->check($row);
    }

    public function import(array $row): void
    {
        $this->inner->import($row);
    }

    public function refusalNotice(): string
    {
        return (string) __('sales_intel::import.refused');
    }

    /** কোড আগে থেকে আছে কি না — "দেখে নিন"-এর "বদল হবে" গোনার জন্য ([[MasterImporter::exists()]]-এর মতো) */
    public static function exists(string $code): bool
    {
        return $code !== '' && Product::query()->where('code', $code)->exists();
    }
}
