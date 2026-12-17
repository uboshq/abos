<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Contracts\ShowsItselfForSigning;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪৩ — এক কাজ বিনা টাকায় করার অনুরোধ ([[Goodwill]])। অবস্থা: waiting → approved / rejected।
 */
class GoodwillRequest extends Model implements ShowsItselfForSigning
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const WAITING = 'waiting';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $table = 'svc_goodwill_requests';

    protected $fillable = ['company_id', 'job_card_id', 'amount', 'reason', 'status', 'asked_by', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<JobCard, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id')->withoutGlobalScopes();
    }

    public function drillDocumentNo(): string
    {
        return 'GW-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function drillLabel(): string
    {
        return __('service::field.goodwill_paper');
    }

    /** ⭐ সইকারী যা দেখে সই দেবেন — কোন কাজ, কোন যন্ত্র, কত টাকা ছাড়া হচ্ছে, কেন ([[ShowsItselfForSigning]]) */
    public function signingSheet(): array
    {
        $job = $this->job;

        return [
            'facts' => array_values(array_filter([
                ['label' => __('service::field.job_no'), 'value' => (string) ($job?->document_no ?? '')],
                ['label' => __('service::field.customer'), 'value' => trim((string) ($job?->customer_name ?? '').' · '.(string) ($job?->customer_phone ?? ''), ' ·')],
                ['label' => __('service::field.goodwill_reason'), 'value' => (string) $this->reason],
            ], fn (array $f) => $f['value'] !== '')),
            'columns' => [
                ['key' => 'what', 'label' => __('service::field.device')],
                ['key' => 'amount', 'label' => __('service::field.goodwill_amount'), 'numeric' => true],
            ],
            'rows' => [[
                'what' => (string) ($job?->deviceName() ?? ''),
                'amount' => \App\Core\Support\Money::format($this->amount),
            ]],
            'party' => $job?->customer_id ? ['type' => 'customer', 'id' => (int) $job->customer_id] : null,
        ];
    }
}
