<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Contracts\Drillable;
use App\Core\Support\DocumentStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ডেবিট ও ক্রেডিট নোট — মাল না নড়িয়ে টাকার সংশোধন (মানচিত্র §৭)।
 *
 * ── ⚠️ ফেরতের কাগজের সাথে সীমানাটা কোথায় ───────────────────────────
 * ফেরত মানে **মাল নড়ে** — স্টক ফিরে আসে, স্তরের দাম হিসাব হয়। ⛔ নোটে
 * মাল নড়ে না, আর সেটাই এর সংজ্ঞা। ⓘ দাম কমানোর কথা হলো, মাল নষ্ট বলে
 * ছাড় দেওয়া হলো, সরবরাহকারী বেশি দাম বসিয়েছে — এই সবগুলোতে গুদামে
 * কিছুই বদলায় না, কেবল টাকার অঙ্কটা বদলায়।
 *
 * ⚠️ এই পার্থক্যটা না থাকলে ফেরতের কাগজ কেটে ভুল শোধরাতে হত, আর তখন
 * স্টক মিথ্যা বলত: গুদামে যে মাল নেই সেটা ফিরে এসেছে বলে দেখাত।
 *
 * @property \Illuminate\Support\Carbon $trx_date
 * @property \Illuminate\Support\Carbon|null $supplier_note_date
 * @property \Illuminate\Support\Carbon|null $confirmed_at
 * @property \Illuminate\Support\Carbon|null $cancelled_at
 */
class Note extends Model implements Drillable
{
    use BelongsToCompany;
    // ⛔ শাখার দেয়াল — হেডারের শাখা আর মানুষের নাগাল (অডিট ⛔৪, ৬ অক্টোবর ২০২৬; [[ScopedToUserBranch]])
    use ScopedToUserBranch;
    use HasPublicId;
    use IsAudited;
    use \App\Core\Concerns\NamesItsPartyInNotices; // ⭐ বিজ্ঞপ্তিতে পক্ষের নাম (গ্রাহক হলে · পয়েন্ট) — মালিক, ১৯ অক্টোবর ২০২৬
    use SoftDeletes;

    /** গ্রাহককে দেওয়া — আমরা যা পাই, কমে */
    public const CREDIT = 'credit';

    /** সরবরাহকারীকে দেওয়া — আমরা যা দেব, কমে */
    public const DEBIT = 'debit';

    /** @var list<string> */
    public const DIRECTIONS = [self::CREDIT, self::DEBIT];

    /*
     * ⭐ তিন ভাগ — মালিকের নকশা v5, ২৩ নভেম্বর ২০২৬: প্রতিটার নিজের মেনু-সারি, তালিকা, ফর্ম আর ছাপা; চাবি একই
     * (`accounts.note.view/manage`)। ⓘ নম্বর আগের মতো: CN ক্রেডিট নোটের, DN দুই ডেবিট নোটেরই — নতুন করে নম্বর নয়।
     */
    /** ক্রেডিট নোট — গ্রাহকের বাকি কমে (মূসক-৬.৭) */
    public const TYPE_CN = 'cn';

    /** গ্রাহকের ডেবিট নোট — গ্রাহকের বাকি বাড়ে (মূসক-৬.৮) */
    public const TYPE_CDN = 'cdn';

    /** সরবরাহকারীর ডেবিট নোট — আমাদের দেনা কমে */
    public const TYPE_DN = 'dn';

    /** @var array<string, string> ভাগ => দিক */
    public const TYPES = [self::TYPE_CN => self::CREDIT, self::TYPE_CDN => self::DEBIT, self::TYPE_DN => self::DEBIT];

    /**
     * ভাগ => যে পক্ষগুলো চলে (প্রথমটা আগে থেকে বাছা)।
     *
     * ⭐ তিন ভাগেই সব পক্ষ — মালিক, ২ ডিসেম্বর ২০২৬: ডেবিট নোটে কেবল সরবরাহকারী আর ব্যক্তি, ক্রেডিট নোটে তার সাথে ডিলার — কম; পরিশোধ
     *   ভাউচারের মতো কোম্পানির সব পক্ষ চাই (প্রিন্সিপাল ও অন্য সরবরাহকারী, পরিবহনকারী-হাম্মালি-সেবাদাতা, কর্মী, ব্যক্তি)।
     *   ⓘ পক্ষের তালিকা ভাউচারের একই উৎস থেকে ([[NoteAccounts::partyOptions()]] → [[PartyRegistry::forPicker()]]), আর কোনো ঘোষিত পক্ষ
     *   এখানে বাদ পড়লে পাহারা লাল ([[ANoteOffersEveryPartyTheVoucherOffersTest]]) — দুই তালিকা আর আলাদা হয় না।
     *
     * @var array<string, list<string>>
     */
    public const TYPE_KINDS = [
        self::TYPE_CN => [self::KIND_CUSTOMER, self::KIND_SUPPLIER, self::KIND_SERVICE_PROVIDER, self::KIND_EMPLOYEE, self::KIND_PERSON],
        // ⓘ ডেবিটের দুই কাগজ: গ্রাহকেরটা নিজের (মূসক-৬.৮, [[TYPE_CDN]]), বাকি সব পক্ষের সরবরাহকারী-পাশের ডেবিট নোট — সেবা নিজেই ধরন দেখে ভাগ বসায়
        self::TYPE_CDN => [self::KIND_CUSTOMER, self::KIND_PERSON],
        self::TYPE_DN => [self::KIND_SUPPLIER, self::KIND_SERVICE_PROVIDER, self::KIND_EMPLOYEE, self::KIND_PERSON],
    ];

    /**
     * কেন নোটটা কাটা হলো।
     *
     * ── ⓘ কেন বাছাই তালিকা, মুক্ত লেখা নয় ──────────────────────────
     * কারণটা পরে গোনা হয়: "কত টাকার মাল নষ্ট হয়ে ছাড় দিতে হলো" প্রশ্নের
     * উত্তর মুক্ত লেখায় কোনোদিন পাওয়া যেত না। ⚠️ তবু নিচে মানুষের নিজের
     * ভাষার ঘরটাও আছে — তালিকা কখনোই সব কারণ ধরতে পারে না।
     *
     * @var list<string>
     */
    public const REASONS = [
        'price_correction',   // দাম ভুল বসেছিল
        'damaged_goods',      // মাল নষ্ট, কিন্তু ফেরত যাচ্ছে না
        'short_delivery',     // গুনতিতে কম, কাগজে পুরো
        'agreed_discount',    // পরে ছাড়ের কথা হলো
        'damage_claim',       // ⭐ কোম্পানির পাস করা ড্যামেজ বিল — ডিলারকে দেওয়া, কোম্পানির কাছে দাবি (৪ অক্টোবর ২০২৬)
        'other',
    ];

    /*
     * ⭐ পক্ষের চার ধরন — মালিক, ৩ অক্টোবর ২০২৬: *"সব পক্ষেই ডেবিট ক্রেডিট হয়, দুই পক্ষেরই লাগে"*।
     * ⓘ খাতার `party_type` তিনটা (গ্রাহক, সরবরাহকারী, ব্যক্তি) — সেবাদাতা সরবরাহকারীরই সারি, কেবল ধরন আলাদা;
     * তাই নোট নিজের ধরনটা আলাদা মনে রাখে ([[NoteAccounts]])।
     */
    public const KIND_CUSTOMER = 'customer';

    public const KIND_SUPPLIER = 'supplier';

    public const KIND_SERVICE_PROVIDER = 'service_provider';

    public const KIND_PERSON = 'person';

    /** ⭐ কর্মী — ২ ডিসেম্বর ২০২৬; খাতার `employee` পক্ষ (অগ্রিম, বেতনের দেনা) */
    public const KIND_EMPLOYEE = 'employee';

    /** ধরন => খাতার `party_type` */
    public const KINDS = [
        self::KIND_CUSTOMER => 'customer',
        self::KIND_SUPPLIER => 'supplier',
        self::KIND_SERVICE_PROVIDER => 'supplier',
        self::KIND_EMPLOYEE => 'employee',
        self::KIND_PERSON => 'person',
    ];

    protected $table = 'acc_notes';

    protected $fillable = [
        'company_id', 'branch_id', 'document_no', 'trx_date', 'direction', 'note_type',
        'supplier_note_no', 'supplier_note_date', 'returned_total',
        'party_type', 'party_id', 'party_kind', 'control_account_id', 'other_account_id',
        'against_type', 'against_id', 'against_no',
        'amount', 'tax_amount', 'total', 'reason', 'narration',
        'status', 'confirmed_by', 'confirmed_at',
        'cancel_reason', 'cancelled_by', 'cancelled_at', 'created_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'trx_date' => 'date',
            'supplier_note_date' => 'date',
            'returned_total' => 'decimal:4',
            'confirmed_at' => 'datetime',

            /* ⚠️ টাকার ঘরে float ঢুকলে ভুলটা নীরব — তাই `decimal:4` */
            'amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'total' => 'decimal:4',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * পক্ষের খাত — ক্রেডিট নোটে Cr, ডেবিট নোটে Dr ([[NoteAccounts]])
     *
     * @return BelongsTo<Account, $this>
     */
    public function controlAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'control_account_id');
    }

    /**
     * অন্য পাশের খাত
     *
     * @return BelongsTo<Account, $this>
     */
    public function otherAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'other_account_id');
    }

    /** ⭐ নোটের সারি — পণ্য / সেবা / খাত (নকশা v5); পুরনো নোটে সারি নেই, একটাই অঙ্ক */
    public function lines(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(NoteLine::class)->orderBy('line_no');
    }

    /** ⓘ ভাগ — ঘর খালি থাকলে (মাইগ্রেশনের আগের সারি) দিক আর পক্ষ থেকে */
    public function type(): string
    {
        if (filled($this->note_type)) {
            return (string) $this->note_type;
        }

        if ($this->direction === self::CREDIT) {
            return self::TYPE_CN;
        }

        return $this->party_type === 'customer' ? self::TYPE_CDN : self::TYPE_DN;
    }

    /** নোটের নিজের মোট আর ফেরতের কাগজের ভাগ মিলে — পক্ষের বাকি যতটা বদলায় */
    public function grandTotal(): string
    {
        return bcadd((string) $this->total, (string) ($this->returned_total ?? '0'), 4);
    }

    public function isDraft(): bool
    {
        return $this->status === DocumentStatus::DRAFT;
    }

    public function isConfirmed(): bool
    {
        return $this->status === DocumentStatus::CONFIRMED;
    }

    public function isCancelled(): bool
    {
        return $this->status === DocumentStatus::CANCELLED;
    }

    public function isCredit(): bool
    {
        return $this->direction === self::CREDIT;
    }

    public function scopeOfDirection(Builder $query, string $direction): Builder
    {
        return $query->where('direction', $direction);
    }

    /**
     * ⭐ একটাই নাম, দুই দিকের জন্য — আর প্রথমে ভুল সিদ্ধান্ত নিয়েছিলাম।
     *
     * ── ⚠️ যা করতে গিয়েছিলাম, আর কেন সেটা চলল না ───────────────────
     * প্রথমে দুইটা আলাদা নাম রেখেছিলাম (`credit_note`, `debit_note`),
     * যুক্তি ছিল "রিপোর্টে যেন দুই দিক না মেশে"। ⛔ কিন্তু মানচিত্রের
     * একটা নাম একটাই ক্লাস দাবি করতে পারে, আর দুই নামে এক ক্লাস বসালে
     * খতিয়ানের ঘর থেকে **লিংকটা কোনোদিন তৈরিই হত না, আর কোনো ত্রুটিও
     * আসত না** ([[Tests\Feature\Architecture\DrillSourcesTest]] ধরেছে)।
     *
     * ⓘ আর আসল কথা: যুক্তিটাই দুর্বল ছিল। দুই দিক এমনিতেই আলাদা — একটা
     * বসে প্রাপ্যে (১১১০), অন্যটা প্রদেয়তে (২১১১)। খাতটাই পার্থক্যটা
     * বলে, নামের দরকার ছিল না।
     */
    public static function drillSourceType(): string
    {
        return 'note';
    }

    /** ⓘ দাখিলা বসানোর সময় এই নামটাই যায় — [[NoteService::confirm()]] */
    public function sourceType(): string
    {
        return self::drillSourceType();
    }

    public function drillDocumentNo(): string
    {
        return $this->document_no;
    }

    public function drillLabel(): string
    {
        return $this->document_no;
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    public function drillRoute(): array
    {
        return ['accounts.note.show', ['note' => $this->id]];
    }
}
