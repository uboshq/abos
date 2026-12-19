<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * Beauty D5 - a package, membership, wallet top-up or gift card bought on the brand's site ([[\App\Modules\Beauty\Services\Digital\WebOrders]]).
 */
class WebOrder extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const PACKAGE = 'package';

    public const MEMBERSHIP = 'membership';

    public const WALLET = 'wallet';

    public const GIFT_CARD = 'gift_card';

    public const KINDS = [self::PACKAGE, self::MEMBERSHIP, self::WALLET, self::GIFT_CARD];

    public const OPEN = 'open';

    public const PAID = 'paid';

    public const FULFILLED = 'fulfilled';

    protected $table = 'bw_web_orders';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['net' => 'decimal:4', 'vat' => 'decimal:4', 'total' => 'decimal:4', 'paid_at' => 'datetime', 'fulfilled_at' => 'datetime'];
    }
}
