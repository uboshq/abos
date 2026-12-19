<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\Company;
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
 * @property int|null $max_companies  খালি = সীমা নেই
 * @property string $limit_mode  block · charge — সীমায় পৌঁছালে কী হয় ([[PlatformLimits]])
 * @property int $storage_mb
 * @property string $extra_storage_gb_price
 * @property int $trial_days
 * @property bool $is_active
 * @property int $sort
 */
final class PlatformPlan extends Model
{
    use HasPublicId;
    use IsAudited;

    protected $table = 'platform_plans';

    protected $fillable = ['code', 'name_bn', 'name_en', 'for_bn', 'monthly_price', 'yearly_price', 'setup_fee', 'extra_user_price', 'extra_branch_price', 'extra_company_price', 'extra_storage_gb_price', 'vat_percent', 'description_bn', 'modules', 'max_users', 'max_branches', 'max_companies', 'limit_mode', 'storage_mb', 'trial_days', 'is_active', 'sort'];

    protected function casts(): array
    {
        return ['modules' => 'array',
            'monthly_price' => 'decimal:2',
            'yearly_price' => 'decimal:2',
            'setup_fee' => 'decimal:2',
            'extra_user_price' => 'decimal:2',
            'extra_branch_price' => 'decimal:2',
            'extra_storage_gb_price' => 'decimal:2',
            'extra_company_price' => 'decimal:2',
            'vat_percent' => 'decimal:2',
            'max_users' => 'integer',
            'max_branches' => 'integer',
            'max_companies' => 'integer',
            'storage_mb' => 'integer',
            'trial_days' => 'integer',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function name(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'bn' ? ($this->name_bn ?? $this->name_en) : $this->name_en;
    }

    /** ⓘ অডিট প্ল্যাটফর্মের নিজের কোম্পানির খাতায় — চলতি কোম্পানির নয় (কর্মী কোনো গ্রাহকের কোম্পানিতে বসে বদলালে সেখানে উঠত); প্ল্যাটফর্মের কোম্পানি না থাকলে লেখা হয় না */
    public function auditCompanyId(): ?int
    {
        $id = Company::query()->where('platform_status', 'vendor')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** ⓘ প্ল্যাটফর্মের সারি কোনো শাখার নয় */
    public function auditBranchId(): ?int
    {
        return null;
    }
}
