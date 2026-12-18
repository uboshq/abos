<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Platform\Catalog\CatalogVersion;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\ProductAttributeValues;
use Illuminate\Console\Command;

/**
 * ⭐ নমুনা-v2 s7 — প্ল্যাটফর্ম ক্যাটালগ থেকে আগে কপি হওয়া পণ্যে "RAM / স্টোরেজ" বসানো (MRG-র ২,৭৫৬টা)।
 *
 * ⓘ নতুন কপিতে মানটা [[CatalogCopy]] নিজেই বসায়; এটা কেবল পুরনোগুলোর জন্য। আগে বসানো মানে হাত দেয় না,
 * তাই বারবার চালালেও ক্ষতি নেই।
 */
class AttributesFromCatalog extends Command
{
    protected $signature = 'abos:attributes-from-catalog {--dry-run : কতগুলো বসত তা গোনে, কিছু লেখে না}';

    protected $description = 'Fill product RAM / storage values from the platform catalog versions they were copied from';

    public function handle(ProductAttributeValues $values): int
    {
        $versions = CatalogVersion::query()->get(['id', 'label'])->keyBy('id');
        $total = 0;

        foreach (Company::query()->orderBy('id')->get() as $company) {
            $count = CompanyContext::forCompany($company->id, function () use ($values, $versions): int {
                $n = 0;
                Product::query()->whereNotNull('catalog_version_id')->orderBy('id')
                    ->chunkById(500, function ($products) use ($values, $versions, &$n): void {
                        foreach ($products as $product) {
                            $version = $versions->get((int) $product->catalog_version_id);
                            if ($version === null) {
                                continue;
                            }
                            if ($this->option('dry-run')) {
                                $n += preg_match(ProductAttributeValues::RAM_STORAGE_LABEL, str_replace(' ', '', (string) $version->label)) === 1 ? 1 : 0;

                                continue;
                            }
                            $n += $values->fromCatalog($product, $version) ? 1 : 0;
                        }
                    });

                return $n;
            });

            if ($count > 0) {
                $this->line($company->id.': '.$count);
            }
            $total += $count;
        }

        $this->info(($this->option('dry-run') ? 'would fill ' : 'filled ').$total);

        return self::SUCCESS;
    }
}
