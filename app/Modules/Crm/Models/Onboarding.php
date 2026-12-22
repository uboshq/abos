<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ চালু করার সারি — রাজি হওয়া একটা দোকান, পাঁচ ধাপে (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৬ ক; [[Onboardings]])।
 * ⓘ ধাপ: ১ রাজি · ২ টাকা পেয়েছি · ৩ কোম্পানি খোলা (মডিউল টিক) · ৪ পণ্য আর পুরনো হিসাব তোলা · ৫ প্রশিক্ষণ দিয়ে চালু।
 *   প্রতিটা ধাপের তারিখ আলাদা ঘরে — কোন ধাপে কতদিন আটকে তা সেখান থেকে।
 */
class Onboarding extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** ধাপ → কবে হলো তার ঘর */
    public const STEPS = [1 => 'agreed_at', 2 => 'paid_at', 3 => 'opened_at', 4 => 'data_at', 5 => 'live_at'];

    public const LAST = 5;

    protected $table = 'crm_onboardings';

    protected $fillable = [
        'company_id', 'shop_visit_id', 'shop_name', 'step', 'agreed_at', 'paid_at', 'opened_at', 'data_at', 'live_at', 'note', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'step' => 'integer',
            'agreed_at' => 'datetime',
            'paid_at' => 'datetime',
            'opened_at' => 'datetime',
            'data_at' => 'datetime',
            'live_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ShopVisit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(ShopVisit::class, 'shop_visit_id');
    }

    public function isLive(): bool
    {
        return $this->step >= self::LAST && $this->live_at !== null;
    }

    /** এখনকার ধাপে কতদিন — শেষ যে ধাপ হলো তার তারিখ থেকে আজ পর্যন্ত */
    public function daysInStep(): int
    {
        $since = $this->{self::STEPS[max(1, min(self::LAST, $this->step))]} ?? $this->agreed_at;

        return $since === null ? 0 : (int) $since->copy()->startOfDay()->diffInDays(now()->startOfDay());
    }

    /** তালিকা আর খোঁজে নাম */
    public function nameWithPoint(): string
    {
        return $this->shop_name;
    }
}
