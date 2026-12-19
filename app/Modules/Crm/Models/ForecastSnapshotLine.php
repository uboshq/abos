<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * রোজকার ছবির এক লাইন — সেদিন সুযোগটা কার, কত, কোন শ্রেণিতে ছিল।
 */
class ForecastSnapshotLine extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_forecast_snapshot_lines';

    public $timestamps = false;

    protected $fillable = ['company_id', 'taken_on', 'opportunity_id', 'user_id', 'close_month', 'category', 'amount', 'weighted'];

    protected function casts(): array
    {
        return ['taken_on' => 'date', 'close_month' => 'date', 'amount' => 'decimal:2', 'weighted' => 'decimal:2'];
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
