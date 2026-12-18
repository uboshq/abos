<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use App\Models\User;
use App\Modules\MasterData\Models\ProductCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ CRM পঞ্চম ফাঁক ৩২ — আবার কেনার মনে করানোর নিয়ম: শ্রেণি, দিন, কার হাতে ([[Repurchase]]) */
class RepurchaseRule extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ListedInViewedBranch;
    use ScopedToUserBranch;

    protected $table = 'crm_repurchase_rules';

    protected $fillable = ['company_id', 'branch_id', 'category_id', 'days', 'owner_user_id', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['days' => 'integer', 'is_active' => 'boolean', 'category_id' => 'integer', 'owner_user_id' => 'integer'];
    }

    /** @return BelongsTo<ProductCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }
}
