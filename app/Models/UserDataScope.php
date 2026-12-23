<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Services\DataScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * একজন ব্যবহারকারীর একটা সীমা — একটা শাখা, বা একটা গুদাম।
 *
 * সারি না থাকা মানে সীমা নেই, অর্থাৎ সব দেখা যায়। কারণটা মাইগ্রেশনে
 * লেখা: উল্টো ধরলে ফিচারটা চালু হওয়ার মুহূর্তে সবাই অন্ধ হয়ে যেতেন।
 */
class UserDataScope extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** শাখা — বেশিরভাগ কাগজে এই ঘরটাই আছে। */
    public const BRANCH = 'branch';

    /** গুদাম — মজুদের কাগজে। */
    public const WAREHOUSE = 'warehouse';

    protected $table = 'user_data_scopes';

    /**
     * ⛔ দেয়াল বদলালে মনে রাখা উত্তরও মোছে ([[\App\Core\Services\DataScope::forget()]], ২৩ ডিসেম্বর ২০২৬)।
     * ⓘ DataScope অনুরোধ-জুড়ে একটাই (scoped) আর মানুষপ্রতি উত্তর মনে রাখে। আগে সারি লেখার পরেও পুরনো উত্তর থাকত — একই অনুরোধে বা
     *   কিউর কাজে দেয়াল বসিয়ে পড়লে "দেয়াল নেই" (ডেমোর বীজে বিক্রয়কর্মীর ডিপো বসানোর আগের উত্তর পুরো পরীক্ষায় থেকে যেত; বীজ-একবারের পথ ধরেছে)।
     */
    protected static function booted(): void
    {
        $forget = static fn () => app(DataScope::class)->forget();
        static::saved($forget);
        static::deleted($forget);
    }

    protected $fillable = [
        'company_id', 'user_id', 'scope_type', 'scope_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'scope_id' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
