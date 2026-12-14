<?php

declare(strict_types=1);

namespace App\Modules\MasterData\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasActiveState;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\IsMasterRecord;
use App\Core\Contracts\Drillable;
use App\Core\Contracts\MasterRecord;
use App\Core\Support\BanglaQr;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * কাউন্টারে টাকা নেওয়ার উপায় — "নগদ", "বিকাশ", "কার্ড"।
 *
 * ── কেন এটা একটা মাস্টার, enum নয় ───────────────────────────────────
 * প্রতিটা কোম্পানির তালিকা আলাদা: কারও বিকাশ আছে নগদ নেই, কারও দুইটা
 * কার্ড মেশিন দুই ব্যাংকের। কোডে লিখলে নতুন একটা উপায় যোগ করতে
 * ডেভেলপার লাগত, অথচ এটা সেটিংসের কাজ।
 *
 * ── প্রতিটা সারি একটা খাত বলে ────────────────────────────────────────
 * এটাই কাজটার কেন্দ্র। "বিকাশ" সারিটা বলে দেয় টাকাটা কোন খাতে বসবে,
 * তাই POS-কে আর অনুমান করতে হয় না। আগে সে কেবল নগদের খাত চিনত, আর
 * বিকাশে নেওয়া টাকাও "নগদ" হয়ে বসত — দিনশেষে ড্রয়ারে কম, খাতায় বেশি।
 */
class PaymentMethod extends Model implements Drillable, MasterRecord
{
    use BelongsToCompany;
    use HasActiveState;
    use HasFactory;
    use HasPublicId;
    use IsAudited;
    use IsMasterRecord;
    use SoftDeletes;

    protected $table = 'mdm_payment_methods';

    /**
     * টাকা কীভাবে এল — চার ধরন, Accounts-এর instrument taxonomy ও
     * StandardChart-এর তিন মায়ের সাথেই এক শব্দভাণ্ডার (নগদ ১১০১ · ব্যাংক
     * ১১০২ · MFS ১১০৫; চেক ব্যাংকেই বসে, তাই খাত নয়, কোড থেকে চেনা)।
     *
     * পর্দা এই ধরন দেখেই "যে খাতে জমা" তালিকা ছাঁকে: নগদে নগদের খাত,
     * ব্যাংকে ব্যাংক হিসাব, MFS-এ মোবাইল মানি। সারি নয় — এটা সত্যিই বদ্ধ
     * তালিকা, কারণ প্রতিটা ধরন হিসাবের একটা মায়ের সাথে বাঁধা; নতুন একটা
     * ধরন মানে একটা নতুন মা, যা কোম্পানির সেটিংসের কাজ নয়।
     *
     * @var list<string>
     */
    public const KINDS = ['cash', 'bank', 'mfs', 'cheque', 'card'];

    /**
     * ⭐ যে ধরনের টাকা কাউন্টারে নেওয়ার মুহূর্তে হাতে আসে না — ব্যাংক বা MFS পরে settlement-এ পাঠায় (মালিকের বিকল্প খ,
     * 13 Dec 2026, [[CardClearing]])। ⓘ এদের রসিদ বসে পদ্ধতির নিজের clearing খাতে (১১০৬-এর সন্তান), আর settlement মিলিয়ে
     * ব্যাংক-নিয়ন্ত্রকের সইয়ে তবেই খাতে (পদ্ধতির `account_id`)। ⓘ `card` = ব্যাংকের কার্ড মেশিন; খাত ব্যাংকের।
     *
     * @var list<string>
     */
    public const SETTLES_LATER = ['card', 'mfs'];

    protected $fillable = [
        'company_id', 'code', 'name_en', 'name_bn', 'kind',
        'account_id', 'needs_reference', 'fee_percent', 'bangla_qr',
        'is_active', 'created_by',
    ];

    /**
     * ⛔ ব্যাংকের বাংলা QR রাখার দিনই যাচাই — যে পথেই সারিটা রাখা হোক (তালিকার পর্দা, seed, API)।
     *
     * ⓘ ভুল টোকা একটা অক্ষর মানে গ্রাহকের টাকা অন্য হিসাবে, বা অ্যাপ QR-টা পড়তেই পারে না — দুটোই ধরা পড়ত কাউন্টারে, গ্রাহক
     *   দাঁড়িয়ে থাকা অবস্থায়। তাই CRC, টাকা (053=050) আর দেশ (58=BD) এখানেই মেলে; ফাঁকা মানে "QR নেই"।
     */
    protected static function booted(): void
    {
        static::saving(function (self $method): void {
            $qr = trim((string) $method->bangla_qr);
            $method->bangla_qr = $qr === '' ? null : $qr;

            if ($method->bangla_qr === null) {
                return;
            }

            try {
                BanglaQr::assertTakaQr($method->bangla_qr);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages([
                    'bangla_qr' => __('master_data::validation.'.str_replace('.', '_', $e->getMessage())),
                ]);
            }
        });
    }

    /**
     * এই বিলের বাংলা QR — ব্যাংকের স্থির QR-এ অঙ্ক আর বিল নম্বর বসিয়ে ([[BanglaQr::forBill()]])।
     *
     * @throws InvalidArgumentException `bangla_qr.none` যখন পদ্ধতিতে QR রাখা নেই; বাকিগুলো [[BanglaQr]]-এর
     */
    public function billQr(string $amount, string $billNo): string
    {
        if ($this->bangla_qr === null || $this->bangla_qr === '') {
            throw new InvalidArgumentException('bangla_qr.none');
        }

        return BanglaQr::forBill($this->bangla_qr, $amount, $billNo);
    }

    protected function casts(): array
    {
        return [
            'needs_reference' => 'boolean',
            'fee_percent' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * টাকাটা ড্রয়ারে যায়, নাকি অন্য কোথাও।
     *
     * নগদ হলে দিনশেষের গণনায় ওই টাকাটা থাকার কথা; বিকাশ বা কার্ড হলে
     * নয়। কাউন্টারের গণনা মেলানোর সময় এই তফাতটাই সব — এটা না জানলে
     * ব্যবস্থা এমন টাকার ঘাটতি দেখাত যেটা কোনোদিন ড্রয়ারেই আসেনি।
     */
    public function isCash(): bool
    {
        // ⛔ কেবল নগদ — বিকাশ (MFS) বা ব্যাংক ড্রয়ারে আসে না
        return $this->account?->isCash() ?? false;
    }

    /**
     * ⭐ নগদ-ধরনের উপায় — খাত নগদ, **অথবা** খাত বসানো নেই কিন্তু ধরন `cash`। কাউন্টারের বোতামের সারিতে "নগদ" একবারই থাকে,
     *   তাই এমন উপায় সেখানে বাদ (POS gate round 2, ১০ ডিসেম্বর ২০২৬: ডেমোর CASH উপায়ে খাত নেই, তাই [[isCash()]] false আর
     *   "নগদ" দুবার)। ⓘ [[isCash()]] বদলাইনি — ড্রয়ারের গোনা খাত দেখেই চলে, খাতহীন উপায়ের টাকা কোথায় যায় তা খাতাই বলে।
     */
    public function isCashKind(): bool
    {
        return $this->isCash() || ($this->account === null && $this->kind === 'cash');
    }

    // ── Drillable — নিয়ম ১ ────────────────────────────────────────────

    public static function drillSourceType(): string
    {
        return 'payment_method';
    }

    public function drillDocumentNo(): string
    {
        return $this->code;
    }

    public function drillLabel(): string
    {
        return $this->name();
    }

    public function drillRoute(): array
    {
        return ['master_data.list.index', ['kind' => 'payment-methods']];
    }
}
