<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\MasterData\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ⭐ ব্যাংকের কার্ড মেশিন (ECR) — কোন ব্যাংকের হিসাবে টাকা যায় (পদ্ধতি), আর কোন পথে জোড়া (মালিক, ১২ ডিসেম্বর ২০২৬: "সবভাবেই")।
 *
 * ⓘ পথ ([[CardTerminalDrivers]]): `manual` — মেশিনের স্লিপ থেকে অনুমোদন নম্বর হাতে; `signed_callback` — কাউন্টারের সংযোগ-প্রোগ্রাম,
 *   Android মেশিনের অ্যাপ বা ব্যাংকের ক্লাউড সই-করা বার্তায় ফল পাঠায় ([[CardChargeService::report()]])।
 * ⛔ গোপন চাবি এনক্রিপ্ট করা থাকে আর মডেল থেকে বাইরে যায় না (`$hidden`)।
 */
class CardTerminal extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    protected $table = 'sal_card_terminals';

    protected $fillable = ['company_id', 'name', 'payment_method_id', 'driver', 'terminal_ref', 'secret', 'is_active', 'created_by'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * @param  Builder<CardTerminal>  $query
     * @return Builder<CardTerminal>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
