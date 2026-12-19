<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি — সেবায় খরচ হওয়া মাল ([[\App\Core\Engines\Backbar\BackbarEngine]]); used = মজুদ থেকে বেরিয়েছে, short = মজুদ কম ছিল (সতর্কতা),
 *   returned = বিল ফেরতে উল্টো সারিতে ফিরেছে।
 */
class BackbarUse extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const USED = 'used';

    public const SHORT = 'short';

    public const RETURNED = 'returned';

    protected $table = 'bw_backbar_uses';

    /** money and shares come back as exact decimal strings, never a float */
    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'unit_cost' => 'decimal:4'];
    }

    protected $guarded = ['id', 'public_id', 'company_id'];
}
