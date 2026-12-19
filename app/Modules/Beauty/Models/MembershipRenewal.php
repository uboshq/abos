<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি — একটা সদস্যপদের মেয়াদের নবায়ন ([[\App\Modules\Beauty\Services\MembershipRenewals]]): চাওয়া → নবায়িত, বা grace-এর পরে বন্ধ।
 * ⓘ এক মেয়াদে একবার (`bwmr_once_uq`); পরের মেয়াদ নতুন সদস্যপদের সারি, তার নবায়ন নতুন সারি।
 */
class MembershipRenewal extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const ASKED = 'asked';

    public const RENEWED = 'renewed';

    public const LAPSED = 'lapsed';

    protected $table = 'bw_membership_renewals';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['period_ends_on' => 'date', 'renewed_at' => 'datetime', 'lapsed_at' => 'datetime'];
    }
}
