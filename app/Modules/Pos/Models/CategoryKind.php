<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** পণ্যের শ্রেণি কোন ব্যবসার ধরনের — পণ্যটা বিলে উঠলে এই ধরনের ঘর চায় ([[PackEngine::kindOf()]]) */
class CategoryKind extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'pos_category_kinds';

    protected $fillable = ['company_id', 'product_category_id', 'business_kind_id'];

    public function kind(): BelongsTo
    {
        return $this->belongsTo(BusinessKind::class, 'business_kind_id');
    }
}
