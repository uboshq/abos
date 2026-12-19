<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserDealers;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ E8 — পণ্য নিয়ে ক্রেতার একটা প্রশ্ন আর কর্মীর উত্তর ([[Questions]])।
 *
 * @property int $id
 * @property int $storefront_id
 * @property int $product_id
 * @property int $customer_id
 * @property string $body
 * @property string $status
 * @property string|null $answer
 */
class Question extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    // ⓘ ডিলারের দেয়াল — দেয়ালের বিক্রয়কর্মী কেবল নিজের ডিলারের সারি (ba1 লাল, 20 Dec 2026)
    use ScopedToUserDealers;

    public const PENDING = 'pending';

    public const ANSWERED = 'answered';

    public const HIDDEN = 'hidden';

    protected $table = 'commerce_questions';

    protected $fillable = ['company_id', 'storefront_id', 'product_id', 'customer_id', 'body', 'status', 'answer', 'answered_by', 'answered_at'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class, 'storefront_id');
    }

    /** ⓘ দোকানে নাম — প্রথম নাম আর শেষের আদ্যক্ষর (পুরো নাম বা ফোন নয়), রিভিউয়ের মতোই */
    public function shownName(): string
    {
        $parts = preg_split('/\s+/u', trim((string) $this->customer?->name_en)) ?: [];
        $first = $parts[0] ?? '';
        $last = count($parts) > 1 ? mb_substr((string) end($parts), 0, 1).'.' : '';

        return trim($first.' '.$last) !== '' ? trim($first.' '.$last) : '—';
    }
}
