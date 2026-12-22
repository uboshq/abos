<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ কাউন্টার বিলের বাড়তি কথা — কোথা থেকে এল, বাকির শোধের তারিখ (১৮ ডিসেম্বর ২০২৬)।
 */
class InvoiceExtra extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use IsAudited;
    use BelongsToCompany;

    /** ⓘ টপ বারের হলুদ ঘরের "বিল কোথা থেকে" — প্রথমটা আগে থেকে বাছা */
    public const SOURCES = ['walkin', 'phone', 'online', 'whatsapp'];

    protected $table = 'sal_invoice_extras';

    /** ⭐ পাইকারি বিক্রি (মালিক, MRG ২০ ডিসেম্বর ২০২৬) — `sale_kind`; খালি = সাধারণ বিক্রি */
    public const WHOLESALE = 'wholesale';

    /**
     * ⭐ জমা ও ফেরত (MRG, ২১ ডিসেম্বর ২০২৬) — `tendered` ক্রেতা মোট কত দিলেন, `change_given` কত ফেরত পেলেন, `tender_parts`
     *   প্রতিটা পথের ভাগ `[{method_id|null, amount}]` (null = নগদ)। ⛔ কেবল কাগজের কথা — খাতায় আদায় বিলের টাকাই।
     */
    protected $fillable = ['company_id', 'invoice_id', 'source', 'credit_due_on', 'sale_kind', 'tendered', 'change_given', 'tender_parts'];

    protected function casts(): array
    {
        return ['credit_due_on' => 'date', 'tender_parts' => 'array', 'tendered' => 'decimal:4', 'change_given' => 'decimal:4'];
    }

    /**
     * ⭐ "মোট ৳৭০০ · নগদ জমা ৳১,০০০ · ফেরত ৳৩০০" — কয়েক পথে দিলে প্রতিটা পথ নিজের অঙ্কে, শেষে ফেরত।
     * ⓘ ফেরত না থাকলে null — রাখা বিল, পরে শেষ করা বিল আর ঠিক টাকার বিলে লাইনই নেই। লেখা চলতি ভাষায় (ছাপায় কাগজের ভাষা)।
     *
     * @param  \Closure(string): string  $money  কাগজ বা পাতার নিজের টাকা-লেখা
     */
    public function tenderLine(string $total, \Closure $money): ?string
    {
        if ($this->change_given === null || bccomp((string) $this->change_given, '0', 4) <= 0) {
            return null;
        }

        $parts = array_values(array_filter((array) ($this->tender_parts ?? []), 'is_array'));
        if ($parts === []) {
            $parts = [['method_id' => null, 'amount' => (string) $this->tendered]];
        }

        $ids = array_values(array_filter(array_map(fn (array $p) => (int) ($p['method_id'] ?? 0), $parts)));
        $names = $ids === [] ? collect() : \App\Modules\MasterData\Models\PaymentMethod::query()->whereKey($ids)->get()->keyBy('id');
        $bn = app()->getLocale() === 'bn';

        $bits = [__('sales::tender.total', ['amount' => $money($total)])];
        foreach ($parts as $p) {
            $m = $names->get((int) ($p['method_id'] ?? 0));
            $label = $m === null
                ? (string) __('sales::field.cash')
                : (string) ($bn && filled($m->name_bn) ? $m->name_bn : $m->name_en);
            $bits[] = __('sales::tender.part', ['method' => $label, 'amount' => $money((string) ($p['amount'] ?? '0'))]);
        }
        $bits[] = __('sales::tender.change', ['amount' => $money((string) $this->change_given)]);

        return implode(' · ', $bits);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'invoice_id');
    }
}
