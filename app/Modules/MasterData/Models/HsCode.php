<?php

declare(strict_types=1);

namespace App\Modules\MasterData\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasActiveState;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\IsMasterRecord;
use App\Core\Contracts\Drillable;
use App\Core\Contracts\MasterRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ⭐ HS কোড — বিশ্ব শুল্ক সংস্থার পণ্য-শ্রেণি (আমদানি, শুল্ক, ভ্যাট) (মালিক, ১৬ ডিসেম্বর ২০২৬: "মাস্টার ডাটা যাতে আন্তর্জাতিক নিয়মই হয়")। ব্র্যান্ডের ছাঁচেই।
 */
class HsCode extends Model implements Drillable, MasterRecord
{
    use BelongsToCompany;
    use HasActiveState;
    use HasFactory;
    use HasPublicId;
    use IsAudited;
    use IsMasterRecord;
    use SoftDeletes;

    protected $table = 'mdm_hs_codes';

    protected $fillable = [
        'company_id', 'code', 'name_en', 'name_bn', 'is_active', 'created_by', 'customs_duty', 'vat_rate',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'customs_duty' => 'decimal:2', 'vat_rate' => 'decimal:2'];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // ── Drillable — নিয়ম ১ ────────────────────────────────────────────

    public static function drillSourceType(): string
    {
        return 'hs_code';
    }

    public function drillDocumentNo(): string
    {
        return $this->code;
    }

    public function drillLabel(): string
    {
        return $this->name();
    }

    public function drillRoute(): array
    {
        return ['master_data.list.index', ['kind' => 'hs-codes']];
    }
}
