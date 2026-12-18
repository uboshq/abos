<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Crm\Support\Tone;
use Illuminate\Database\Eloquent\Model;

/**
 * স্তরের সিঁড়ির একটা ধাপ (NEXUS V845 crm_customer_tiers)। rank 1 = সবার ওপরে।
 *
 * ⓘ শর্ত: `months` মাসে অন্তত `min_sales` টাকা, অন্তত `min_bills`টা বিলে। দুটোই পূরণ হলে ধাপটা পাওয়া যায়।
 *
 * @property string $code
 * @property string $name_en
 * @property string|null $name_bn
 * @property int $months
 * @property string $min_sales
 * @property int $min_bills
 * @property int $rank
 * @property bool $is_active
 */
class CustomerTier extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_customer_tiers';

    protected $fillable = [
        'company_id', 'code', 'name_en', 'name_bn', 'months', 'min_sales', 'min_bills', 'tone', 'rank', 'is_active', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'months' => 'integer',
            'min_sales' => 'decimal:4',
            'min_bills' => 'integer',
            'tone' => Tone::class,
            'rank' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** ⓘ পর্দার ভাষায় নাম; বাংলা না থাকলে ইংরেজি। */
    public function name(): string
    {
        return app()->getLocale() === 'bn' && filled($this->name_bn) ? (string) $this->name_bn : $this->name_en;
    }
}
