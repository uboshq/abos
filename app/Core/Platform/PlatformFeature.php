<?php

declare(strict_types=1);

namespace App\Core\Platform;

use App\Core\Support\CompanyContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ফিচার চালু-বন্ধ — নতুন জিনিস আগে কয়েকটা কোম্পানিতে (ধাপে ধাপে ছাড়া), তারপর সবাই।
 * কোডে: `PlatformFeature::on('new_pos_screen')` — কোম্পানির নিজের ঘর, না থাকলে ফিচারের ডিফল্ট, ফিচারই না থাকলে বন্ধ।
 */
final class PlatformFeature
{
    public static function on(string $key, ?int $companyId = null): bool
    {
        $companyId ??= CompanyContext::id();
        $map = Cache::remember('platform-features-v1', 60, function (): array {
            if (! Schema::hasTable('platform_features')) {
                return [];
            }
            $out = [];
            foreach (DB::table('platform_features')->get(['id', 'key', 'default_on']) as $f) {
                $out[$f->key] = ['default' => (bool) $f->default_on, 'companies' => DB::table('platform_company_features')->where('platform_feature_id', $f->id)->pluck('is_on', 'company_id')->map(fn ($v) => (bool) $v)->all()];
            }

            return $out;
        });
        if (! isset($map[$key])) {
            return false;
        }

        return $companyId !== null && array_key_exists($companyId, $map[$key]['companies']) ? $map[$key]['companies'][$companyId] : $map[$key]['default'];
    }

    public static function forget(): void
    {
        Cache::forget('platform-features-v1');
    }
}
