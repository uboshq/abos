<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * ⭐ রঙের ফর্মুলা কার্ডের এক লাইন — কোন রং কত গ্রাম, অক্সিডেন্ট কত %, কত গ্রাম, কত মিনিট বসা (নমুনা B0, ট্যাব ৮)।
 * ⛔ প্রতি ভিজিটে কেবল নতুন লাইন: বদলানো বা মোছা মডেলই ফেরায়, যাতে "আগেরবার ঠিক কী দিয়েছিলাম" কখনো হারায় না।
 */
class ColourFormula extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_colour_formulas';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['done_on' => 'date', 'shade_grams' => 'decimal:2', 'developer_percent' => 'decimal:2', 'developer_grams' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('bw_colour_formulas is insert-only.'));
        static::deleting(fn () => throw new LogicException('bw_colour_formulas is insert-only.'));
    }
}
