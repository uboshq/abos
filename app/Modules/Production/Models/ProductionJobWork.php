<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompanyThroughParent;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ বাইরে কাজ করানো — আদেশের মাল কোন কারিগরের কাছে গেল, কবে ফিরল, মজুরি কত (উৎপাদন ধাপ ৫).
 */
class ProductionJobWork extends Model
{
    use BelongsToCompanyThroughParent;
    use HasPublicId;
    use IsAudited;

    public const SENT = 'sent';

    public const RETURNED = 'returned';

    protected $table = 'prd_job_works';

    protected $fillable = ['order_id', 'work_center_id', 'status', 'sent_on', 'sent_note', 'returned_on', 'charge', 'bill_no', 'created_by'];

    protected function casts(): array
    {
        return ['sent_on' => 'date', 'returned_on' => 'date', 'charge' => 'decimal:4'];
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

    public function isOut(): bool
    {
        return $this->status === self::SENT;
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
