<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * কোম্পানির বিলে যিনি মাল নিলেন — নাম, ফোন, কোম্পানির রেফ, কোম্পানির ভাগ ([[CounterFeatures]] `company_bill`)।
 */
class InvoiceBilledFor extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use IsAudited;
    use BelongsToCompany;

    protected $table = 'sal_invoice_billed_for';

    protected $fillable = ['company_id', 'invoice_id', 'name', 'phone', 'ref', 'company_share'];

    protected function casts(): array
    {
        return ['company_share' => 'decimal:4'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'invoice_id');
    }
}
