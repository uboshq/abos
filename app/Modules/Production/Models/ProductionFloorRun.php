<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompanyThroughParent;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property \Illuminate\Support\Carbon $started_at
 * @property \Illuminate\Support\Carbon|null $stopped_at
 *
 * ⭐ মেঝের এক দফা কাজ — কোন আদেশে, কোন কাজের জায়গায়, কে কখন শুরু আর থামালেন (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, কাজ ১).
 *
 * ⓘ থামলে মিনিট আদেশের সময়ে বসে ([[ProductionOrders::logTime()]]), `time_id` সেই সারি। চলমান দফা = `stopped_at` ফাঁকা;
 *   এক আদেশে এক কাজের জায়গায় একসাথে একটাই ([[\App\Modules\Production\Services\ShopFloor::start()]])।
 */
class ProductionFloorRun extends Model
{
    use BelongsToCompanyThroughParent;
    use HasPublicId;
    use IsAudited;

    protected $table = 'prd_floor_runs';

    protected $fillable = ['order_id', 'work_center_id', 'started_at', 'started_by', 'stopped_at', 'stopped_by', 'minutes', 'time_id'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'stopped_at' => 'datetime', 'minutes' => 'decimal:2'];
    }

    protected function companyParent(): string
    {
        return 'order';
    }

    /** @param  Builder<self>  $query */
    public function scopeRunning(Builder $query): void
    {
        $query->whereNull('stopped_at');
    }

    public function isRunning(): bool
    {
        return $this->stopped_at === null;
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

    /** @return BelongsTo<User, $this> */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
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
