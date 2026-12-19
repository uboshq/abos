<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * মাসের অনুমান — কর্মী নিজে, বা ম্যানেজার কারণসহ বদলান। শুধু যোগ হয়; সবশেষেরটা গোনা হয়।
 */
class ForecastCall extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_forecast_calls';

    public $timestamps = false;

    protected $fillable = ['company_id', 'month', 'subject_user_id', 'category', 'amount', 'reason', 'made_by_user_id', 'made_at'];

    protected function casts(): array
    {
        return ['month' => 'date', 'made_at' => 'datetime', 'amount' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('This forecast row is kept as it was written.');
        });

        static::deleting(function (): void {
            throw new LogicException('This forecast row is never deleted.');
        });
    }
}
