<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি — বিলের একটা লাইন কোন কর্মীর (সেবা করলেন বা পণ্য বেচলেন) — [[BeautyCheckout]] লেখে, Commission-এর খাওয়ানো পড়ে।
 */
class BillLine extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const SERVICE = 'service';

    public const PRODUCT = 'product';

    protected $table = 'bw_bill_lines';

    protected $guarded = ['id', 'public_id', 'company_id'];
}
