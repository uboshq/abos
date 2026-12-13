<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ প্ল্যান — সারি, কোডে কোনো নাম বা দাম নয় (Nexus পরিকল্পনা, ১১ নভেম্বর; মালিকের দাম ১৩ ডিসেম্বর ২০২৬)।
 * ⓘ দাম `decimal:2` — টাকা কখনো float নয়।
 *
 * @property int $id
 * @property string $code
 * @property string $name_bn
 * @property string $name_en
 * @property string|null $for_bn
 * @property string $monthly_price
 * @property int $max_users
 * @property int $max_branches
 * @property int $storage_mb
 * @property int $trial_days
 * @property bool $is_active
 * @property int $sort
 */
final class PlatformPlan extends Model
{
    protected $table = 'platform_plans';

    protected $fillable = ['code', 'name_bn', 'name_en', 'for_bn', 'monthly_price', 'max_users', 'max_branches', 'storage_mb', 'trial_days', 'is_active', 'sort'];

    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:2',
            'max_users' => 'integer',
            'max_branches' => 'integer',
            'storage_mb' => 'integer',
            'trial_days' => 'integer',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function name(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'bn' ? $this->name_bn : $this->name_en;
    }
}
