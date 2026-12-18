<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ সার্ভিসের ফাঁক ৮৬ — যন্ত্র ছাড়া দাম জানতে চাওয়ার এস্টিমেট। ⓘ সারি json-এ (বর্ণনা, টাকা); কাজ হলে `job_card_id`।
 *
 * @property list<array{description: string, amount: string}> $lines
 */
class Estimate extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    public const MAX_LINES = 20;

    protected $table = 'svc_estimates';

    protected $fillable = ['company_id', 'branch_id', 'document_no', 'customer_name', 'customer_phone', 'device_type', 'brand', 'model',
        'problem', 'lines', 'total', 'valid_until', 'job_card_id', 'created_by'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'total' => 'decimal:4', 'valid_until' => 'date'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }

    public function expired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->endOfDay()->isPast();
    }

    public function deviceName(): string
    {
        return trim(implode(' ', array_filter([$this->brand, $this->model]))) ?: (string) __('service::field.device_type_is.'.$this->device_type);
    }
}
