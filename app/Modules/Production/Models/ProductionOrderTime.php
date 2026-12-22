<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompanyThroughParent;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ আদেশে লাগা আসল সময় — কাজের জায়গা, মিনিট, আর সেই দিনের হারে শ্রম ও মেশিনের খরচ (চলতি কাজে যায়) */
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

    public function order(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'order_id');
    }

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class, 'work_center_id')->withTrashed();
    }

    public function cost(): string
    {
        return bcadd((string) $this->labour_cost, (string) $this->machine_cost, 4);
    }
}
