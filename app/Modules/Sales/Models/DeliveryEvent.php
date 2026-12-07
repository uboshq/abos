<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Sales\Services\DeliveryStage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ডেলিভারির একটা ধাপ-বদল — কে, কখন, কোথা থেকে কোথায়, কেন।
 *
 * ⓘ শুধু যোগ হয়, কখনো বদলায় না। ভুল হলে পরের সারিটাই শোধরায়
 * (যেমন ট্রিপের চালক সন্ধ্যায় কথা বদলালে), আগেরটা মোছে না — নাহলে
 * "সকালে কী বলা হয়েছিল" প্রশ্নের উত্তর হারাত।
 *
 * ⭐ প্রমাণের ঘর — কে মাল বুঝে নিলেন (নাম ও ফোন)। ডেলিভারি নিয়ে প্রশ্ন
 * উঠলে এটাই প্রথম কাগজ; সই করা চালানের ছবি থাকে চালানের সংযুক্তিতে।
 *
 * @property \Illuminate\Support\Carbon|null $occurred_at
 */
class DeliveryEvent extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'sal_delivery_events';

    /**
     * ⭐ ধাপ বদলালে বার্তা — ডেলিভারি ট্র্যাকিং, ধাপ ২ (মালিকের আদেশ, ২ অক্টোবর ২০২৬)।
     *
     * ⓘ প্রতিটা ধাপ-বদলে ঠিক একটা ঘটনা-সারি হয় ([[DeliveryStageService::write()]]) — ওয়েব, QR, পোর্টাল, চালান,
     * ট্রিপ, সব পথ এখান দিয়েই; তাই একটা হুকে সব। ⛔ লেনদেন পাকা হওয়ার পরে — ফিরিয়ে নেওয়া বদলের খবর যায় না।
     */
    protected static function booted(): void
    {
        static::created(function (self $event): void {
            \Illuminate\Support\Facades\DB::afterCommit(
                fn () => app(\App\Modules\Sales\Services\TrackingNotices::class)->stageChanged($event),
            );
        });
    }

    protected $fillable = [
        'company_id', 'delivery_challan_id', 'from_stage', 'to_stage',
        'source', 'shipment_id', 'reason_code_id', 'note',
        'receiver_name', 'receiver_phone', 'occurred_at', 'created_by',
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    /** @return BelongsTo<DeliveryChallan, $this> */
    public function challan(): BelongsTo
    {
        return $this->belongsTo(DeliveryChallan::class, 'delivery_challan_id');
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** @return BelongsTo<ReasonCode, $this> */
    public function reasonCode(): BelongsTo
    {
        return $this->belongsTo(ReasonCode::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<DeliveryEventLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(DeliveryEventLine::class)->orderBy('id');
    }

    public function label(): string
    {
        return DeliveryStage::label((string) $this->to_stage);
    }
}
