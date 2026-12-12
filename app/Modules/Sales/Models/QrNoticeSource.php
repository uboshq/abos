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
 * ⭐ বাংলা QR-এর "টাকা এল" খবরের উৎস — কোন পদ্ধতির খবর, কোন পথে (১২ ডিসেম্বর ২০২৬; [[QrPaymentService]])।
 *
 * ⓘ পথ: `manual` — ব্যাংকের সাথে জোড়া নেই, ক্যাশিয়ার গ্রাহকের ফোন দেখে রেফারেন্স লেখেন (আগের পথ);
 *   `signed_callback` — ব্যাংক (ইসলামী, EBL) বা মাঝের সংযোগ সই-করা খবর পাঠায় ([[QrPaymentService::report()]])।
 * ⛔ গোপন চাবি এনক্রিপ্ট করা, মডেল থেকে বাইরে যায় না (`$hidden`)।
 */
class QrNoticeSource extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    public const MANUAL = 'manual';

    public const SIGNED_CALLBACK = 'signed_callback';

    protected $table = 'sal_qr_notice_sources';

    protected $fillable = ['company_id', 'payment_method_id', 'driver', 'secret', 'is_active', 'created_by'];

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
     * @param  Builder<QrNoticeSource>  $query
     * @return Builder<QrNoticeSource>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
