<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Linen;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ বিউটি §13-70 — শাখার এক জিনিস — পরিষ্কার, ময়লা, লন্ড্রিতে (লেখে কেবল [[LinenBook]]) */
class LinenStock extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    protected $table = 'bw_linen_stocks';

    protected $fillable = ['company_id', 'branch_id', 'item_id', 'clean', 'dirty', 'at_laundry'];

    protected function casts(): array
    {
        return ['clean' => 'integer', 'dirty' => 'integer', 'at_laundry' => 'integer'];
    }

    /** @return BelongsTo<LinenItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(LinenItem::class, 'item_id');
    }
}
