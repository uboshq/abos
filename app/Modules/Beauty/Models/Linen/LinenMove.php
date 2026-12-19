<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Linen;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ বিউটি §13-70 — তোয়ালে/লন্ড্রির এক চলাচল (লেখে কেবল [[LinenBook]]) */
class LinenMove extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    public const KINDS = ['use', 'send', 'back', 'add', 'discard'];

    protected $table = 'bw_linen_moves';

    protected $fillable = ['company_id', 'branch_id', 'item_id', 'kind', 'qty', 'day', 'note', 'done_by'];

    protected function casts(): array
    {
        return ['qty' => 'integer'];
    }

    /** @return BelongsTo<LinenItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(LinenItem::class, 'item_id');
    }
}
