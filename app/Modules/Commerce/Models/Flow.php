<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ D6 Flow (29 Dec 2026) — একটা স্বয়ংক্রিয় নিয়ম ([[Flows]])।
 *
 * @property list<array{field: string, op: string, value: string}> $conditions
 * @property list<array{type: string, to?: string, text?: string}> $actions
 */
class Flow extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** ⓘ যে ঘটনায় চলে — অর্ডার আর পার্সেলের নিজের খবর ([[Webhooks::tell()]]) */
    public const TRIGGERS = ['order.placed', 'order.paid', 'order.ready', 'order.handed_over', 'order.cancelled',
        'shipment.delivered', 'shipment.returned', 'shipment.hold'];

    /** ⓘ শর্তের ঘর আর কোন তুলনা চলে */
    public const FIELDS = [
        'total' => ['gte', 'lte'],
        'risk_score' => ['gte', 'lte'],
        'pay_mode' => ['in'],
        'source' => ['in'],
        'fulfilment' => ['in'],
        'area' => ['in'],
        'first_order' => ['eq'],
    ];

    public const ACTIONS = ['sms_buyer', 'sms_staff', 'email_staff', 'tag'];

    public const MAX_CONDITIONS = 6;

    public const MAX_ACTIONS = 4;

    protected $table = 'commerce_flows';

    protected $fillable = ['company_id', 'storefront_id', 'name', 'trigger', 'conditions', 'actions', 'is_active', 'runs', 'last_run_at', 'created_by'];

    protected function casts(): array
    {
        return ['conditions' => 'array', 'actions' => 'array', 'is_active' => 'boolean', 'runs' => 'integer', 'last_run_at' => 'datetime'];
    }

    /** ⓘ গোনা আর শেষ চলার সময় যন্ত্রের হিসাব — অডিটে নয় */
    public function auditIgnores(): array
    {
        return ['runs', 'last_run_at'];
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }
}
