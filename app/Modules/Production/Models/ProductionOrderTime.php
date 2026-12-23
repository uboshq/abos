<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompanyThroughParent;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * ⭐ আদেশে লাগা আসল সময় — কাজের জায়গা, মিনিট, আর সেই দিনের হারে শ্রম ও মেশিনের খরচ (চলতি কাজে যায়)
 *
 * @property Carbon $logged_on
 */
class ProductionOrderTime extends Model
{
    use BelongsToCompanyThroughParent;
    use HasPublicId;
    use IsAudited;

    protected $table = 'prd_order_times';

    protected $fillable = ['order_id', 'work_center_id', 'step', 'minutes', 'labour_cost', 'machine_cost', 'logged_on', 'created_by'];

    protected function casts(): array
    {
        return ['minutes' => 'decimal:2', 'labour_cost' => 'decimal:4', 'machine_cost' => 'decimal:4', 'logged_on' => 'date'];
    }

    protected function companyParent(): string
    {
        return 'order';
    }

    /** @return BelongsTo<ProductionOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'order_id');
    }

    /** @return BelongsTo<WorkCenter, $this> */
    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class, 'work_center_id')->withTrashed();
    }

    public function cost(): string
    {
        return bcadd((string) $this->labour_cost, (string) $this->machine_cost, 4);
    }

    /** ⓘ অডিটের সারি মাথার কাগজের কোম্পানির খাতায় — প্রসঙ্গের নয় ([[BomLine::auditCompanyId()]]-এর একই কারণ) */
    public function auditCompanyId(): ?int
    {
        $id = $this->order?->company_id;

        return $id === null ? null : (int) $id;
    }

    public function auditBranchId(): ?int
    {
        $id = $this->order?->branch_id;

        return $id === null ? null : (int) $id;
    }
}
