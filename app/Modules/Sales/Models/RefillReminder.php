<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * আবার কেনার মনে-করানো SMS-এর অপেক্ষার সারি ([[CounterFeatures]] `refill`, ১৮ ডিসেম্বর ২০২৬)।
 */
class RefillReminder extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use \App\Core\Concerns\ScopedToUserDealers;
    use IsAudited;
    use BelongsToCompany;

    public const WAITING = 'waiting';

    public const SENT = 'sent';

    public const SKIPPED = 'skipped';

    protected $table = 'sal_refill_reminders';

    protected $fillable = ['company_id', 'branch_id', 'invoice_id', 'customer_id', 'product_id', 'name', 'phone', 'due_on', 'status', 'party_message_id'];

    protected function casts(): array
    {
        return ['due_on' => 'date'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'invoice_id');
    }
}
