<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ গ্যাপ ১৭ — এক অর্ডারে রিভিউ চাওয়া হয়েছে কি না ([[ReviewAsks]])।
 *
 * @property int $online_order_id
 * @property int $customer_id
 * @property string $outcome
 */
class ReviewAsk extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const SENT = 'sent';

    public const SKIPPED = 'skipped';

    protected $table = 'commerce_review_asks';

    protected $fillable = ['company_id', 'online_order_id', 'customer_id', 'outcome'];

    protected function casts(): array
    {
        return [
            'online_order_id' => 'integer',
            'customer_id' => 'integer',
        ];
    }
}
