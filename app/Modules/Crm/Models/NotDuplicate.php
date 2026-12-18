<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/** ⭐ CRM চতুর্থ ফাঁক ২৯ — "এই দুটো আলাদা" বলা জোড়া, একই শাখার ([[PossibleDuplicates]]) */
class NotDuplicate extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ListedInViewedBranch;
    use ScopedToUserBranch;

    protected $table = 'crm_not_duplicates';

    protected $fillable = ['company_id', 'branch_id', 'kind', 'first_id', 'second_id', 'dismissed_by'];

    protected function casts(): array
    {
        return ['first_id' => 'integer', 'second_id' => 'integer', 'branch_id' => 'integer'];
    }
}
