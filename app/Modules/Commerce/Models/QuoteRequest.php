<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserDealers;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesQuotation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ E2 — দোকান থেকে দর চাওয়া: ক্রেতা + দোকান + বিক্রয়ের উদ্ধৃতি ([[QuoteRequests]])।
 *
 * @property int $id
 * @property int $storefront_id
 * @property int $customer_id
 * @property int $sales_quotation_id
 * @property ?string $note
 */
class QuoteRequest extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    // ⓘ ডিলারের দেয়াল — দেয়ালের বিক্রয়কর্মী কেবল নিজের ডিলারের সারি (ba1 লাল, 20 Dec 2026)
    use ScopedToUserDealers;

    protected $table = 'commerce_quote_requests';

    protected $fillable = ['company_id', 'storefront_id', 'customer_id', 'sales_quotation_id', 'note', 'ip'];

    protected $hidden = ['ip'];

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class, 'storefront_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /** @return BelongsTo<SalesQuotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(SalesQuotation::class, 'sales_quotation_id');
    }

    /** ⓘ হেডারের শাখা — দোকান ধরে */
    public function scopeInViewedBranch(Builder $query): Builder
    {
        return $query->whereIn('storefront_id', Storefront::viewedIds());
    }
}
