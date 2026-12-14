<?php

declare(strict_types=1);

namespace App\Modules\MasterData\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasActiveState;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ কার্ডে কিস্তির প্ল্যান — ব্যাংকের কার্ড-পদ্ধতি × মেয়াদ × দোকানের চার্জ (সমন্বয়কারী, ১২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ কিস্তি ব্যাংক আর গ্রাহকের মধ্যে; দোকানের খাতায় কেবল পুরো টাকার রসিদ আর চার্জের খরচ ([[CounterEmiService]])।
 * ⓘ হার শতাংশে (4.5 = ৪.৫%) — পদ্ধতির `fee_percent`-এর একই ধাঁচ।
 */
class EmiPlan extends Model
{
    use BelongsToCompany;
    use HasActiveState;
    use HasPublicId;
    use IsAudited;

    protected $table = 'mdm_emi_plans';

    /**
     * ⓘ বাংলাদেশের ব্যাংকগুলোর চালু মেয়াদ — এর বাইরে কোনো ব্যাংক EMI দেয় না।
     *
     * @var list<int>
     */
    public const MONTHS = [3, 6, 9, 12, 18, 24, 36];

    protected $fillable = ['company_id', 'payment_method_id', 'months', 'merchant_rate', 'min_amount', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return [
            'months' => 'integer',
            'merchant_rate' => 'decimal:4',
            'min_amount' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /** "City Bank কার্ড · ১২ মাস" — পদ্ধতির নাম আর মেয়াদ */
    public function label(): string
    {
        return __('master_data::emi.plan_label', [
            'method' => (string) $this->paymentMethod?->name(),
            'months' => $this->months,
        ]);
    }
}
