<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * ⭐ ওয়ারেন্টি-দাবি (RMA) — গ্রাহক একটা পিস ফেরত আনলেন, সমস্যা নিয়ে (POS warranty/RMA, ১২ ডিসেম্বর ২০২৬)।
 *
 * ── ধাপ ──────────────────────────────────────────────────────────────
 *   received  → দোকানে নেওয়া হল; পিস `in_rma`
 *   sent_out  → কোম্পানির সার্ভিসে বা সরবরাহকারীর কাছে পাঠানো (`sent_to_kind` = vendor | service)
 *   back      → ফিরে এসেছে, দোকানে
 *   returned  → গ্রাহককে ফেরত (সারানো বা যেমন ছিল) — পিস আবার `sold`
 *   replaced  → একই পণ্যের আরেকটা পিস দেওয়া হল — নতুনটা গ্রাহকের নামে `sold`, পুরনোটা দোকানে `returned`
 *
 * ⓘ received বা back থেকে সরাসরি returned/replaced চলে (দোকানেই সারানো বা সাথে সাথে বদল)।
 * ⓘ "ওয়ারেন্টির মধ্যে কি না" খোলার দিনেই বসে ([[RmaService::open()]]) আর বদলায় না।
 *
 * @property int $id
 * @property string $case_no
 * @property int $serial_number_id
 * @property int $product_id
 * @property ?int $warehouse_id
 * @property ?string $customer_name
 * @property ?string $customer_phone
 * @property ?string $sale_source_type
 * @property ?int $sale_source_id
 * @property ?Carbon $sold_on
 * @property string $problem
 * @property Carbon $received_on
 * @property ?Carbon $warranty_to
 * @property bool $within_warranty
 * @property string $status
 * @property ?string $sent_to_kind
 * @property ?string $sent_to_name
 * @property ?Carbon $sent_on
 * @property ?Carbon $back_on
 * @property ?string $back_note
 * @property ?Carbon $closed_on
 * @property ?int $replacement_serial_id
 */
class RmaCase extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'inv_rma_cases';

    public const RECEIVED = 'received';

    public const SENT_OUT = 'sent_out';

    public const BACK = 'back';

    public const RETURNED = 'returned';

    public const REPLACED = 'replaced';

    /** @var list<string> */
    public const STATES = [self::RECEIVED, self::SENT_OUT, self::BACK, self::RETURNED, self::REPLACED];

    /** ⓘ দাবি খোলা — পিস এখনো দোকানের বা সার্ভিসের হাতে */
    public const OPEN = [self::RECEIVED, self::SENT_OUT, self::BACK];

    public const TO_VENDOR = 'vendor';

    public const TO_SERVICE = 'service';

    /** @var list<string> */
    public const SENT_TO = [self::TO_VENDOR, self::TO_SERVICE];

    protected $fillable = [
        'company_id', 'case_no', 'serial_number_id', 'product_id', 'warehouse_id',
        'customer_name', 'customer_phone', 'sale_source_type', 'sale_source_id', 'sold_on',
        'problem', 'received_on', 'warranty_to', 'within_warranty',
        'status', 'sent_to_kind', 'sent_to_name', 'sent_on', 'back_on', 'back_note', 'closed_on',
        'replacement_serial_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'sold_on' => 'date',
            'received_on' => 'date',
            'warranty_to' => 'date',
            'within_warranty' => 'boolean',
            'sent_on' => 'date',
            'back_on' => 'date',
            'closed_on' => 'date',
        ];
    }

    public function piece(): BelongsTo
    {
        return $this->belongsTo(SerialNumber::class, 'serial_number_id');
    }

    public function replacement(): BelongsTo
    {
        return $this->belongsTo(SerialNumber::class, 'replacement_serial_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }
}
