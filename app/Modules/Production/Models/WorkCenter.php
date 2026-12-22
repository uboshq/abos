<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasActiveState;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ⭐ কাজের জায়গা — মেশিন, লাইন বা হাতের কাজের টেবিল; ঘণ্টায় শ্রমের হার আর মেশিনের হার আলাদা (প্রোডাকশন স্যুট ধাপ ৪)।
 * ⓘ আলাদা কেন: পার্থক্যের রিপোর্টে "লোক বেশি লাগল" আর "মেশিন বেশি চলল" দুইটা আলাদা কথা।
 */
class WorkCenter extends Model
{
    use BelongsToCompany;
    use HasActiveState;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    /** ⭐ outside = বাইরের কারিগর (ধাপ ৫): সময় লেখা নয়, মাল পাঠানো আর মজুরির বিল */
    public const OUTSIDE = 'outside';

    public const KINDS = ['machine', 'line', 'manual', self::OUTSIDE];

    protected $table = 'prd_work_centers';

    protected $fillable = ['company_id', 'code', 'name_en', 'name_bn', 'kind', 'labour_rate', 'machine_rate', 'is_active', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['labour_rate' => 'decimal:4', 'machine_rate' => 'decimal:4', 'is_active' => 'boolean'];
    }

    public function name(?string $locale = null): string
    {
        $bn = ($locale ?? app()->getLocale()) === 'bn' && (string) $this->name_bn !== '';

        return (string) ($bn ? $this->name_bn : $this->name_en);
    }

    /** ঘণ্টার মোট হার — শ্রম + মেশিন */
    public function isOutside(): bool
    {
        return $this->kind === self::OUTSIDE;
    }

    public function hourlyRate(): string
    {
        return bcadd((string) $this->labour_rate, (string) $this->machine_rate, 4);
    }
}
