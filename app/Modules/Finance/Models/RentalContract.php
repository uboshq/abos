<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Contracts\Drillable;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Modules\Accounts\Models\Account;
use App\Modules\Finance\Support\OpensOnlyInReach;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * একটা ভাড়ার চুক্তি — গোডাউন, দোকান, অফিস, মিটার, গাড়ি।
 *
 * ── এখানে কোনো "কত পড়ে আছে" কলাম নেই ────────────────────────────────
 * খুঁজলে পাবেন না, আর সেটা ইচ্ছাকৃত — [[Batch]] আর হাতধারে ঠিক একই
 * সিদ্ধান্ত। জামানতে কত বাকি তা **সমন্বয়ের সারি যোগ করে** বের হয়।
 *
 * ⚠️ কলাম রাখলে সেটা খতিয়ানের দ্বিতীয় কপি হত, আর দুই কপি একদিন আলাদা
 * হয়ই — সাধারণত যেদিন একটা ভাউচার বাতিল হয় আর একটা কপি উল্টে যায়।
 * তখন কোনটা সত্যি তা বলার কোনো উপায় থাকে না।
 *
 * @property \Illuminate\Support\Carbon $starts_on
 * @property \Illuminate\Support\Carbon $ends_on
 * @property \Illuminate\Support\Carbon|null $closed_on
 */
class RentalContract extends Model implements Drillable
{
    use BelongsToCompany;
    use HasFactory;
    use HasPublicId;
    use IsAudited;
    use ListedInViewedBranch;
    // ⭐ শাখার দেয়াল — তালিকায় ছাঁকাই যথেষ্ট ছিল না, সরাসরি ঠিকানায় অন্য শাখার কাগজ খুলত (২২ ডিসেম্বর ২০২৬)
    use ScopedToUserBranch;
    use OpensOnlyInReach;
    use SoftDeletes;

    /** চলছে — মাসের সমন্বয় করা যায়। */
    public const ACTIVE = 'active';

    /**
     * শেষ — মেয়াদ ফুরিয়েছে বা আগেই ছেড়ে দেওয়া হয়েছে।
     *
     * ⓘ "বাতিল" নেই: একটা চুক্তি বাতিল হয় না, **শেষ** হয়। ভুল করে
     * বসানো চুক্তি soft delete হয়, আর সেটা আলাদা ঘটনা।
     */
    public const CLOSED = 'closed';

    /**
     * ⛔ খোলা হয়েছে, কিন্তু জামানতের টাকা যাওয়ার সই এখনো পড়েনি — অডিট গ১, ৪ অক্টোবর ২০২৬।
     *
     * ⓘ চলছে না, তাই মাসের সমন্বয় বা বাড়ানো যায় না; শেষ সই পড়লে চলে, "না" হলে চুক্তিটা ভুল করে
     * বসানো চুক্তির মতোই সরে যায় ([[RentalContractService::dropRefused()]])।
     */
    public const AWAITING = 'awaiting';

    /** @var list<string> */
    public const STATES = [self::ACTIVE, self::CLOSED, self::AWAITING];

    protected $table = 'fin_rental_contracts';

    protected $fillable = [
        'company_id', 'branch_id', 'document_no',
        /*
         * ⭐ পক্ষ আর জিনিস দুইটাই এখন জোড়া লাগে — ২০ সেপ্টেম্বর ২০২৬।
         * ⓘ টাইপ করা নাম দুইটা (`counterparty`, `subject`) রয়ে গেছে:
         * পুরনো চুক্তিগুলোর নাম ওখানেই, আর তালিকায় নেই এমন জিনিসের
         * জন্য ঘরটা এখনো কাজে লাগে।
         */
        'counterparty', 'counterparty_phone', 'party_type', 'party_id',
        'subject', 'subject_type', 'subject_id',
        'account_id', 'expense_account_id',
        'deposit_amount', 'monthly_rent', 'monthly_adjustment', 'advance_months', 'tax_rate', 'rent_day',
        // ⭐ চুক্তিতে বৃদ্ধির কথা থাকলে বছরে কত % — ঐচ্ছিক; নিজে বাড়ায় না, কেবল মনে করায় (মালিক, প্র১, ৬ অক্টোবর ২০২৬)
        'increase_percent',
        'starts_on', 'term_months', 'ends_on',
        'status', 'closed_on', 'note', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'deposit_amount' => 'decimal:4',
            'monthly_rent' => 'decimal:4',
            'monthly_adjustment' => 'decimal:4',
            'tax_rate' => 'decimal:2',
            'increase_percent' => 'decimal:2',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'closed_on' => 'date',
            'term_months' => 'integer',
        ];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<RentalAdjustment, $this> */
    public function adjustments(): HasMany
    {
        return $this->hasMany(RentalAdjustment::class);
    }

    /**
     * ⭐ শর্তের ইতিহাস — কোন মাস থেকে কত ভাড়া ([[RentalTerm]])
     *
     * @return HasMany<RentalTerm, $this>
     */
    public function terms(): HasMany
    {
        return $this->hasMany(RentalTerm::class)->orderBy('effective_from');
    }

    /**
     * ⭐ একটা মাসের ভাড়া — সেই মাসে খাটা শর্ত (সর্বশেষ যেটা মাসটা বা আগে থেকে), না থাকলে চুক্তির এখনকার দর।
     *
     * ⓘ ভাড়ার সময়সূচি ([[RentalReports::SCHEDULE]]) আর বকেয়া ([[RentalDues::overdue()]]) একই নিয়মে পড়ে।
     */
    public function rentFor(Carbon $month): string
    {
        $term = $this->terms()->where('effective_from', '<=', $month->copy()->startOfMonth()->toDateString())
            ->reorder('effective_from', 'desc')->first();

        return (string) ($term?->monthly_rent ?? $this->monthly_rent);
    }

    /** ⭐ একটা মাসের জামানত-সমন্বয় — সেই মাসে খাটা শর্তের দফা ([[rentFor()]]-এর জোড়া); দফা না থাকলে চুক্তির এখনকার অঙ্ক */
    public function adjustmentFor(Carbon $month): string
    {
        $term = $this->terms()->where('effective_from', '<=', $month->copy()->startOfMonth()->toDateString())
            ->reorder('effective_from', 'desc')->first();

        return (string) ($term?->monthly_adjustment ?? $this->monthly_adjustment);
    }

    /**
     * ⭐ পরের বর্ষপূর্তি — শুরুর দিনের মাস-দিন, দিনটা বা পরে; চুক্তির মেয়াদের পরে হলে নেই।
     */
    public function nextAnniversary(?Carbon $today = null): ?Carbon
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $years = max(1, (int) $this->starts_on->diffInYears($today));
        $next = $this->starts_on->copy()->addYearsNoOverflow($years);

        while ($next->lt($today)) {
            $next->addYearNoOverflow();
        }

        return $next->gt($this->ends_on) ? null : $next;
    }

    /**
     * প্রতি মাসে নগদে কত — গোনা হয়, রাখা হয় না।
     *
     * ⚠️ আলাদা কলাম রাখলে কেউ একদিন এমন তিনটা সংখ্যা বসাত যাদের যোগফল
     * ভাড়ার সাথে মেলে না, আর ভাউচারটা ভারসাম্যহীন হয়ে থামত — অথচ ভুলটা
     * ফর্মে, ভাউচারে নয়।
     */
    public function monthlyCash(): string
    {
        return bcsub((string) $this->monthly_rent, (string) $this->monthly_adjustment, 4);
    }

    /**
     * এ পর্যন্ত জামানত থেকে কত কাটা হয়েছে — কেবল যে মাসের ভাউচারে শেষ সই পড়ে খাতায় বসেছে।
     *
     * ⛔ ৬ অক্টোবর ২০২৬ (সমন্বয়কের মারফত): আগে প্রতিটা মাসের সারি গোনা হত। তাই সইয়ের অপেক্ষার মাস টাকা না নড়তেই কাটা
     * দেখাত, আর মাসের ভাউচার পরে বাতিল হলে খাতায় টাকা জামানতে ফিরলেও পাতা চিরদিন কম দেখাত। এখন অগ্রিম সমন্বয়ের
     * রিপোর্টের একই নিয়ম ([[RentalReports::depositMoves()]]), তাই পাতা আর রিপোর্ট একই সংখ্যা বলে।
     * ⓘ ভাউচার ছাড়া পুরনো সারি (সই-ব্যবস্থার আগের) করা ধরা হয়।
     */
    public function adjustedSoFar(): string
    {
        return (string) $this->adjustments()
            ->where(fn ($q) => $q->whereNull('voucher_id')
                ->orWhereHas('voucher', fn ($v) => $v->withoutGlobalScope('user-branch')->where('status', DocumentStatus::CONFIRMED)))
            ->sum('from_deposit');
    }

    /**
     * জামানতে এখন কত পড়ে আছে।
     *
     * ⓘ এটাই চুক্তি শেষে ফেরতযোগ্য টাকা — আর ঠিক এই সংখ্যাটাই মানুষ
     * ভুলে যায়।
     */
    public function depositLeft(): string
    {
        return bcsub((string) $this->deposit_amount, $this->adjustedSoFar(), 4);
    }

    /**
     * জামানতে কত বাছা যায় — পড়ে থাকা থেকে সইয়ের অপেক্ষার মাসগুলোর কাটাও বাদ।
     *
     * ⛔ পাহারার জন্য, দেখানোর জন্য নয়: অপেক্ষার মাস টাকা আটকে রাখে। [[depositLeft()]] দিয়ে মাপলে দুইটা অপেক্ষার মাস একই
     * জামানত দুবার কাটত, আর দুইটাতেই সই পড়লে জামানত শূন্যের নিচে নামত।
     */
    public function depositFree(): string
    {
        $waiting = (string) $this->adjustments()
            // ⛔ শাখা-দেয়াল ছাড়া — ভাউচার বসে চুক্তির শাখায়; হেডারে অন্য শাখা বাছা থাকলে অপেক্ষার কাটা চোখ এড়াত আর একই জামানত দুবার কাটা যেত (১০ অক্টোবর ২০২৬)
            ->whereHas('voucher', fn ($v) => $v->withoutGlobalScope('user-branch')->where('status', DocumentStatus::DRAFT))
            ->sum('from_deposit');

        return bcsub($this->depositLeft(), $waiting, 4);
    }

    /**
     * পুরো মেয়াদ শেষে কত ফেরত আসবে — আজকের নয়, শেষের হিসাব।
     *
     * ⓘ "ক" ধরনে ৯,৬০,০০০; "খ" ধরনে শূন্য। ⚠️ শূন্য হলে টাকাটা আসলে
     * জামানত নয়, **অগ্রিম ভাড়া** — আর তখন খাতটাও আলাদা হওয়া উচিত।
     */
    public function refundableAtEnd(): string
    {
        $whole = bcmul((string) $this->monthly_adjustment, (string) $this->term_months, 4);

        return bcsub((string) $this->deposit_amount, $whole, 4);
    }

    /** মেয়াদ শেষ হতে কত দিন — শেষ হয়ে গেলে ঋণাত্মক। */
    public function daysLeft(?Carbon $on = null): int
    {
        return (int) ($on ?? now())->startOfDay()->diffInDays($this->ends_on, false);
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    /** @param  Builder<RentalContract>  $query */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::ACTIVE);
    }

    /**
     * ⭐ এই জায়গার চুক্তিগুলো — ২০ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ উল্টো দিকের প্রশ্নটার জন্য: গুদামের পাতা খুলে "এটার ভাড়া কত,
     * জামানত কত, চুক্তি কবে শেষ"। ⚠️ এই দিকটাই আসল কারণ — যে ভাড়া কোনো
     * জায়গার সাথে মেলে না, সেটাই ছেড়ে আসা গুদামের ভাড়া দিতে থাকায়।
     *
     * @param  Builder<RentalContract>  $query
     */
    public function scopeForSubject(Builder $query, string $type, int|string $id): Builder
    {
        return $query->where('subject_type', $type)->where('subject_id', $id);
    }

    /**
     * যেগুলো শেষ হয়ে আসছে — ডিফল্টে নব্বই দিন।
     *
     * ⚠️ নব্বই কেন: বাড়িওয়ালাকে নোটিশ দিতে সাধারণত তিন মাস লাগে, আর
     * ⓘ সংখ্যাটা প্যারামিটার, তাই যাঁর চুক্তিতে অন্য শর্ত তিনি অন্য
     * সংখ্যা দিতে পারেন।
     *
     * @param  Builder<RentalContract>  $query
     */
    public function scopeEndingSoon(Builder $query, int $days = 90): Builder
    {
        return $query->active()->where('ends_on', '<=', now()->addDays($days)->toDateString());
    }

    /*
     * ── Drillable — ⭐ কেন খাতাটা নিজেই, তার নড়াচড়া নয় ───────────────
     *
     * ⛔ ১৫ সেপ্টেম্বর ২০২৬ পর্যন্ত কেবল নড়াচড়ার সারিগুলো Drillable ছিল
     * (`rental_contract_movement` ধরনের), খাতাটা নয়।
     *
     * ⚠️ ফল: **কাগজ রাখার জায়গা ছিল না।** [[components/ui/attachments]]
     * `drillSourceType()` ধরে কাগজ খোঁজে, তাই FDR-এর সার্টিফিকেট,
     * ধারের স্ট্যাম্প বা ভাড়ার চুক্তিপত্র কোথাও তোলা যেত না — অথচ
     * ঝগড়া বাধলে ঐ কাগজটাই একমাত্র প্রমাণ।
     *
     * ⓘ কাগজ বসে **চুক্তিতে**, কিস্তিতে নয় — একটা FDR-এ একটাই
     * সার্টিফিকেট, যতবারই টাকা নড়ুক।
     */
    public static function drillSourceType(): string
    {
        return 'rental_contract';
    }

    public function drillDocumentNo(): string
    {
        return $this->document_no ?? (string) $this->id;
    }

    public function drillLabel(): string
    {
        return __('finance::menu.rental').' — '.$this->drillDocumentNo();
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    public function drillRoute(): array
    {
        return ['finance.rental.show', ['contract' => $this->id]];
    }
}
