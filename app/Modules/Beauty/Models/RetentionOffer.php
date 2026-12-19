<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * ⭐ বিউটি — একটা পাঠানো অফার (জন্মদিন/বিবাহবার্ষিকী বা ফেরানো), চাবিতে একবারই ([[\App\Modules\Beauty\Retention\BeautyOffers]])।
 * ⛔ কেবল নতুন সারি — কাকে কী ছাড় দেওয়া হয়েছিল তার খাতা বদলায় না; "ফিরেছেন" বুকিং থেকে পড়া হয়, এখানে লেখা নয়।
 */
class RetentionOffer extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const BIRTHDAY = 'birthday';

    public const ANNIVERSARY = 'anniversary';

    public const LAPSED = 'lapsed';

    protected $table = 'bw_retention_offers';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['percent' => 'integer', 'valid_from' => 'date', 'valid_to' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('bw_retention_offers is insert-only.'));
        static::deleting(fn () => throw new LogicException('bw_retention_offers is insert-only.'));
    }
}
