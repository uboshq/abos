<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Contracts\Drillable;
use App\Models\Branch;
use App\Models\User;
use App\Modules\Inventory\Models\SerialNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ⭐ জব কার্ড — মেরামতে জমা নেওয়া একটা যন্ত্র (সার্ভিস ম্যানেজমেন্ট S2)।
 *
 * ⓘ জমার চার ধরন (মালিক, ১২ ডিসেম্বর ২০২৬): নিজের বিক্রি ওয়ারেন্টিতে → নিজেরা সারাই বিনা টাকায় · নিজের বিক্রি ওয়ারেন্টিতে →
 *   ব্র্যান্ডে পাঠাই (RMA) · নিজের বিক্রি ওয়ারেন্টির বাইরে → টাকা নিয়ে · বাইরের যন্ত্র → টাকা নিয়ে। ধরনটা IMEI থেকে
 *   [[WarrantyCheck]] ঠিক করে; মানুষ কেবল "নিজেরা সারাই"/"ব্র্যান্ডে পাঠাই"-এর মধ্যে বাছেন।
 * ⛔ শাখার দেয়াল — [[ScopedToUserBranch]]: অন্য শাখার কার্ড দেখা যায় না।
 */
class JobCard extends Model implements Drillable
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;
    use SoftDeletes;

    protected $table = 'svc_job_cards';

    public const DOC_TYPE = 'JOB';

    // ── জমার ধরন ─────────────────────────────────────────────────────
    public const OWN_REPAIR = 'own_repair';

    public const OWN_RMA = 'own_rma';

    public const OWN_PAID = 'own_paid';

    public const OUTSIDE = 'outside';

    public const KINDS = [self::OWN_REPAIR, self::OWN_RMA, self::OWN_PAID, self::OUTSIDE];

    // ── অবস্থা (পরিকল্পনার অংশ ৪) — S2 কেবল "জমা" লেখে; বাকিগুলো কাজের বোর্ডের সাথে (S3) ─────────
    public const RECEIVED = 'received';

    public const DIAGNOSING = 'diagnosing';

    public const AWAITING_CONSENT = 'awaiting_consent';

    public const AWAITING_PARTS = 'awaiting_parts';

    public const IN_REPAIR = 'in_repair';

    public const QC = 'qc';

    public const READY = 'ready';

    public const DELIVERED = 'delivered';

    public const UNREPAIRABLE = 'unrepairable';

    public const DECLINED = 'declined';

    public const SENT_TO_BRAND = 'sent_to_brand';

    public const CANCELLED = 'cancelled';

    public const STATES = [
        self::RECEIVED, self::DIAGNOSING, self::AWAITING_CONSENT, self::AWAITING_PARTS, self::IN_REPAIR, self::QC,
        self::READY, self::DELIVERED, self::UNREPAIRABLE, self::DECLINED, self::SENT_TO_BRAND, self::CANCELLED,
    ];

    /** ⓘ যেগুলোয় যন্ত্র এখনো দোকানে — শেষ নয় */
    public const OPEN_STATES = [
        self::RECEIVED, self::DIAGNOSING, self::AWAITING_CONSENT, self::AWAITING_PARTS, self::IN_REPAIR, self::QC, self::READY,
    ];

    // ── যন্ত্র আর জমার তালিকা ──────────────────────────────────────────
    public const DEVICE_TYPES = ['phone', 'tablet', 'laptop', 'watch', 'other'];

    public const ACCESSORIES = ['charger', 'cable', 'cover', 'sim', 'memory_card', 'box', 'earphone'];

    /** ⓘ বাইরের অবস্থা — শেষ তিনটা থাকলে ওয়ারেন্টি বাতিল (পানি, খোলা, ভাঙা — আন্তর্জাতিক সাধারণ শর্ত) */
    public const CONDITIONS = ['scratches', 'dents', 'cracked_screen', 'cracked_back', 'water_damage', 'opened_before', 'bent'];

    public const VOIDS_WARRANTY = ['water_damage', 'opened_before', 'cracked_screen', 'cracked_back', 'bent'];

    public const PRE_CHECKS = ['power', 'display', 'touch', 'camera', 'speaker', 'microphone', 'charging', 'network', 'buttons'];

    public const CHECK_RESULTS = ['ok', 'fault', 'untested'];

    public const PASSCODE_KINDS = ['pin', 'pattern', 'password'];

    public const BRAND_WARRANTY = 'brand';

    public const SHOP_WARRANTY = 'shop';

    protected $fillable = [
        'company_id', 'branch_id', 'document_no', 'received_at', 'promised_on', 'intake_kind', 'status', 'express',
        'customer_id', 'customer_name', 'customer_phone',
        'device_type', 'brand', 'model', 'imei1', 'imei2', 'serial_no', 'color',
        'serial_number_id', 'sold_on', 'warranty_kind', 'warranty_to', 'under_warranty', 'warranty_void',
        'accessories', 'conditions', 'pre_checks', 'condition_note', 'problem',
        'passcode', 'passcode_kind', 'estimate_amount', 'terms_accepted', 'received_by', 'created_by',
    ];

    protected $hidden = ['passcode'];

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'promised_on' => 'date',
            'sold_on' => 'date',
            'warranty_to' => 'date',
            'express' => 'boolean',
            'under_warranty' => 'boolean',
            'warranty_void' => 'boolean',
            'terms_accepted' => 'boolean',
            'accessories' => 'array',
            'conditions' => 'array',
            'pre_checks' => 'array',
            'passcode' => 'encrypted',
            'estimate_amount' => 'decimal:4',
        ];
    }

    /** ⛔ পাসকোড অডিটের খাতায় যায় না — দেখা হলে আলাদা কাজ হিসেবে লেখা হয় ([[JobCardController::passcode()]]) */
    public function auditIgnores(): array
    {
        return ['passcode'];
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATES, true);
    }

    /** ⓘ টাকা লাগবে কি না — ওয়ারেন্টির দুই ধরনে গ্রাহক দেন না */
    public function isChargeable(): bool
    {
        return in_array($this->intake_kind, [self::OWN_PAID, self::OUTSIDE], true);
    }

    public function hasPasscode(): bool
    {
        return $this->getRawOriginal('passcode') !== null;
    }

    public function deviceName(): string
    {
        $name = trim($this->brand.' '.$this->model);

        return $name !== '' ? $name : __('service::field.device_type_is.'.$this->device_type);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function piece(): BelongsTo
    {
        return $this->belongsTo(SerialNumber::class, 'serial_number_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    // ── Drillable ───────────────────────────────────────────────────

    public static function drillSourceType(): string
    {
        return 'service_job';
    }

    public function drillDocumentNo(): string
    {
        return (string) $this->document_no;
    }

    public function drillLabel(): string
    {
        return __('service::doc.job').' — '.$this->document_no;
    }

    public function drillRoute(): array
    {
        return ['service.job.show', ['job' => $this->id]];
    }
}
