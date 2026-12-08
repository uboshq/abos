<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ কাকে কোন দিনের সকালের সারাংশ গেছে (পরিকল্পনার গ-১০; [[SendMorningSummaries]]) — দিন + মানুষ একবারই।
 *
 * @property int $id
 * @property int $company_id
 * @property string $public_id
 * @property int $team_member_id
 * @property int $user_id
 * @property \Illuminate\Support\Carbon $for_date
 */
class MorningMail extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'si_morning_mails';

    protected $fillable = ['team_member_id', 'user_id', 'for_date'];

    protected function casts(): array
    {
        return ['for_date' => 'date'];
    }
}
