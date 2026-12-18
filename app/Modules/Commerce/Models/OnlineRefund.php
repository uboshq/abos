<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Contracts\ShowsItselfForSigning;
use App\Core\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * অনলাইনে নেওয়া টাকার একটা ফেরত (D3-২, 17 Dec 2026) — [[OnlinePayments::refund()]]।
 *
 * @property string $amount
 * @property string|null $ref
 * @property string $status
 * @property bool $by_gateway
 */
class OnlineRefund extends Model implements ShowsItselfForSigning
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** ⓘ সইয়ের অপেক্ষায় — গেটওয়েকে কিছুই বলা হয়নি */
    public const PENDING = 'pending';

    /** ⓘ সই হয়েছে, গেটওয়ে নিজে পারেনি — বণিক-পোর্টালের নম্বরের অপেক্ষা */
    public const AWAITING_REF = 'awaiting_ref';

    /** ⓘ টাকা-২ (CO রিভিউ ৪) — গেটওয়েকে বলা হচ্ছে; জায়গা ধরা, দ্বিতীয় কেউ একই সারি চালায় না */
    public const SENDING = 'sending';

    public const DONE = 'done';

    public const REJECTED = 'rejected';

    protected $table = 'commerce_refunds';

    protected $fillable = ['company_id', 'online_payment_id', 'amount', 'ref', 'by_gateway', 'reason', 'status', 'approval_id', 'decided_at', 'voucher_id', 'books_note', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'by_gateway' => 'boolean', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<OnlinePayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(OnlinePayment::class, 'online_payment_id');
    }

    /** ⓘ সইয়ের পাতা — কোন অর্ডার, কোন গেটওয়ের কোন টাকা, কত ফেরত, কেন */
    public function signingSheet(): array
    {
        $payment = $this->payment()->with('order.salesOrder')->first();

        return [
            'facts' => array_values(array_filter([
                ['label' => (string) __('commerce::payment.order'), 'value' => (string) ($payment?->order?->salesOrder?->document_no ?? '')],
                ['label' => (string) __('commerce::payment.gateway_label'), 'value' => $payment !== null ? (string) __('commerce::payment.gateway.'.$payment->gateway) : ''],
                ['label' => (string) __('commerce::payment.gateway_ref'), 'value' => (string) ($payment?->gateway_ref ?? '')],
                ['label' => (string) __('commerce::payment.amount'), 'value' => Money::format((string) ($payment?->amount ?? '0'))],
                ['label' => (string) __('commerce::payment.refund_amount'), 'value' => Money::format((string) $this->amount)],
                ['label' => (string) __('commerce::payment.refund_reason'), 'value' => (string) $this->reason],
            ], fn (array $f) => trim($f['value']) !== '')),
            'columns' => [],
            'rows' => [],
        ];
    }

    public function drillDocumentNo(): string
    {
        return 'RF-'.$this->id;
    }

    public function drillLabel(): string
    {
        return (string) __('commerce::payment.refund_doc');
    }
}
