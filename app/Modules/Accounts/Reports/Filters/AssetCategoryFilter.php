<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Reports\Filters;

use App\Core\Engines\Report\ModelFilterSource;
use App\Modules\Accounts\Models\AssetCategory;
use Illuminate\Database\Eloquent\Builder;

/**
 * ⭐ স্থায়ী সম্পদের রিপোর্টের "শ্রেণি" ছাঁকনি — আন্তর্জাতিক সম্পদ-রিপোর্ট (SAP-এর asset class) শ্রেণি ধরে ছাঁকে
 * (মালিক, ২৪ ডিসেম্বর ২০২৬: "প্রত্যেকটা দেখে ফিল্টারগুলো ঠিক করতে হবে")। নিবন্ধন `asset_category_id` নামে — ইঞ্জিন যে নামে পড়ে।
 */
final class AssetCategoryFilter extends ModelFilterSource
{
    public function label(): string
    {
        return 'accounts::asset_report.category';
    }

    protected function query(): Builder
    {
        return AssetCategory::query()->active()->orderBy('code');
    }
}
