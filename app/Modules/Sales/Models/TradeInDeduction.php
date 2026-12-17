<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Modules\Sales\Support\BuyBackChecks;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ পুরনো কেনার বাদের একটা নিয়ম — যাচাইয়ের এই উত্তরে (বা ব্যাটারি এই %-এর নিচে) এত টাকা বাদ (নমুনা v2 s4, অমিল ৭৭)।
 *
 * ⓘ দোকান নিজে সাজায়, শুরুতে খালি ([[TradeInDeductionController]]); দর কষে [[TradeInService::quote()]]।
 *
 * @property int $id
 * @property string $check_key
 * @property ?string $answer
 * @property ?int $battery_below
 * @property string $amount
 * @property bool $is_active
 */
class TradeInDeduction extends Model
{
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'sal_trade_in_deductions';

    protected $fillable = ['company_id', 'check_key', 'answer', 'battery_below', 'amount', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'battery_below' => 'integer', 'is_active' => 'boolean'];
    }

    /**
     * ⓘ নিয়মটা এই উত্তরে খাটে কি না — ব্যাটারিতে % ধাপের নিচে, বাকিগুলোতে উত্তর মিললে।
     *
     * @param  array<string, mixed>  $answers
     */
    public function catches(array $answers): bool
    {
        $given = $answers[$this->check_key] ?? null;
        if ($given === null || $given === '') {
            return false;
        }

        if ($this->check_key === BuyBackChecks::BATTERY) {
            return $this->battery_below !== null && is_numeric($given) && (float) $given < (float) $this->battery_below;
        }

        return (string) $given === (string) $this->answer;
    }

    /** ⓘ পর্দায় আর কাগজে নিয়মের নাম — "ব্যাটারি স্বাস্থ্য ৮০%-এর নিচে", "চার্জার / কেবল: নেই" */
    public function label(): string
    {
        $check = (string) __('sales::trade_in.check.'.$this->check_key);

        if ($this->check_key === BuyBackChecks::BATTERY) {
            return (string) __('sales::trade_in.ded_battery', ['check' => $check, 'pct' => (int) $this->battery_below]);
        }

        return $check.': '.__('sales::trade_in.answer.'.$this->answer);
    }
}
