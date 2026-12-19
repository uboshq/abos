<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\ShopFloor;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ বিউটি — শাখার এক দিনের এক চেকলিস্ট: কোনটা হলো, কোনটা হলো না, কে করলেন (দিনে একবারই, শাখার দেয়ালের ভেতরে) */
class ShopCheck extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    protected $table = 'bw_shop_checks';

    protected $fillable = ['company_id', 'branch_id', 'checklist_id', 'day', 'answers', 'done_count', 'item_count', 'done_by'];

    protected function casts(): array
    {
        return ['answers' => 'array', 'done_count' => 'integer', 'item_count' => 'integer'];
    }

    /** @return BelongsTo<ShopChecklist, $this> */
    public function checklist(): BelongsTo
    {
        return $this->belongsTo(ShopChecklist::class);
    }

    /** @return BelongsTo<User, $this> */
    public function doer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }
}
