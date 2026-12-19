<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Academy;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** ⭐ বিউটি একাডেমি — ভর্তির এক আদায় — আদায়ের ভাউচার; advance (২১৬১) বা income (৪৩৮০) (লেখে কেবল [[\App\Core\Engines\Enrolment\EnrolmentEngine]]-এর দরজা বা কোর্স/ব্যাচের পর্দা)। */
class EnrolmentPayment extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_enrolment_payments';

    protected $fillable = ['enrolment_id', 'amount', 'paid_on', 'voucher_id', 'booked_to', 'recognized_ref', 'created_by', 'vat', 'idempotency_key', 'vat_account_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'vat' => 'decimal:4', 'paid_on' => 'date'];
    }
}
