<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Builder;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ বিউটি B4 — ভিজিটের পরে গ্রাহকের মতামত: ১–৫ তারা আর মন্তব্য, একবারই ([[\App\Modules\Beauty\Retention\Reviews]])।
 * ⓘ লিংকের টোকেন খাতায় নেই — কেবল sha256; শাখার দেয়াল branch_id দিয়ে।
 */
class Review extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    /** এর নিচে বা সমান = খারাপ মতামত, ম্যানেজারের নোটিশে */
    public const BAD_AT_MOST = 2;

    protected $table = 'bw_reviews';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['asked_at' => 'datetime', 'answered_at' => 'datetime', 'rating' => 'integer'];
    }

    /** টোকেন দিয়ে — সব কোম্পানি জুড়ে (দরজা কোম্পানি চেনার আগে) */
    public static function forToken(string $token): ?self
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }

        return self::acrossAllCompanies()->where('token_hash', hash('sha256', $token))->first();
    }

    public function scopeAnswered(Builder $q): void
    {
        $q->whereNotNull('answered_at');
    }

    /**
     * The guest who answered. Company wall (and dealer wall), no branch wall.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }
}
