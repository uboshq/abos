<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ E5 — পছন্দের তালিকার পড়ার-লিংক ([[WishlistShares]])। ⓘ টোকেনই চাবি; বন্ধ করলে সারি মোছে, নতুন করলে টোকেন বদলায়।
 *
 * @property int $id
 * @property int $storefront_id
 * @property int $customer_id
 * @property string $token
 */
class WishlistShare extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_wishlist_shares';

    protected $fillable = ['company_id', 'storefront_id', 'customer_id', 'token'];

    /** ⓘ শেয়ারের টোকেনটাই গোপন — অডিটে গেলে লিংক ফাঁস হত */
    public function auditIgnores(): array
    {
        return ['token'];
    }
}
