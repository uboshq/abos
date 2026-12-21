<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use App\Modules\MasterData\Models\OpportunityStage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * সুযোগ — একটা সম্ভাব্য বিক্রয়, অঙ্ক আর সম্ভাবনাসহ।
 *
 * ── কেন সম্ভাবনা আলাদা ঘর, ধাপ থেকে নয় ────────────────────────────────
 * ধাপ একটা ডিফল্ট দেয় ("প্রস্তাব" = ৪০%), কিন্তু বিক্রয়কর্মী জানেন এই
 * দোকানটা প্রায় নিশ্চিত। ⓘ ধাপ বদলালে সম্ভাবনা ধাপেরটায় ফেরে; হাতে
 * বদলালে সেটাই থাকে। পাইপলাইনের ওজন-করা অঙ্ক এই ঘর থেকেই গোনা।
 *
 * @property \Illuminate\Support\Carbon|null $expected_close_date
 * @property \Illuminate\Support\Carbon|null $closed_at
 */
class Opportunity extends Model implements \App\Core\Contracts\Drillable
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'sal_opportunities';

    protected $fillable = [
        'company_id', 'document_no', 'title', 'customer_id', 'lead_id',
        'salesperson_user_id', 'stage_id', 'estimated_value', 'probability',
        'expected_close_date', 'competitor', 'remarks', 'lost_reason', 'sales_quotation_id',
        'closed_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'estimated_value' => 'decimal:4',
            'probability' => 'integer',
            'expected_close_date' => 'date',
            'closed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<User, $this> */
    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'salesperson_user_id');
    }

    /** @return BelongsTo<OpportunityStage, $this> */
    public function stage(): BelongsTo
    {
        // ⓘ বন্ধ করা বা মুছে ফেলা ধাপও পুরনো সুযোগে নাম দেখায়
        return $this->belongsTo(OpportunityStage::class, 'stage_id')->withTrashed();
    }

    /** @return HasMany<OpportunityLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(OpportunityLine::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** কার সাথে — গ্রাহক থাকলে গ্রাহক, নাহলে লিডের নাম। */
    public function partyName(): string
    {
        return $this->customer?->name() ?? (string) $this->lead?->name;
    }

    /** অঙ্ক × সম্ভাবনা — পাইপলাইনের ওজন, bcmath-এ। */
    public function weightedValue(): string
    {
        return bcdiv(bcmul((string) $this->estimated_value, (string) $this->probability, 4), '100', 4);
    }

    public function isWon(): bool
    {
        return (bool) $this->stage?->is_won;
    }

    /**
     * ⭐ দেখার দেয়াল — [[Lead::scopeVisibleTo()]]-এর যমজ, একই কারণে।
     */
    /**
     * ⭐ খোলা আর তারিখ পেরোনো — প্রত্যাশিত বন্ধের দিন আজকের আগে, ধাপ জেতা বা হারা নয়
     * (CRM সপ্তম তালিকা ১; হোমের সংখ্যা আর তালিকার ছাঁকনি একই scope)।
     */
    public function scopeOverdue(Builder $query, string $today): Builder
    {
        return $query->whereHas('stage', fn ($q) => $q->where('is_won', false)->where('is_lost', false))
            ->whereNotNull('expected_close_date')
            ->where('expected_close_date', '<', $today);
    }

    /** ⭐ জেতা, আর বন্ধ হয়েছে এই সময়ের মধ্যে (CRM সপ্তম তালিকা ১)। */
    public function scopeWonBetween(Builder $query, \DateTimeInterface $from, \DateTimeInterface $to): Builder
    {
        return $query->whereHas('stage', fn ($q) => $q->where('is_won', true))
            ->whereBetween('closed_at', [$from, $to]);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->can('sales.opportunity.manage')) {
            return $query;
        }

        /* ⭐ দলের সূত্রে দেখা — সুযোগ বা তার গ্রাহকের দলে থাকলে (CRM দ্বিতীয় ফাঁক ১০; [[DealTeams]]) */
        /* ⛔ কলামের সাথে টেবিলের নাম — ধাপের সাথে জোড়া কোয়েরিতে খালি 'id' দুই টেবিলেই আছে (সকালের পাতা, rt21v2: "Column 'id' … is ambiguous") */
        return $query->where(function (Builder $q) use ($user) {
            $q->where($q->getModel()->getTable().'.salesperson_user_id', $user->id);
            app(\App\Core\Contracts\DealTeams::class)->widen($q, $user);
        });
    }

    // ── Drillable — CRM ষষ্ঠ তালিকা ৪৯: নিজস্ব ঘর ([[CustomFieldService]]) আর যেকোনো তালিকা থেকে খোলা ─────────

    public static function drillSourceType(): string
    {
        return 'sales_opportunity';
    }

    public function drillDocumentNo(): string
    {
        return (string) $this->document_no;
    }

    public function drillLabel(): string
    {
        return (string) $this->title;
    }

    public function drillRoute(): array
    {
        return ['sales.opportunity.show', ['opportunity' => $this->id]];
    }
}
