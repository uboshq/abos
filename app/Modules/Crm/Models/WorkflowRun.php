<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * একটা নিয়ম একটা জিনিসে একবার চলল — কী হলো (done), কেন চলল না (skipped), বা কোথায় আটকাল (failed)। বদলায় না।
 */
class WorkflowRun extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_workflow_runs';

    public $timestamps = false;

    protected $fillable = ['company_id', 'workflow_id', 'subject_type', 'subject_id', 'status', 'detail', 'at'];

    protected function casts(): array
    {
        return ['detail' => 'array', 'at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('A workflow run is kept as it happened.');
        });
    }
}
