<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Contracts\ShowsItselfForSigning;
use App\Core\Support\DateFormat;
use App\Core\Support\Money;
use App\Models\Approval;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\MasterData\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * ⭐ কার্ড বা MFS-এর settlement কাগজ (CST) — মালিকের বিকল্প খ, 13 Dec 2026 ([[CardSettlements]])।
 *
 * ⓘ এক পদ্ধতির কয়েকটা কাউন্টার-রসিদ (clearing-এ বসা), ব্যাংক যেদিন একসাথে পাঠাল: মোট, কাটা ফি, নিট।
 * ⓘ অবস্থা: pending (ব্যাংক-নিয়ন্ত্রকের সইয়ের অপেক্ষায়) → posted (খাতায়: Dr ব্যাংক নিট + Dr ফি / Cr clearing মোট) বা rejected ("না" —
 *   খাতায় কিছু নয়, রসিদগুলো আবার মুক্ত)। ⛔ মোছা যায় না।
 *
 * @property string $gross
 * @property string $fee
 * @property string $net
 * @property Carbon $bank_date
 */
class CardSettlement extends Model implements ShowsItselfForSigning
{
    use ScopedToUserBranch;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const PENDING = 'pending';

    public const POSTED = 'posted';

    public const REJECTED = 'rejected';

    /** ⓘ যে কাগজের রসিদ আর কোনো কাগজে যেতে পারে না */
    public const HOLDS_ITS_RECEIPTS = [self::PENDING, self::POSTED];

    public const DOC_TYPE = 'CST';

    protected $table = 'sal_card_settlements';

    protected $fillable = [
        'company_id', 'branch_id', 'document_no', 'payment_method_id', 'clearing_account_id', 'money_account_id', 'fee_account_id',
        'bank_date', 'bank_reference', 'gross', 'refunds', 'fee', 'net', 'lines_count', 'status', 'approval_id', 'voucher_id',
        'requested_by', 'decided_at', 'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'bank_date' => 'date',
            'gross' => 'decimal:4',
            'refunds' => 'decimal:4',
            'fee' => 'decimal:4',
            'net' => 'decimal:4',
            'lines_count' => 'integer',
            'decided_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (self $row): void {
            throw new \RuntimeException('settlement-এর কাগজ মোছা যায় না — '.$row->document_no.'।');
        });
    }

    public function signingSheet(): array
    {
        $this->loadMissing(['lines.receipt.creator', 'method', 'moneyAccount']);

        return [
            'facts' => array_values(array_filter([
                ['label' => __('sales::card_settlement.doc'), 'value' => (string) $this->document_no],
                ['label' => __('sales::card_settlement.method'), 'value' => (string) ($this->method?->name() ?? '')],
                ['label' => __('sales::card_settlement.lands_in'), 'value' => (string) ($this->moneyAccount?->label() ?? '')],
                ['label' => __('sales::card_settlement.bank_date'), 'value' => $this->bank_date->toDateString()],
                ['label' => __('sales::card_settlement.bank_reference'), 'value' => (string) $this->bank_reference],
                ['label' => __('sales::card_settlement.gross'), 'value' => Money::format((string) $this->gross)],
                ['label' => __('sales::card_settlement.refunds'), 'value' => bccomp((string) $this->refunds, '0', 4) > 0 ? Money::format((string) $this->refunds) : ''],
                ['label' => __('sales::card_settlement.fee'), 'value' => Money::format((string) $this->fee)],
                ['label' => __('sales::card_settlement.net'), 'value' => Money::format((string) $this->net)],
                ['label' => __('sales::card_settlement.asked_by'), 'value' => (string) ($this->requester->name ?? '')],
            ], fn (array $f) => trim($f['value']) !== '')),
            // ⓘ কলাম key-সহ, সারি key ধরে — স্বাক্ষরের পাতা প্রতিটা কলামকে array হিসেবে পড়ে ([[ShowsItselfForSigning]])
            'columns' => [
                ['key' => 'receipt', 'label' => (string) __('sales::card_settlement.col_receipt')],
                ['key' => 'date', 'label' => (string) __('sales::card_settlement.col_date')],
                ['key' => 'reference', 'label' => (string) __('sales::card_settlement.col_reference')],
                ['key' => 'cashier', 'label' => (string) __('sales::card_settlement.col_cashier')],
                ['key' => 'amount', 'label' => (string) __('sales::card_settlement.col_amount'), 'numeric' => true],
            ],
            'rows' => $this->lines->map(fn (CardSettlementLine $l) => [
                'receipt' => $l->receipt->document_no ?? null,
                'date' => DateFormat::format($l->receipt->trx_date ?? null),
                'reference' => $l->reference,
                'cashier' => $l->receipt->creator->name ?? null,
                // ⓘ ফেরত বিয়োগ চিহ্নে — কাগজে চোখেই বোঝা যায় কোনটা কাটা গেছে
                'amount' => Money::format($l->kind === CardSettlementLine::REFUND ? bcmul((string) $l->amount, '-1', 4) : (string) $l->amount),
            ])->values()->all(),
            'totals' => ['amount' => Money::format((string) $this->gross)],
        ];
    }

    // ── স্বাক্ষরের পাতার নাম — পাতা কাগজের নম্বর drillDocumentNo() দিয়েই পড়ে; না থাকলে পাতাটাই ৫০০ (pc1b, 13 Dec 2026; [[Document]]-এর মতো)।
    // ⓘ drillRoute() নেই, কারণ কাগজের নিজের পাতা মালিকের OK-র পরে আসবে — ততদিন স্বাক্ষরের পাতা কাগজের নাম লেখে, লিংক নয়।

    public function drillDocumentNo(): string
    {
        return (string) $this->document_no;
    }

    public function drillLabel(): string
    {
        return (string) __('sales::card_settlement.doc');
    }

    /** @return HasMany<CardSettlementLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(CardSettlementLine::class)->orderBy('id');
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    /** @return BelongsTo<Account, $this> */
    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'money_account_id');
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
