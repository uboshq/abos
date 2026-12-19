<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * মাসশেষে তালা দেওয়া পূর্বাভাস — একবারই, পরে বদলায় না।
 */
class ForecastFinal extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_forecast_finals';

    public $timestamps = false;

    protected $fillable = ['company_id', 'month', 'user_id', 'won', 'pipeline_commit', 'own_call', 'adjusted', 'final_amount', 'locked_at'];

    protected function casts(): array
    {
        return ['month' => 'date', 'locked_at' => 'datetime', 'won' => 'decimal:2', 'pipeline_commit' => 'decimal:2', 'own_call' => 'decimal:2', 'adjusted' => 'decimal:2', 'final_amount' => 'decimal:2'];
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
