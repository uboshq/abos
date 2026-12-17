<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⓘ প্রস্তাবের এক সারি — যন্ত্রাংশ (মজুদের পণ্য) বা মজুরি। ⛔ মজুদ কাটে না (S4-এ Inventory দিয়ে)। */
class QuoteLine extends Model
{
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'svc_job_quote_lines';

    public const PART = 'part';

    public const LABOUR = 'labour';

    public const KINDS = [self::PART, self::LABOUR];

    protected $fillable = ['company_id', 'job_card_id', 'kind', 'product_id', 'price_item_id', 'description', 'qty', 'unit_price', 'amount', 'line_no'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'unit_price' => 'decimal:4', 'amount' => 'decimal:4'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
