<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * একটা পণ্য একটা দোকানে: চালু কিনা, কবে থেকে কবে পর্যন্ত।
 *
 * ⓘ চালু মানেই দেখা যাবে, এমন নয়: দাম না থাকলে বা (দোকানের নিয়মে) মজুদ শূন্য হলে [[ShopShelf]] লুকায়।
 *
 * @property int $storefront_id
 * @property int $product_id
 * @property bool $published
 * @property \Illuminate\Support\Carbon|null $publish_from
 * @property \Illuminate\Support\Carbon|null $publish_to
 */
class StorefrontProduct extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use \App\Core\Concerns\IsAudited;
    /** ⭐ গ্যাপ ৬৫ — আসার আগেই অর্ডার */
    public const PREORDER = 'preorder';

    /** ⭐ গ্যাপ ৬৫ — শেষ হলেও অর্ডার */
    public const BACKORDER = 'backorder';

    public const ADVANCE_MODES = [self::PREORDER, self::BACKORDER];

    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_storefront_products';

    protected $fillable = ['company_id', 'storefront_id', 'product_id', 'published', 'publish_from', 'publish_to', 'created_by', 'min_qty', 'max_qty', 'related', 'max_per_buyer', 'advance_mode', 'available_on'];

    protected function casts(): array
    {
        return [
            'published' => 'boolean',
            // ⭐ গ্যাপ ৬৫ — প্রি/ব্যাক-অর্ডার
            'available_on' => 'date',
            'publish_from' => 'datetime',
            'publish_to' => 'datetime',
            // ⭐ E9 — অর্ডারপ্রতি সীমা ([[OrderLimits]])
            'min_qty' => 'decimal:4',
            'max_qty' => 'decimal:4',
            // ⭐ গ্যাপ ৪৫ — ক্রেতাপিছু সব অর্ডার মিলিয়ে ([[OrderLimits::perBuyer()]])
            'max_per_buyer' => 'decimal:4',
            // ⭐ গ্যাপ ৩৯ — কর্মীর বাছা পণ্যের id ([[RelatedPicks]])
            'related' => 'array',
        ];
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    /** ⓘ এই মুহূর্তে প্রকাশের মেয়াদের ভেতরে কিনা। */
    public function isInWindow(?\DateTimeInterface $at = null): bool
    {
        $at ??= now();

        return $this->published
            && ($this->publish_from === null || $this->publish_from <= $at)
            && ($this->publish_to === null || $this->publish_to > $at);
    }
}
