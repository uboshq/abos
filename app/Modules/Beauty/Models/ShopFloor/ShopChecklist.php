<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\ShopFloor;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** ⭐ বিউটি — দোকান খোলা/বন্ধ/পরিচ্ছন্নতার চেকলিস্টের ছাঁচ (কোম্পানির): প্রশ্নের তালিকা (items = ["…"]) */
class ShopChecklist extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const KINDS = ['open', 'close', 'hygiene'];

    protected $table = 'bw_shop_checklists';

    protected $fillable = ['company_id', 'kind', 'name', 'items', 'active'];

    protected function casts(): array
    {
        return ['items' => 'array', 'active' => 'boolean'];
    }
}
