<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Platform\Catalog\CatalogBrand;
use App\Core\Platform\Catalog\CatalogCategory;
use App\Core\Platform\Catalog\CatalogModel;
use App\Core\Platform\Catalog\CatalogVersion;
use App\Core\Platform\Catalog\StartingGadgetList;
use App\Core\Platform\Catalog\StartingGadgetMore;
use App\Core\Platform\Catalog\StartingVariants;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\PlatformRole;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ গ্যাজেট ক্যাটালগের শুরুর তালিকা বসানো — মালিক, ১৩ ডিসেম্বর ২০২৬ ([[StartingGadgetList]])।
 *
 * ⓘ `php artisan platform:catalog-seed` — ক্যাটাগরি, ব্র্যান্ড আর মডেলের নাম; প্রতিটা মডেলে একটা খালি সংস্করণ (মডেলটাই একটা পণ্য),
 *   সংস্করণ/রং/বাজারদর পরে পর্দা থেকে। `--publish` দিলে মডেলগুলো সাথে সাথে দোকানে দেখা যায়, নাহলে খসড়া।
 * ⓘ আবার চালালে যা আছে তা ছোঁয় না — নাম ধরে মেলায়, কেবল নতুনটা বসায়।
 * ⛔ `ABOS_PLATFORM` বন্ধ থাকলে থামে — নিজের ব্যবসার সার্ভারে ভুলে চালালেও কিছু হয় না।
 */
final class PlatformCatalogSeed extends Command
{
    protected $signature = 'platform:catalog-seed {--publish : Publish the new models at once} {--pharmacy : Load the starting medicine list instead of gadgets} {--cosmetics : Load the starting cosmetics and skin-care list}';

    protected $description = 'Load the starting gadget catalog (categories, brands, model names)';

    public function handle(): int
    {
        if (! PlatformRole::enabled()) {
            $this->error('ABOS_PLATFORM is off on this install.');

            return self::FAILURE;
        }

        $publish = (bool) $this->option('publish');

        if ((bool) $this->option('pharmacy')) {
            return $this->pharmacy($publish);
        }
        if ((bool) $this->option('cosmetics')) {
            return $this->cosmetics($publish);
        }

        $added = DB::transaction(function () use ($publish): array {
            $count = ['categories' => 0, 'brands' => 0, 'models' => 0, 'variants' => 0];

            $categories = [];
            foreach (StartingGadgetList::CATEGORIES as $sort => [$en, $bn]) {
                $row = CatalogCategory::query()->firstOrCreate(['name_en' => $en], ['name_bn' => $bn, 'sort' => $sort]);
                // ⭐ দোকানের দল — ফোন-ট্যাব মোবাইলে, বাকি গ্যাজেটে (দল আগে থেকে বসানো থাকলে হাত দেয় না)
                if ($row->group_id === null) {
                    $group = \App\Core\Platform\Catalog\CatalogGroup::query()->where('key', in_array($en, ['Smartphone', 'Feature Phone', 'Tablet'], true) ? 'mobile' : 'gadget')->value('id');
                    $group !== null && $row->forceFill(['group_id' => $group])->save();
                }
                $count['categories'] += $row->wasRecentlyCreated ? 1 : 0;
                $categories[$en] = $row;
            }

            $brands = [];
            foreach (StartingGadgetList::BRANDS as $sort => $name) {
                $row = CatalogBrand::query()->firstOrCreate(['name' => $name], ['sort' => $sort]);
                $count['brands'] += $row->wasRecentlyCreated ? 1 : 0;
                $brands[$name] = $row;
            }

            foreach (StartingGadgetList::MODELS as [$brand, $category, $name, $serial]) {
                $model = CatalogModel::query()->firstOrCreate(
                    ['brand_id' => $brands[$brand]->id, 'name' => $name],
                    ['category_id' => $categories[$category]->id, 'track_serial' => $serial,
                        'status' => $publish ? CatalogModel::PUBLISHED : CatalogModel::DRAFT, 'published_at' => $publish ? now() : null],
                );
                if ($model->wasRecentlyCreated) {
                    CatalogVersion::query()->create(['model_id' => $model->id, 'label' => '', 'mrp' => null, 'sort' => 0]);
                    $count['models']++;
                }
            }

            /*
             * ⭐ গ্যাজেট ক্যাটালগ পূর্ণ করা ([[StartingGadgetMore]]; মালিক, ১৮ ডিসেম্বর ২০২৬) — নতুন শ্রেণি নিজের মাথার নিচে বসে।
             */
            foreach (StartingGadgetMore::CATEGORIES as $sort => [$en, $bn, $head]) {
                $row = CatalogCategory::query()->firstOrCreate(['name_en' => $en], ['name_bn' => $bn, 'sort' => 100 + $sort]);
                // ⓘ মাথার নিচে বসায় applyTypes(), এখানে কেবল দোকানের দল
                if ($row->group_id === null) {
                    $group = \App\Core\Platform\Catalog\CatalogGroup::query()->where('key', $head === 'Phones & Tablets' ? 'mobile' : 'gadget')->value('id');
                    $group !== null && $row->forceFill(['group_id' => $group])->save();
                }
                $count['categories'] += $row->wasRecentlyCreated ? 1 : 0;
                $categories[$en] = $row;
            }
            foreach (StartingGadgetMore::BRANDS as $sort => $name) {
                $row = CatalogBrand::query()->firstOrCreate(['name' => $name], ['sort' => 200 + $sort]);
                $count['brands'] += $row->wasRecentlyCreated ? 1 : 0;
                $brands[$name] = $row;
            }
            foreach (StartingGadgetMore::MODELS as [$brand, $category, $name, $serial]) {
                $model = CatalogModel::query()->firstOrCreate(
                    ['brand_id' => $brands[$brand]->id, 'name' => $name],
                    ['category_id' => $categories[$category]->id, 'track_serial' => $serial,
                        'status' => $publish ? CatalogModel::PUBLISHED : CatalogModel::DRAFT, 'published_at' => $publish ? now() : null],
                );
                if ($model->wasRecentlyCreated) {
                    CatalogVersion::query()->create(['model_id' => $model->id, 'label' => '', 'mrp' => null, 'sort' => 0]);
                    $count['models']++;
                }
            }

            /*
             * ⭐ RAM/স্টোরেজ ভেরিয়েন্ট আর এক্সচেঞ্জের পুরনো মডেল ([[StartingVariants]]; মালিক, ১৬ ডিসেম্বর ২০২৬)।
             * ⓘ ভেরিয়েন্ট বসলে খালি সংস্করণটা সরে — কেবল যদি কোনো দোকান সেটা নিজের পণ্যে না নিয়ে থাকে।
             */
            foreach (StartingVariants::rows() as $row) {
                $brand = $brands[$row['brand']] ??= CatalogBrand::query()->firstOrCreate(['name' => $row['brand']], ['sort' => count($brands)]);
                $model = CatalogModel::query()->firstOrCreate(
                    ['brand_id' => $brand->id, 'name' => $row['model']],
                    ['category_id' => $categories[$row['category']]->id, 'track_serial' => StartingVariants::tracksSerial($row['category']),
                        'status' => $publish ? CatalogModel::PUBLISHED : CatalogModel::DRAFT, 'published_at' => $publish ? now() : null],
                );
                $count['models'] += $model->wasRecentlyCreated ? 1 : 0;
                if ($row['variants'] === []) {
                    CatalogVersion::query()->firstOrCreate(['model_id' => $model->id, 'label' => ''], ['mrp' => null, 'sort' => 0]);

                    continue;
                }
                foreach ($row['variants'] as $sort => $label) {
                    $count['variants'] += CatalogVersion::query()->firstOrCreate(['model_id' => $model->id, 'label' => $label], ['mrp' => null, 'sort' => $sort + 1])->wasRecentlyCreated ? 1 : 0;
                }
                CatalogVersion::query()->where('model_id', $model->id)->where('label', '')->whereDoesntHave('colours')
                    ->whereNotIn('id', DB::table('inv_products')->whereNotNull('catalog_version_id')->select('catalog_version_id'))
                    ->delete();
            }

            return $count;
        });

        $this->applyTypes();
        PlatformEvent::write(null, null, 'catalog', 'seed', null, implode(' · ', array_map(fn ($k, $v) => $k.' '.$v, array_keys($added), $added)));
        $this->info(sprintf('Added: %d categories, %d brands, %d models, %d variants%s.', $added['categories'], $added['brands'], $added['models'], $added['variants'], $publish ? ' (published)' : ' (draft)'));

        return self::SUCCESS;
    }

    /**
     * ⭐ কসমেটিক্স ও ত্বকের যত্ন ([[StartingCosmeticsList]]; মালিক, ১৮ ডিসেম্বর ২০২৬) — মাথার ক্যাটাগরি আর নিচেরগুলো কসমেটিক্স দলে,
     *   ব্র্যান্ড (দেশি/আমদানি), প্রতিটা পণ্য একটা মডেল আর প্রতিটা মাপ একটা সংস্করণ (দাম পরে)।
     */
    private function cosmetics(bool $publish): int
    {
        $group = \App\Core\Platform\Catalog\CatalogGroup::query()->where('key', 'cosmetics')->value('id');
        if ($group === null) {
            $this->error('The cosmetics group is missing — run the migrations first.');

            return self::FAILURE;
        }

        $added = DB::transaction(function () use ($publish, $group): array {
            $count = ['categories' => 0, 'brands' => 0, 'models' => 0, 'variants' => 0];
            $categories = [];
            foreach (\App\Core\Platform\Catalog\StartingCosmeticsList::PARENTS as $sort => [$en, $bn, $children]) {
                $parent = CatalogCategory::query()->firstOrCreate(['name_en' => $en], ['name_bn' => $bn, 'sort' => 300 + $sort * 10, 'group_id' => $group]);
                $count['categories'] += $parent->wasRecentlyCreated ? 1 : 0;
                foreach ($children as $i => [$cen, $cbn]) {
                    $row = CatalogCategory::query()->firstOrCreate(['name_en' => $cen], ['name_bn' => $cbn, 'sort' => 300 + $sort * 10 + $i + 1, 'group_id' => $group, 'parent_id' => $parent->id]);
                    $count['categories'] += $row->wasRecentlyCreated ? 1 : 0;
                    $categories[$cen] = $row;
                }
            }
            $brands = [];
            foreach (\App\Core\Platform\Catalog\StartingCosmeticsList::BRANDS as $sort => [$name, $origin, $country]) {
                $row = CatalogBrand::query()->firstOrCreate(['name' => $name], ['origin' => $origin, 'country' => $country, 'sort' => 400 + $sort]);
                $count['brands'] += $row->wasRecentlyCreated ? 1 : 0;
                $brands[$name] = $row;
            }
            foreach (\App\Core\Platform\Catalog\StartingCosmeticsList::PRODUCTS as [$brand, $category, $name, $sizes]) {
                $model = CatalogModel::query()->firstOrCreate(
                    ['brand_id' => $brands[$brand]->id, 'name' => $name],
                    ['category_id' => $categories[$category]->id, 'track_serial' => false,
                        'status' => $publish ? CatalogModel::PUBLISHED : CatalogModel::DRAFT, 'published_at' => $publish ? now() : null],
                );
                $count['models'] += $model->wasRecentlyCreated ? 1 : 0;
                foreach ($sizes as $i => $label) {
                    $count['variants'] += CatalogVersion::query()->firstOrCreate(['model_id' => $model->id, 'label' => $label], ['mrp' => null, 'sort' => $i])->wasRecentlyCreated ? 1 : 0;
                }
            }

            return $count;
        });

        PlatformEvent::write(null, null, 'catalog', 'seed', null, 'cosmetics · '.implode(' · ', array_map(fn ($k, $v) => $k.' '.$v, array_keys($added), $added)));
        $this->info(sprintf('Added: %d categories, %d brands, %d products, %d sizes%s.', $added['categories'], $added['brands'], $added['models'], $added['variants'], $publish ? ' (published)' : ' (draft)'));

        return self::SUCCESS;
    }

    /**
     * ⭐ পণ্যের ধরনের গ্রুপ আর ওষুধের গ্রুপ ([[StartingProductTypes]]; মালিক, ১৮ ডিসেম্বর ২০২৬) — মাথার ক্যাটাগরি বসায়, নিচেরগুলোর
     *   `parent_id` (ফাঁকা থাকলেই); ওষুধের `drug_class` ফাঁকা থাকলে জেনেরিক ধরে।
     */
    private function applyTypes(): void
    {
        DB::transaction(function (): void {
            foreach (\App\Core\Platform\Catalog\StartingProductTypes::PARENTS as $sort => [$en, $bn, $key, $children]) {
                // ⭐ গ্যাজেট ক্যাটালগের নতুন শ্রেণিও নিজের মাথার নিচে ([[StartingGadgetMore]])
                foreach (StartingGadgetMore::CATEGORIES as [$more, , $head]) {
                    $head === $en && $children[] = $more;
                }
                $group = \App\Core\Platform\Catalog\CatalogGroup::query()->where('key', $key)->value('id');
                $kids = CatalogCategory::query()->whereIn('name_en', $children)->get();
                if ($kids->isEmpty()) {
                    continue;
                }
                $parent = CatalogCategory::query()->firstOrCreate(['name_en' => $en], ['name_bn' => $bn, 'sort' => 100 + $sort, 'group_id' => $group]);
                foreach ($kids as $kid) {
                    if ($kid->parent_id === null && $kid->id !== $parent->id) {
                        $kid->forceFill(['parent_id' => $parent->id])->save();
                    }
                }
            }
            foreach (\App\Core\Platform\Catalog\StartingProductTypes::GENERIC_CLASS as $generic => $class) {
                CatalogModel::query()->where('generic_name', $generic)->whereNull('drug_class')->update(['drug_class' => $class]);
            }
        });
    }

    /**
     * ⭐ ফার্মেসির শুরুর তালিকা ([[StartingPharmacyList]]; মালিক, ১৮ ডিসেম্বর ২০২৬) — শ্রেণি ফার্মেসি দলে, কোম্পানি = ব্র্যান্ড
     *   (দেশি/আমদানি সহ), প্রতিটা ওষুধ একটা মডেল আর একটা খালি সংস্করণ (MRP পরে)।
     */
    private function pharmacy(bool $publish): int
    {
        $group = \App\Core\Platform\Catalog\CatalogGroup::query()->where('key', 'pharmacy')->value('id');
        if ($group === null) {
            $this->error('The pharmacy group is missing — run the migrations first.');

            return self::FAILURE;
        }

        $added = DB::transaction(function () use ($publish, $group): array {
            $count = ['categories' => 0, 'brands' => 0, 'models' => 0, 'variants' => 0];
            $categories = [];
            foreach (\App\Core\Platform\Catalog\StartingPharmacyList::CATEGORIES as $sort => [$en, $bn]) {
                $row = CatalogCategory::query()->firstOrCreate(['name_en' => $en], ['name_bn' => $bn, 'sort' => 200 + $sort, 'group_id' => $group]);
                $count['categories'] += $row->wasRecentlyCreated ? 1 : 0;
                $categories[$en] = $row;
            }
            $brands = [];
            foreach (\App\Core\Platform\Catalog\StartingPharmacyList::COMPANIES as $sort => [$name, $origin, $country]) {
                $row = CatalogBrand::query()->firstOrCreate(['name' => $name], ['origin' => $origin, 'country' => $country, 'sort' => 200 + $sort]);
                $count['brands'] += $row->wasRecentlyCreated ? 1 : 0;
                $brands[$name] = $row;
            }
            foreach (\App\Core\Platform\Catalog\StartingPharmacyList::MEDICINES as [$company, $category, $brand, $generic, $strength, $form, $pack, $rx]) {
                $model = CatalogModel::query()->firstOrCreate(
                    ['brand_id' => $brands[$company]->id, 'name' => \App\Core\Platform\Catalog\StartingPharmacyList::modelName($brand, $strength, $form)],
                    ['category_id' => $categories[$category]->id, 'track_serial' => false,
                        'generic_name' => $generic, 'drug_class' => \App\Core\Platform\Catalog\StartingProductTypes::GENERIC_CLASS[$generic] ?? null, 'strength' => $strength, 'dosage_form' => $form, 'pack_size' => $pack, 'rx_required' => $rx,
                        'status' => $publish ? CatalogModel::PUBLISHED : CatalogModel::DRAFT, 'published_at' => $publish ? now() : null],
                );
                if ($model->wasRecentlyCreated) {
                    CatalogVersion::query()->create(['model_id' => $model->id, 'label' => '', 'mrp' => null, 'sort' => 0]);
                    $count['models']++;
                }
            }

            return $count;
        });

        $this->applyTypes();
        PlatformEvent::write(null, null, 'catalog', 'seed', null, 'pharmacy · '.implode(' · ', array_map(fn ($k, $v) => $k.' '.$v, array_keys($added), $added)));
        $this->info(sprintf('Added: %d categories, %d companies, %d medicines%s.', $added['categories'], $added['brands'], $added['models'], $publish ? ' (published)' : ' (draft)'));

        return self::SUCCESS;
    }
}
