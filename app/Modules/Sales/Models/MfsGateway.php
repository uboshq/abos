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
 * ⭐ বিকাশ/নগদ/রকেটের অনলাইন চেকআউটের পথ — কোন MFS হিসাবে (পদ্ধতি) টাকা যায়, কোন পথে জোড়া (১২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ পথ ([[MfsGatewayDrivers]]): `manual` — ক্যাশিয়ার গ্রাহকের ফোনের TrxID হাতে লেখেন; `signed_callback` — প্রদানকারী বা
 *   মাঝের সংযোগ সই-করা বার্তায় ফল পাঠায় ([[MfsPaymentService::report()]])। আসল বিকাশ/নগদ API পরে নতুন পথ হয়ে বসে।
 * ⛔ গোপন চাবি এনক্রিপ্ট করা, মডেল থেকে বাইরে যায় না (`$hidden`)।
 */
class MfsGateway extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    protected $table = 'sal_mfs_gateways';

    protected $fillable = ['company_id', 'name', 'payment_method_id', 'driver', 'merchant_ref', 'secret', 'is_active', 'created_by'];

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
     * @param  Builder<MfsGateway>  $query
     * @return Builder<MfsGateway>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
