<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Platform\Catalog\CatalogBrand;
use App\Core\Platform\Catalog\CatalogCategory;
use App\Core\Platform\Catalog\CatalogGroup;
use App\Core\Platform\Catalog\CatalogModel;
use App\Core\Platform\Catalog\CatalogVersion;
use App\Core\Platform\Catalog\StartingPharmacyList;
use App\Core\Platform\Catalog\StartingProductTypes;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\PlatformRole;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ ওষুধের পুরো তালিকা ফাইল থেকে — মালিক, ১৮ ডিসেম্বর ২০২৬ ("বাংলাদেশে যত ফার্মাসিউটিক্যালসের প্রোডাক্ট আছে সবগুলাই")।
 *
 * ⓘ `php artisan platform:catalog-import-medicines file.csv [--publish]` — ঔষধ প্রশাসনের (DGDA) তালিকা বা কোম্পানির দামের তালিকা,
 *   CSV (UTF-8), প্রথম সারিতে শিরোনাম: company, brand, generic, strength, form, pack_size, mrp, category, class (ওষুধের গ্রুপ), origin, country, rx।
 *   company/brand/generic/form বাধ্যতামূলক; বাকি ফাঁকা-যোগ্য। ক্যাটাগরি ফাঁকা হলে "Other Medicines"।
 * ⓘ যা আছে (কোম্পানি + "ব্র্যান্ড শক্তি ফর্ম") তা ছোঁয় না — কেবল MRP ফাঁকা থাকলে বসায়। ভুল সারি গুনে দেখায়, থামে না।
 * ⛔ `ABOS_PLATFORM` বন্ধ থাকলে থামে।
 */
final class PlatformCatalogImportMedicines extends Command
{
    protected $signature = 'platform:catalog-import-medicines {file : CSV file} {--publish : Publish the new medicines at once}';

    protected $description = 'Load medicines (company, brand, generic, strength, form, MRP) into the platform catalog from a CSV file';

    private const NEED = ['company', 'brand', 'generic', 'form'];

    public function handle(): int
    {
        if (! PlatformRole::enabled()) {
            $this->error('ABOS_PLATFORM is off on this install.');

            return self::FAILURE;
        }
        $path = (string) $this->argument('file');
        $handle = is_readable($path) ? fopen($path, 'rb') : false;
        if ($handle === false) {
            $this->error('Cannot read '.$path);

            return self::FAILURE;
        }
        $group = CatalogGroup::query()->where('key', 'pharmacy')->value('id');
        $head = array_map(fn ($h) => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), fgetcsv($handle) ?: []);
        if ($group === null || array_diff(self::NEED, $head) !== []) {
            fclose($handle);
            $this->error('Needs the pharmacy group and the columns: '.implode(', ', self::NEED));

            return self::FAILURE;
        }

        $publish = (bool) $this->option('publish');
        $count = ['models' => 0, 'mrp' => 0, 'skipped' => 0, 'bad' => 0];
        DB::transaction(function () use ($handle, $head, $group, $publish, &$count): void {
            while (($cells = fgetcsv($handle)) !== false) {
                $row = array_combine($head, array_pad(array_slice($cells, 0, count($head)), count($head), ''));
                $row = array_map(fn ($v) => trim((string) $v), $row);
                $mrp = $row['mrp'] ?? '';
                if (in_array('', array_map(fn ($k) => $row[$k], self::NEED), true) || ($mrp !== '' && preg_match('/^\d{1,10}(\.\d{1,2})?$/', $mrp) !== 1)) {
                    $count['bad']++;

                    continue;
                }
                $origin = in_array(strtolower($row['origin'] ?? ''), ['bd', 'import'], true) ? strtolower($row['origin']) : null;
                $brand = CatalogBrand::query()->firstOrCreate(['name' => mb_substr($row['company'], 0, 80)], ['origin' => $origin, 'country' => ($row['country'] ?? '') !== '' ? mb_substr($row['country'], 0, 40) : null, 'sort' => 900]);
                $category = CatalogCategory::query()->firstOrCreate(['name_en' => mb_substr(($row['category'] ?? '') !== '' ? $row['category'] : 'Other Medicines', 0, 80)], ['group_id' => $group, 'sort' => 900]);
                $strength = ($row['strength'] ?? '') !== '' ? mb_substr($row['strength'], 0, 60) : null;
                $model = CatalogModel::query()->firstOrCreate(
                    ['brand_id' => $brand->id, 'name' => mb_substr(StartingPharmacyList::modelName($row['brand'], $strength, $row['form']), 0, 120)],
                    ['category_id' => $category->id, 'track_serial' => false, 'generic_name' => mb_substr($row['generic'], 0, 160), 'strength' => $strength,
                        'drug_class' => ($row['class'] ?? '') !== '' ? mb_substr($row['class'], 0, 60) : (StartingProductTypes::GENERIC_CLASS[$row['generic']] ?? null),
                        'dosage_form' => mb_substr($row['form'], 0, 30), 'pack_size' => ctype_digit($row['pack_size'] ?? '') ? min(1000, (int) $row['pack_size']) : null,
                        'rx_required' => in_array(strtolower($row['rx'] ?? ''), ['1', 'yes', 'y', 'true', 'rx'], true),
                        'status' => $publish ? CatalogModel::PUBLISHED : CatalogModel::DRAFT, 'published_at' => $publish ? now() : null],
                );
                $version = CatalogVersion::query()->firstOrCreate(['model_id' => $model->id, 'label' => ''], ['mrp' => null, 'sort' => 0]);
                if ($model->wasRecentlyCreated) {
                    $count['models']++;
                } else {
                    $count['skipped']++;
                }
                if ($mrp !== '' && $version->mrp === null) {
                    $version->forceFill(['mrp' => $mrp])->save();
                    $count['mrp']++;
                }
            }
        });
        fclose($handle);

        PlatformEvent::write(null, null, 'catalog', 'import', null, 'medicines · '.implode(' · ', array_map(fn ($k, $v) => $k.' '.$v, array_keys($count), $count)));
        $this->info(sprintf('Medicines added %d, MRP set %d, already there %d, bad rows %d%s.', $count['models'], $count['mrp'], $count['skipped'], $count['bad'], $publish ? ' (published)' : ' (draft)'));

        return self::SUCCESS;
    }
}
