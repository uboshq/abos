<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompanyThroughParent;
use App\Core\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ D5চ — কোন অর্ডারে কোন ক্রেতা সেলের কতটা নিলেন; বাতিলে `released_at` ([[FlashSales::release()]])।
 *
 * @property int $id
 * @property int $flash_sale_line_id
 * @property int $online_order_id
 * @property int $customer_id
 * @property string $qty
 */
class FlashSaleUse extends Model
{
    // ⓘ নিজের company_id নেই — কোম্পানির দেয়াল মাথার কাগজ দিয়ে (গভীর অডিট ২১ ডিসেম্বর ২০২৬; [[BelongsToCompanyThroughParent]])
    use BelongsToCompanyThroughParent;
    use HasPublicId;

    /** ⓘ কেবল যোগ হয়; একমাত্র বদল `released_at`, সেটাই নিজের সময় রাখে */
    public const UPDATED_AT = null;

    protected $table = 'commerce_flash_sale_uses';

    protected $fillable = ['flash_sale_line_id', 'online_order_id', 'customer_id', 'qty', 'released_at'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'released_at' => 'datetime'];
    }

    /**
     * ⛔ সেলের ব্যবহার বদলায় না — একটাই বদল চলে: অর্ডার বাতিলে একবার `released_at` বসা ([[FlashSales::release()]]); অঙ্ক, অর্ডার, ক্রেতা
     * কখনো নয়, আর ছাড়া ব্যবহার আবার ধরা নয় (CO, ২০ ডিসেম্বর ২০২৬; [[AnAppendOnlyLogCannotBeRewrittenTest]])। তাই অডিটের বাইরে।
     */
    protected static function booted(): void
    {
        static::updating(function (self $use): void {
            $changed = array_keys($use->getDirty());
            $releasesOnce = $changed === ['released_at'] && $use->getOriginal('released_at') === null && $use->released_at !== null;

            if (! $releasesOnce) {
                throw new \LogicException('⛔ ফ্ল্যাশ সেলের ব্যবহার #'.$use->id.' বদলানো যায় না — কেবল বাতিলে একবার ছাড়া হয় (released_at)।');
            }
        });
    }

    /** @return BelongsTo<OnlineOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    protected function companyParent(): string
    {
        return 'order';
    }
}
