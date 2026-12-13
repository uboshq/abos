<?php

declare(strict_types=1);

namespace App\Core\Platform\Catalog;

use App\Core\Platform\Models\PlatformEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ প্ল্যাটফর্মের ক্যাটালগ রাখা — মালিক, ১৩ ডিসেম্বর ২০২৬ (নমুনা পর্দা ৫)।
 *
 * ⓘ সংস্করণ এক ঘরে, লাইনপ্রতি একটা — "6/128 | 21999 | কালো, নীল=#3b6fd8"। ভাগ তিনটা: নাম · বাজারদর · রং (রঙের পরে
 *   `=#rrggbb` দিলে ফিতার রং)। ⓘ দলের লোক Excel থেকে টেনে বসাতে পারে, আর ৪০০ মডেলে ফর্মের ঘর গোনা লাগে না।
 * ⓘ মিলানো হয় নাম ধরে: আগের সংস্করণ/রং থাকে (দোকানের জোড়া ভাঙে না — [[Product::catalog_version_id]]), নতুনটা বসে,
 *   বাদ পড়াটা মোছে। ⓘ প্রতিটা বদল প্ল্যাটফর্মের খাতায় ([[PlatformEvent]])।
 */
final class CatalogDesk
{
    public const MAX_VERSIONS = 12;

    public const MAX_COLOURS = 12;

    /**
     * @param  array{brand: string, category_id: int, name: string, track_serial?: bool, versions?: string|null}  $data
     */
    public function save(?CatalogModel $model, array $data, User $by): CatalogModel
    {
        $versions = $this->parseVersions((string) ($data['versions'] ?? ''));

        return DB::transaction(function () use ($model, $data, $versions, $by) {
            $brand = $this->brandNamed(trim($data['brand']));
            $isNew = $model === null;
            $model ??= new CatalogModel(['status' => CatalogModel::DRAFT]);

            $clash = CatalogModel::query()->where('brand_id', $brand->id)->where('name', trim($data['name']))
                ->when(! $isNew, fn ($q) => $q->whereKeyNot($model->id))->exists();
            if ($clash) {
                throw ValidationException::withMessages(['name' => __('platform.catalog_model_taken')]);
            }

            $model->fill([
                'brand_id' => $brand->id,
                'category_id' => (int) $data['category_id'],
                'name' => trim($data['name']),
                'track_serial' => (bool) ($data['track_serial'] ?? false),
            ])->save();

            $this->syncVersions($model, $versions);

            PlatformEvent::write($by, null, 'catalog', $isNew ? 'model.new' : 'model.edit', null, $model->fullName());

            return $model->fresh(['brand', 'category', 'versions.colours']) ?? $model;
        });
    }

    /** ⭐ প্রকাশ — তবেই দোকানে দেখা যায় */
    public function publish(CatalogModel $model, User $by): void
    {
        if ($model->status === CatalogModel::PUBLISHED) {
            return;
        }

        $model->forceFill(['status' => CatalogModel::PUBLISHED, 'published_at' => now()])->save();
        PlatformEvent::write($by, null, 'catalog', 'model.publish', CatalogModel::DRAFT, $model->fullName());
    }

    /** ⓘ ক্যাটালগে ব্র্যান্ড নাম ধরে একবারই — "samsung" লিখলেও আগের "Samsung"-ই */
    public function brandNamed(string $name): CatalogBrand
    {
        if ($name === '') {
            throw ValidationException::withMessages(['brand' => __('platform.catalog_brand_needed')]);
        }

        $found = CatalogBrand::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();

        return $found ?? CatalogBrand::query()->create(['name' => $name, 'sort' => (int) CatalogBrand::query()->max('sort') + 1]);
    }

    /**
     * "6/128 | 21999 | কালো, নীল=#3b6fd8" → সংস্করণের তালিকা।
     *
     * @return list<array{label: string, mrp: string|null, colours: list<array{label: string, swatch: string|null}>}>
     */
    public function parseVersions(string $text): array
    {
        $out = [];
        $seen = [];

        foreach (preg_split('/\R/u', $text) ?: [] as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $label = mb_substr($parts[0] ?? '', 0, 40);
            $mrpRaw = str_replace([',', '৳', ' '], '', $this->asciiDigits($parts[1] ?? ''));
            $where = ['line' => $i + 1];

            if ($mrpRaw !== '' && preg_match('/^\d{1,12}(\.\d{1,2})?$/', $mrpRaw) !== 1) {
                throw ValidationException::withMessages(['versions' => __('platform.catalog_mrp_bad', $where)]);
            }
            if (isset($seen[mb_strtolower($label)])) {
                throw ValidationException::withMessages(['versions' => __('platform.catalog_version_twice', $where)]);
            }
            $seen[mb_strtolower($label)] = true;

            $colours = [];
            $colourSeen = [];
            foreach (array_filter(array_map('trim', explode(',', $parts[2] ?? '')), fn ($c) => $c !== '') as $c) {
                [$name, $swatch] = array_pad(array_map('trim', explode('=', $c, 2)), 2, null);
                $name = mb_substr((string) $name, 0, 40);
                if ($swatch !== null && preg_match('/^#[0-9a-fA-F]{6}$/', $swatch) !== 1) {
                    throw ValidationException::withMessages(['versions' => __('platform.catalog_swatch_bad', $where)]);
                }
                if ($name === '' || isset($colourSeen[mb_strtolower($name)])) {
                    continue;
                }
                $colourSeen[mb_strtolower($name)] = true;
                $colours[] = ['label' => $name, 'swatch' => $swatch];
            }
            if (count($colours) > self::MAX_COLOURS) {
                throw ValidationException::withMessages(['versions' => __('platform.catalog_too_many_colours', $where + ['max' => self::MAX_COLOURS])]);
            }

            $out[] = ['label' => $label, 'mrp' => $mrpRaw === '' ? null : $mrpRaw, 'colours' => $colours];
        }

        if (count($out) > self::MAX_VERSIONS) {
            throw ValidationException::withMessages(['versions' => __('platform.catalog_too_many_versions', ['max' => self::MAX_VERSIONS])]);
        }

        return $out;
    }

    /** সংস্করণগুলো আবার লেখা — ফর্মের ঘরে দেখানোর জন্য */
    public function versionsText(CatalogModel $model): string
    {
        return $model->versions->map(function (CatalogVersion $v): string {
            $colours = $v->colours->map(fn (CatalogColour $c) => $c->label.($c->swatch !== null ? '='.$c->swatch : ''))->implode(', ');

            return rtrim($v->label.' | '.($v->mrp ?? '').' | '.$colours, ' |');
        })->implode("\n");
    }

    /** @param  list<array{label: string, mrp: string|null, colours: list<array{label: string, swatch: string|null}>}>  $versions */
    private function syncVersions(CatalogModel $model, array $versions): void
    {
        // ⓘ সংস্করণ না লিখলে একটা খালি-নামের সংস্করণ — মডেলটাই একটা পণ্য হয়ে দোকানে বসে
        if ($versions === []) {
            $versions = [['label' => '', 'mrp' => null, 'colours' => []]];
        }

        $kept = [];
        foreach ($versions as $sort => $row) {
            $version = CatalogVersion::query()->firstOrNew(['model_id' => $model->id, 'label' => $row['label']]);
            $version->fill(['mrp' => $row['mrp'], 'sort' => $sort])->save();
            $kept[] = $version->id;

            $keptColours = [];
            foreach ($row['colours'] as $cSort => $c) {
                $colour = CatalogColour::query()->firstOrNew(['version_id' => $version->id, 'label' => $c['label']]);
                $colour->fill(['swatch' => $c['swatch'], 'sort' => $cSort])->save();
                $keptColours[] = $colour->id;
            }
            CatalogColour::query()->where('version_id', $version->id)->whereNotIn('id', $keptColours)->get()->each->delete();
        }

        CatalogVersion::query()->where('model_id', $model->id)->whereNotIn('id', $kept)->get()->each->delete();
    }

    private function asciiDigits(string $s): string
    {
        return strtr($s, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }
}
