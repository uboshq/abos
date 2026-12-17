<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ওষুধের বিলের ডাক্তার, রোগী, আর প্রেসক্রিপশনের ছবি আছে কিনা ([[CounterFeatures]] `doctor`, ১৮ ডিসেম্বর ২০২৬)।
 */
class InvoiceRx extends Model
{
    use BelongsToCompany;

    protected $table = 'sal_invoice_rx';

    protected $fillable = ['company_id', 'invoice_id', 'doctor', 'patient', 'has_photo'];

    protected function casts(): array
    {
        return ['has_photo' => 'boolean'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'invoice_id');
    }
}
