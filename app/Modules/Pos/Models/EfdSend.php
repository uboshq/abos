<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ একটা বিল যন্ত্রে যাওয়ার লগ ([[EfdLink]]; ১৭ ডিসেম্বর ২০২৬)।
 * ⓘ pending = এখনো চেষ্টা হয়নি · awaiting = হাতের যন্ত্র, নম্বর বসানো বাকি · sent = নম্বর পেয়েছে · failed = যন্ত্র ফেরাল, আবার চেষ্টা হবে।
 *
 * @property int $id
 * @property int $device_id
 * @property int $sales_invoice_id
 * @property string $status
 * @property int $attempts
 * @property string|null $efd_no
 * @property string|null $qr_payload
 */
class EfdSend extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use IsAudited;
    use BelongsToCompany;

    public const PENDING = 'pending';

    public const AWAITING = 'awaiting';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    /** ⓘ এর পরে আর নিজে থেকে চেষ্টা নয় — লগে "আবার চেষ্টা" চাপতে হয়। */
    public const MAX_AUTO_ATTEMPTS = 5;

    protected $table = 'pos_efd_sends';

    protected $fillable = ['company_id', 'branch_id', 'device_id', 'sales_invoice_id', 'status', 'attempts', 'efd_no',
        'qr_payload', 'error', 'last_tried_at', 'sent_at', 'recorded_by'];

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'last_tried_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    /** @return BelongsTo<EfdDevice, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(EfdDevice::class, 'device_id');
    }

    /** @return BelongsTo<SalesInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
