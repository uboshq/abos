<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * জেতা চুক্তির একজনের কৃতিত্ব — জেতার দিনে স্থির ([[DealCredits]])।
 *
 * @property int $won_deal_id
 * @property int $user_id
 * @property int $share_bp
 * @property int $credit_paisa
 */
class DealCredit extends Model
{
    use BelongsToCompany;
    use ScopedToUserBranch;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_deal_credits';

    protected $fillable = ['company_id', 'branch_id', 'won_deal_id', 'user_id', 'share_bp', 'credit_paisa', 'won_on'];

    protected function casts(): array
    {
        return ['share_bp' => 'integer', 'credit_paisa' => 'integer', 'won_on' => 'date'];
    }
}
