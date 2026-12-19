<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ কাউন্টার বিলের বাড়তি কথা — কোথা থেকে এল, বাকির শোধের তারিখ (১৮ ডিসেম্বর ২০২৬)।
 */
class InvoiceExtra extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use \App\Core\Concerns\IsAudited;
    use BelongsToCompany;

    /** ⓘ টপ বারের হলুদ ঘরের "বিল কোথা থেকে" — প্রথমটা আগে থেকে বাছা */
    public const SOURCES = ['walkin', 'phone', 'online', 'whatsapp'];

    protected $table = 'sal_invoice_extras';

    /** ⭐ পাইকারি বিক্রি (মালিক, MRG ২০ ডিসেম্বর ২০২৬) — `sale_kind`; খালি = সাধারণ বিক্রি */
    public const WHOLESALE = 'wholesale';

    protected $fillable = ['company_id', 'invoice_id', 'source', 'credit_due_on', 'sale_kind'];

    protected function casts(): array
    {
        return ['credit_due_on' => 'date'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'invoice_id');
    }
}
