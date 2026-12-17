<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⓘ প্রস্তাবের এক সারি — যন্ত্রাংশ (মজুদের পণ্য) বা মজুরি। ⛔ মজুদ কাটে না (S4-এ Inventory দিয়ে)। */
class QuoteLine extends Model
{
    use HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'svc_job_quote_lines';

    public const PART = 'part';

    public const LABOUR = 'labour';

    public const KINDS = [self::PART, self::LABOUR];

    protected $fillable = ['company_id', 'job_card_id', 'kind', 'product_id', 'price_item_id', 'description', 'qty', 'unit_price', 'amount', 'line_no', 'used_qty', 'old_part', 'option_no', 'customer_supplied', 'part_serial', 'part_warranty_to', 'commission', 'std_minutes'];

    /** ⭐ ফাঁক ৬২ — একটা কোটেশনে সর্বোচ্চ কয়টা বিকল্প */
    public const OPTIONS = [1, 2, 3];

    /** ⭐ ফাঁক ৬৫ — পর্দার বাছাইয়ে গ্রাহকের আনা যন্ত্রাংশ (খাতায় PART + customer_supplied) */
    public const OWN_PART = 'own_part';

    /** ⭐ ফাঁক ৪২ — পুরনো যন্ত্রাংশের কী হলো */
    public const OLD_PART = ['returned', 'kept_claim', 'scrapped'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'unit_price' => 'decimal:4', 'amount' => 'decimal:4', 'used_qty' => 'decimal:4', 'option_no' => 'integer', 'customer_supplied' => 'boolean', 'part_warranty_to' => 'date', 'commission' => 'decimal:4', 'std_minutes' => 'integer'];
    }

    /** ⭐ ফাঁক ১৫৬ */
    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** ⭐ ফাঁক ১৪ — বিলে আর মজুদে যা যায়: সত্যিই লাগা সংখ্যা, না বলা থাকলে কোটেশনের */
    public function billedQty(): string
    {
        return $this->used_qty === null ? (string) $this->qty : (string) $this->used_qty;
    }

    public function billedAmount(): string
    {
        return $this->used_qty === null ? (string) $this->amount : bcmul((string) $this->used_qty, (string) $this->unit_price, 4);
    }
}
