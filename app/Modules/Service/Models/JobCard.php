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
use App\Modules\Service\Events\JobCardStatusChanged;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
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
    use \App\Core\Concerns\ScopedToUserDealers;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;
    use SoftDeletes;

    protected $table = 'svc_job_cards';

    public const DOC_TYPE = 'JOB';

    /** ⭐ S6 ধাপ ৪ — জব কোথা থেকে এল: CRM-এর টিকিট ([[JobCardStatusChanged]]) */
    public const FROM_CRM_TICKET = 'crm.ticket';

    /** ⭐ ১৮ ডিসেম্বর — গ্রাহকের অনলাইন অনুরোধ ([[BookingDesk]]) */
    public const FROM_BOOKING = 'online.booking';

    /** ⭐ ফাঁক ১৫ — প্রতিষ্ঠানের অনেক যন্ত্র একসাথে ([[BatchIntakeController]]); `source_ref` = দলের কোড */
    public const FROM_BATCH = 'batch';

    /** ⭐ ফাঁক ৮৫ — চুক্তির নিয়মিত রক্ষণাবেক্ষণ নিজে খোলা ([[ContractVisits]]); `source_ref` = চুক্তির ভিজিটের id */
    public const FROM_CONTRACT_VISIT = 'contract.visit';

    /** ⭐ ফাঁক ৮৬ — যন্ত্র ছাড়া দেওয়া এস্টিমেট থেকে ([[Estimate]]); `source_ref` = এস্টিমেটের public_id */
    public const FROM_ESTIMATE = 'service.estimate';

    public const SOURCES = [self::FROM_CRM_TICKET, self::FROM_BOOKING, self::FROM_ESTIMATE];

    /** ⭐ ফাঁক ১৫৩ — লেবেলের তালিকা দোকান ঠিক করে (`service.job_labels`, এক লাইনে একটা, ৩০ অক্ষর পর্যন্ত) */
    public static function labelChoices(): array
    {
        $raw = (string) app(\App\Core\Services\SettingsService::class)->get('service.job_labels', "VIP\nCorporate\nDealer");

        return collect(preg_split('/\R/', $raw) ?: [])->map(fn ($l) => mb_substr(trim((string) $l), 0, 30))->filter()->unique()->values()->all();
    }

    /** ⭐ ফাঁক ১৩৭ — গ্রাহক কোথা থেকে চিনলেন (`heard_from`); রিপোর্টে এই ধরেই ভাগ */
    public const HEARD_FROM = ['walk_in', 'returning', 'referral', 'facebook', 'google', 'sign', 'other'];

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
        self::RECEIVED, self::DIAGNOSING, self::AWAITING_CONSENT, self::AWAITING_PARTS, self::IN_REPAIR, self::QC, self::SENT_TO_BRAND, self::READY,
    ];

    // ── যন্ত্র আর জমার তালিকা ──────────────────────────────────────────
    public const DEVICE_TYPES = ['phone', 'tablet', 'laptop', 'watch', 'other'];

    /** ⭐ ফাঁক ২৬০ — খরচে "না"-র কারণ */
    public const DECLINE_CODES = ['price', 'time', 'not_worth', 'buy_new', 'elsewhere', 'other'];

    public const ACCESSORIES = ['charger', 'cable', 'cover', 'sim', 'memory_card', 'box', 'earphone'];

    /** ⓘ বাইরের অবস্থা — শেষ তিনটা থাকলে ওয়ারেন্টি বাতিল (পানি, খোলা, ভাঙা — আন্তর্জাতিক সাধারণ শর্ত) */
    public const CONDITIONS = ['scratches', 'dents', 'cracked_screen', 'cracked_back', 'water_damage', 'opened_before', 'bent'];

    /** ⭐ ফাঁক ১৬২ — দাগ-ফাটলের জায়গা আর চিহ্ন */
    public const ZONES = ['screen', 'back', 'frame', 'camera', 'ports', 'buttons'];

    public const ZONE_MARKS = ['scratch', 'dent', 'crack', 'missing'];

    /**
     * ⭐ ফাঁক ১৬২ — জায়গা → চিহ্ন, কেবল চেনা জায়গা আর চিহ্ন; ফাঁকা জায়গা বাদ।
     *
     * @param  array<mixed>|null  $raw
     * @return array<string, list<string>>|null
     */
    public function zonesText(): string
    {
        return collect((array) ($this->condition_zones ?? []))
            ->map(fn ($marks, $zone) => __('service::field.zone_is.'.$zone).': '.collect((array) $marks)->map(fn ($m) => __('service::field.zone_mark_is.'.$m))->implode(', '))
            ->implode(' · ');
    }

    public static function cleanZones(?array $raw): ?array
    {
        $out = [];
        foreach (self::ZONES as $zone) {
            $marks = array_values(array_intersect(self::ZONE_MARKS, (array) ($raw[$zone] ?? [])));
            if ($marks !== []) {
                $out[$zone] = $marks;
            }
        }

        return $out === [] ? null : $out;
    }

    public const VOIDS_WARRANTY = ['water_damage', 'opened_before', 'cracked_screen', 'cracked_back', 'bent'];

    public const PRE_CHECKS = ['power', 'display', 'touch', 'camera', 'speaker', 'microphone', 'charging', 'network', 'buttons'];

    public const CHECK_RESULTS = ['ok', 'fault', 'untested'];

    /** ⭐ ফাঁক ৪৪ — যন্ত্রের ধরন ধরে পরীক্ষার ঘর (ঘড়িতে ক্যামেরা নেই, ল্যাপটপে টাচ নেই); অচেনা ধরন = সব */
    public const CHECKS_BY_TYPE = [
        'laptop' => ['power', 'display', 'camera', 'speaker', 'microphone', 'charging', 'network', 'buttons'],
        'watch' => ['power', 'display', 'touch', 'charging', 'buttons'],
        'other' => ['power'],
    ];

    /**
     * ⓘ এই যন্ত্রের পরীক্ষার ঘর: সেটিং `service.qc.checks.{ধরন}` (কমা দিয়ে) থাকলে সেটা, নইলে [[CHECKS_BY_TYPE]], নইলে সব।
     *   চেনা নামগুলোই নেওয়া; সব বাদ পড়লে সব ঘর — খালি তালিকায় পরীক্ষা "পাস" হয়ে যেত।
     *
     * @return list<string>
     */
    public function checksFor(): array
    {
        $set = (string) app(\App\Core\Services\SettingsService::class)->get('service.qc.checks.'.$this->device_type, '');
        $list = $set !== '' ? array_map('trim', explode(',', $set)) : (self::CHECKS_BY_TYPE[$this->device_type] ?? self::PRE_CHECKS);
        $list = array_values(array_intersect(self::PRE_CHECKS, $list));

        return $list === [] ? self::PRE_CHECKS : $list;
    }

    /**
     * ⭐ ফাঁক ১১০ — রোগনির্ণয়ের চেকলিস্ট এই যন্ত্রের ধরনে: সেটিং `service.diag.checks.{ধরন}` (প্রতি লাইনে একটা পরীক্ষা) থাকলে সেটা,
     *   নইলে ভাষার ফাইলের ঠিক-করা তালিকা। ২০টা পর্যন্ত, প্রতিটা ৮০ অক্ষর; একই নাম একবার।
     *
     * @return list<string>
     */
    public function diagChecklist(): array
    {
        $type = in_array($this->device_type, self::DEVICE_TYPES, true) ? (string) $this->device_type : 'other';
        $raw = (string) app(\App\Core\Services\SettingsService::class)->get('service.diag.checks.'.$type, '');
        if (trim($raw) === '') {
            $raw = (string) __('service::field.diag_default.'.$type);
        }
        $items = [];
        foreach (preg_split('/\R+/', $raw) ?: [] as $line) {
            $line = mb_substr(trim($line), 0, 80);
            if ($line !== '' && ! in_array($line, $items, true)) {
                $items[] = $line;
            }
        }

        return array_slice($items, 0, 20);
    }

    /** ⭐ ফাঁক ১১২ — অ্যাক্টিভেশন-লক: বন্ধ · চালু (মালিকের অ্যাকাউন্ট ছাড়া খোলা যাবে না) · জানা নেই */
    public const ACTIVATION_LOCKS = ['off', 'on', 'unknown'];

    public const LOCKABLE_TYPES = ['phone', 'tablet', 'watch'];

    /** ⭐ ফাঁক ১২০ — ঝুঁকির মেরামত: বোর্ডের কাজ · পানিতে ভেজা · পর্দা খোলা · ডেটা যেতে পারে · আগে অন্য কোথাও খোলা */
    public const RISKS = ['board_work', 'liquid_damage', 'screen_removal', 'data_loss', 'prior_tamper'];

    /** ⭐ ফাঁক ১১৬ — ডেটা মোছার পদ্ধতি (NIST SP 800-88): কারখানার রিসেট · এনক্রিপশন-চাবি মোছা · পুরো লিখে মোছা · ভেঙে নষ্ট */
    public const WIPE_METHODS = ['factory_reset', 'crypto_erase', 'overwrite', 'destroyed'];

    public const PASSCODE_KINDS = ['pin', 'pattern', 'password'];

    /** ⭐ ফাঁক ৭৪ — আমাদের মেরামতের পরে ফেরত আসার কারণ (কাজের মান · একই যন্ত্রাংশ · নতুন সমস্যা · গ্রাহকের হাতে নষ্ট · প্রথমবার সারেনি) */
    public const COMEBACK_REASONS = ['workmanship', 'same_part', 'new_fault', 'customer_damage', 'not_fixed'];

    /**
     * ⭐ সার্ভিসের ফাঁক ১৪৪ — তৈরি লেখা (RepairShopr-এর "canned responses"): সেটিংয়ে প্রতি লাইনে একটা; ৩০টা পর্যন্ত, প্রতিটা ৩০০ অক্ষর।
     *
     * @return list<string>
     */
    public static function canned(string $kind): array
    {
        $raw = (string) app(\App\Core\Services\SettingsService::class)->get('service.canned.'.$kind, '');

        return array_slice(array_values(array_unique(array_filter(array_map(fn (string $l) => mb_substr(trim($l), 0, 300), preg_split('/\R+/', $raw) ?: [])))), 0, 30);
    }

    /**
     * ⭐ ফাঁক ৮০ — ত্রুটির কোডের তালিকা (সেটিং service.fault_codes: প্রতি লাইনে "কোড নাম", যেমন "SCR ভাঙা পর্দা")।
     *   ⓘ কোড বড় হাতের অক্ষর/সংখ্যা/হাইফেন, ২০ অক্ষর পর্যন্ত; খালি তালিকা = কোড ছাড়াই আগের মতো।
     *
     * @return array<string, string> কোড => নাম
     */
    public static function faultCodes(): array
    {
        $raw = (string) app(\App\Core\Services\SettingsService::class)->get('service.fault_codes', '');
        $codes = [];
        foreach (preg_split('/\R+/', $raw) ?: [] as $line) {
            $parts = preg_split('/\s+/', trim($line), 2) ?: [];
            $code = mb_strtoupper((string) ($parts[0] ?? ''));
            if ($code === '' || preg_match('/^[A-Z0-9-]{1,20}$/', $code) !== 1 || isset($codes[$code])) {
                continue;
            }
            $codes[$code] = mb_substr(trim((string) ($parts[1] ?? '')), 0, 80) ?: $code;
        }

        return array_slice($codes, 0, 100, true);
    }

    /**
     * ⭐ ফাঁক ১৬৫ — ত্রুটির কোড ধরে মেরামতের ধাপ (SOP): সেটিং service.fault_sop, প্রতি লাইনে "কোড: ধাপ | ধাপ | ধাপ"।
     *   ⓘ ১৫টা ধাপ পর্যন্ত, প্রতিটা ১২০ অক্ষর; কোড না থাকলে বা লাইন না থাকলে খালি।
     *
     * @return list<string>
     */
    public function sopSteps(): array
    {
        if ($this->fault_code === null || $this->fault_code === '') {
            return [];
        }
        $raw = (string) app(\App\Core\Services\SettingsService::class)->get('service.fault_sop', '');
        foreach (preg_split('/\R+/', $raw) ?: [] as $line) {
            [$code, $rest] = array_pad(explode(':', $line, 2), 2, '');
            if (mb_strtoupper(trim($code)) === $this->fault_code) {
                return array_slice(array_values(array_filter(array_map(fn (string $s) => mb_substr(trim($s), 0, 120), explode('|', $rest)))), 0, 15);
            }
        }

        return [];
    }

    /** ⭐ ফাঁক ৮০ — পর্দার লেখা: "SCR · ভাঙা পর্দা"; তালিকা থেকে বাদ পড়া পুরনো কোড কেবল কোডেই দেখায় */
    public function faultLabel(): ?string
    {
        if ($this->fault_code === null || $this->fault_code === '') {
            return null;
        }
        $label = self::faultCodes()[$this->fault_code] ?? null;

        return $label === null || $label === $this->fault_code ? $this->fault_code : $this->fault_code.' · '.$label;
    }

    /** ⭐ ফাঁক ৪৩ — ডেটার কথা: ব্যাকআপ নেওয়া / মুছে যেতে পারে মেনে নিলেন / ডেটা নেই (যেমন চার্জার) */
    public const DATA_BACKUP = ['backed_up', 'may_lose', 'no_data'];

    /** ⓘ শেষের ফল — "প্রস্তুত" ধাপে যন্ত্র ফেরতের অপেক্ষায়, কিন্তু কেন: সারানো, সারানো গেল না, নাকি গ্রাহক না বললেন */
    public const REPAIRED = 'repaired';

    public const OUTCOMES = [self::REPAIRED, self::UNREPAIRABLE, self::DECLINED];

    /** ⭐ ফাঁক ১৫১ — কেন সারানো গেল না (মেরামত হয় না এমন যন্ত্রের চিঠি) */
    public const BER_REASONS = ['no_parts', 'cost_over_value', 'board_damage', 'liquid_damage', 'other'];

    /** ⓘ সম্মতি নেওয়ার তিন পথ (পরিকল্পনার অংশ ৩) — SMS লিংক আসবে অবস্থা দেখার লিংকের সাথে (S5) */
    public const CONSENT_VIAS = ['phone', 'in_store', 'sms'];

    /** ⭐ ফাঁক ৬৬ — জমার সময় দেওয়া সীমার ভেতরে নিজে থেকে "হ্যাঁ" (কর্মী এটা বাছতে পারেন না; কেবল [[JobWorkflow::quote()]]) */
    public const PREAPPROVED = 'preapproved';

    /** ⓘ SLA-র ধাপ — কাজের বোর্ডের কলাম, এই ক্রমে */
    public const BOARD = [self::RECEIVED, self::DIAGNOSING, self::AWAITING_CONSENT, self::AWAITING_PARTS, self::IN_REPAIR, self::QC, self::SENT_TO_BRAND, self::READY];

    /** ⓘ ব্র্যান্ডের কাছে দাবি (S4) — খোলা, টাকা পাওয়া গেল, নাকি নাকচ */
    public const CLAIM_STATES = ['open', 'settled', 'rejected'];

    public const BRAND_WARRANTY = 'brand';

    public const SHOP_WARRANTY = 'shop';

    protected $fillable = [
        'company_id', 'branch_id', 'document_no', 'received_at', 'promised_on', 'intake_kind', 'status', 'express',
        'customer_id', 'customer_name', 'customer_phone', 'source', 'source_ref',
        'device_type', 'brand', 'model', 'imei1', 'imei2', 'serial_no', 'color',
        'serial_number_id', 'sold_on', 'warranty_kind', 'warranty_to', 'under_warranty', 'warranty_void',
        'accessories', 'conditions', 'condition_zones', 'pre_checks', 'qc_checks', 'qc_by', 'qc_at', 'condition_note', 'problem',
        'passcode', 'passcode_kind', 'estimate_amount', 'preapproved_limit', 'terms_accepted', 'received_by', 'created_by',
        'technician_id', 'stage_since', 'hold_reason', 'outcome', 'diagnosis', 'diagnosis_fee', 'quote_total', 'quote_version',
        'consent_state', 'consent_version', 'consent_via', 'consent_note', 'consent_at', 'consent_by',
        'consent_signature', 'consent_signer', 'consent_ip', 'consent_hash',
        'work_started_at', 'work_minutes', 'closed_at',
        'rma_case_id', 'courier', 'tracking_no', 'expected_back_on', 'claim_amount', 'claim_state', 'claim_settled_on', 'claim_note', 'claim_received', 'claim_opened_on', 'intake_photo_ids', 'bin', 'claim_voucher_id',
        // ⭐ S4 — বিল আর হাতে দেওয়া
        'sales_invoice_id', 'billed_at', 'delivered_at', 'delivered_by', 'collected_by',
        // ⭐ S5 — মতামত, মনে করানো, পড়ে থাকা
        'csat_score', 'csat_note', 'csat_at', 'reminded_days', 'abandoned_at', 'repair_warranty_to', 'hold_since', 'sms_locale', 'parts_issued_at', 'rework_of_id', 'warranty_reminded_at', 'consent_reminded_at', 'quote_sent_at', 'accessories_returned', 'data_backup', 'pickup_code_hash', 'pickup_checked_by', 'intake_signature', 'intake_signer', 'storage_noticed_at', 'storage_rate', 'followup_sent_at', 'comeback_reason', 'fault_code', 'parts_issue_cost', 'diag_checks', 'activation_lock', 'exchange_product_id', 'exchange_serial', 'exchange_at', 'exchange_by', 'wipe_method', 'wipe_at', 'wipe_by', 'wipe_note', 'risk_kinds', 'storage_free_days', 'csat_followed_at', 'csat_followed_by', 'csat_follow_note', 'handover_signature', 'handover_signer', 'handover_checks', 'parts_released_at', 'merged_into_id', 'seal_no', 'seal_broken', 'battery_in', 'cycles_in', 'battery_out', 'cycles_out', 'commission_payout_id', 'heard_from', 'goodwill_at', 'pickup_slot_at', 'ber_reason', 'ber_value', 'ber_note', 'labels', 'customer_po', 'batch_ref', 'equipment_id', 'decline_code',
        // ⭐ S6 — চুক্তিতে ঢাকা যন্ত্র
        'contract_id',
    ];

    protected $hidden = ['passcode', 'consent_signature', 'pickup_code_hash', 'intake_signature'];

    /** ⭐ S6 ধাপ ৪ — অবস্থা বদলালেই একটা ঘটনা, যে পথেই বদলাক ([[JobCardStatusChanged]]) */
    protected static function booted(): void
    {
        static::updated(function (JobCard $job): void {
            if ($job->wasChanged('status')) {
                JobCardStatusChanged::dispatch($job, $job->getOriginal('status'), (string) $job->status);
                // ⭐ ফাঁক ১৮৯ — মডিউলের শ্রোতাদের জন্য DomainEvent, লেনদেন পাকা হওয়ার পরে (ফিরে গেলে যায় না)
                $moved = \App\Modules\Service\Events\JobStageMoved::from($job, $job->getOriginal('status'), (string) $job->status);
                \Illuminate\Support\Facades\DB::afterCommit(static fn () => event($moved));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'goodwill_at' => 'datetime', // ⭐ ফাঁক ১৪৩
            'pickup_slot_at' => 'datetime', // ⭐ ফাঁক ১৪৫
            'promised_on' => 'date',
            'sold_on' => 'date',
            'warranty_to' => 'date',
            'express' => 'boolean',
            'under_warranty' => 'boolean',
            'warranty_void' => 'boolean',
            'terms_accepted' => 'boolean',
            'accessories' => 'array',
            'conditions' => 'array',
            'condition_zones' => 'array', // ⭐ ফাঁক ১৬২
            'pre_checks' => 'array',
            'qc_checks' => 'array',
            'diag_checks' => 'array', // ⭐ ফাঁক ১১০
            'exchange_at' => 'datetime', // ⭐ ফাঁক ১১৪
            'wipe_at' => 'datetime', // ⭐ ফাঁক ১১৬
            'risk_kinds' => 'array', // ⭐ ফাঁক ১২০
            'qc_at' => 'datetime',
            'sla_alert' => 'integer',
            'passcode' => 'encrypted',
            'estimate_amount' => 'decimal:4',
            'preapproved_limit' => 'decimal:4',
            'diagnosis_fee' => 'decimal:4',
            'quote_total' => 'decimal:4',
            // ⓘ sv24a — টাকার ঘর string-এ ফেরে (MoneyIsNeverAFloat)
            'ber_value' => 'decimal:4',
            'parts_issue_cost' => 'decimal:4',
            'stocked_cost' => 'decimal:4',
            'storage_rate' => 'decimal:4',
            'stage_since' => 'datetime',
            'consent_at' => 'datetime',
            'work_started_at' => 'datetime',
            'closed_at' => 'datetime',
            'expected_back_on' => 'date',
            'claim_settled_on' => 'date',
            'claim_opened_on' => 'date',
            'intake_photo_ids' => 'array',
            'handover_photo_ids' => 'array', // ⭐ ফাঁক ১৯৯
            'ready_resent_at' => 'datetime', // ⭐ ফাঁক ১৯৮
            'labels' => 'array', // ⭐ ফাঁক ১৫৩
            'claim_received' => 'decimal:4',
            'billed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'csat_score' => 'integer',
            'csat_at' => 'datetime',
            'csat_followed_at' => 'datetime', // ⭐ ফাঁক ৯৯
            'reminded_days' => 'integer',
            'abandoned_at' => 'datetime',
            'repair_warranty_to' => 'date',
            'hold_since' => 'datetime',
            'parts_released_at' => 'datetime', // ⭐ ফাঁক ১২৮
            'seal_broken' => 'boolean', // ⭐ ফাঁক ১৩৬
            'held_seconds' => 'integer',
            'special_order_arrived_at' => 'datetime', // ⭐ ফাঁক ৮৩
            'storage_noticed_at' => 'datetime',
            'followup_sent_at' => 'datetime',
            'warranty_reminded_at' => 'datetime',
            'consent_reminded_at' => 'datetime',
            'late_noticed_at' => 'datetime', // ⭐ ফাঁক ১৯৩
            'hold_until' => 'date', // ⭐ ফাঁক ১৯৫
            'quote_sent_at' => 'datetime',
            'accessories_returned' => 'array',
            'handover_checks' => 'array', // ⭐ ফাঁক ১৭০
            'parts_issued_at' => 'datetime',
            'claim_amount' => 'decimal:4',
            'quote_version' => 'integer',
            'consent_version' => 'integer',
            'work_minutes' => 'integer',
        ];
    }

    /** ⛔ পাসকোড অডিটের খাতায় যায় না — দেখা হলে আলাদা কাজ হিসেবে লেখা হয় ([[JobCardController::passcode()]]) */
    public function auditIgnores(): array
    {
        return ['passcode'];
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ২৭ — দেরির কাজ: খোলা, এখনো প্রস্তুত নয়, কথা দেওয়া তারিখ পেরিয়েছে।
     *   ⓘ ড্যাশবোর্ডের সংখ্যা আর তালিকার ছাঁকনি একই নিয়মে ([[ServiceDashboard]], [[JobCardController::index()]])।
     *
     * @param  \Illuminate\Database\Eloquent\Builder<self>  $query
     * @return \Illuminate\Database\Eloquent\Builder<self>
     */
    public function scopeLate(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereIn('status', array_values(array_diff(self::OPEN_STATES, [self::READY])))
            ->whereNotNull('promised_on')->whereDate('promised_on', '<', \Illuminate\Support\Carbon::today());
    }

    /**
     * ⭐ ফাঁক ৩০ (abos-64-এর ধরা, ১৯ ডিসেম্বর) — মেলানোর মতো যন্ত্রের কোড: ৪ অক্ষরের কম, "N/A", "-", "0" আর শুধু শূন্য বাদ।
     *
     * @param  array<int, mixed>  $codes
     * @return list<string>
     */
    public static function matchableCodes(array $codes): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn ($c) => is_string($c) ? trim($c) : '', $codes),
            fn (string $c) => mb_strlen($c) >= 4 && ! in_array(mb_strtoupper($c), ['N/A', 'NA', 'NONE', 'NIL'], true)
                && preg_match('/^[0\-\/\s]+$/', $c) !== 1,
        )));
    }

    /** ⓘ এই কোডগুলোর কোনোটায় এখনো খোলা কাজ (প্রথমটা), নয়তো null */
    public static function openWithCodes(array $codes): ?self
    {
        $codes = self::matchableCodes($codes);
        if ($codes === []) {
            return null;
        }

        return self::query()->whereIn('status', self::OPEN_STATES)
            ->where(fn ($q) => $q->whereIn('imei1', $codes)->orWhereIn('imei2', $codes)->orWhereIn('serial_no', $codes))
            ->orderByDesc('id')->first(['id', 'document_no', 'status']);
    }

    /** ⭐ ফাঁক ৫৪ — গ্রাহকের SMS-এর ভাষা */
    public const SMS_LOCALES = ['bn', 'en'];

    /** ⓘ এই কাজের গ্রাহকের SMS কোন ভাষায় — বাছা না থাকলে null (অ্যাপের ভাষা) */
    public function smsLocale(): ?string
    {
        return in_array($this->sms_locale, self::SMS_LOCALES, true) ? $this->sms_locale : null;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATES, true);
    }

    /** ⓘ টাকা লাগবে কি না — ওয়ারেন্টির দুই ধরনে গ্রাহক দেন না */
    public function isChargeable(): bool
    {
        // ⭐ ফাঁক ১৪৩ — সই হওয়া গুডউইল = বিনা টাকার কাজ ([[Goodwill]])
        return in_array($this->intake_kind, [self::OWN_PAID, self::OUTSIDE], true) && $this->goodwill_at === null;
    }

    /**
     * ⭐ রিভিউ (abos-64) — ওয়ারেন্টির কাজ কি না, কেবল জমার ধরন ধরে। গুডউইল (ফাঁক ১৪৩) "টাকা নেই" মানে, ওয়ারেন্টি নয়:
     *   বদলি যন্ত্র, যন্ত্রাংশ ধরে রাখা আর ওয়ারেন্টির গোনা এটা দেখে, [[isChargeable()]] নয়।
     */
    /**
     * ⭐ ফাঁক ১৯৬ — মানক সময় পেরোনো (Shopmonkey/ServiceTitan-এর "flat-rate hours vs actual"): মজুরির সারির মানক মিনিট (দামের
     *   তালিকা থেকে) যোগ বনাম এখন পর্যন্ত কাজের মিনিট (চলা ঘড়িসহ)। মানক না থাকলে `null` — তুলনা নেই।
     *
     * @return array{std: int, done: int, over: bool}|null
     */
    public function standardTime(): ?array
    {
        $std = (int) QuoteLine::query()->where('job_card_id', $this->id)->where('kind', QuoteLine::LABOUR)->sum('std_minutes');
        if ($std <= 0) {
            return null;
        }
        $done = (int) $this->work_minutes + ($this->work_started_at === null ? 0 : (int) $this->work_started_at->diffInMinutes(now()));

        return ['std' => $std, 'done' => $done, 'over' => $done > $std];
    }

    /**
     * ⭐ ফাঁক ১৯০ — এই যন্ত্রের নতুন কাজের ফর্মের ঘর ([[JobCardController::create()]]-এর `from` যা পড়ে): গ্রাহক, যন্ত্র, আর IMEI বা
     *   ক্রমিক নম্বর থাকলে `code` — ফর্ম নিজেই ওয়ারেন্টি আর আমাদের বিক্রি যাচাই করে। সমস্যা আগের কাজের নয়, খালি।
     *
     * @return array<string, string>
     */
    public function againQuery(): array
    {
        return array_filter([
            'name' => (string) $this->customer_name, 'phone' => (string) $this->customer_phone,
            'device_type' => (string) $this->device_type, 'brand' => (string) $this->brand, 'model' => (string) $this->model,
            'code' => (string) ($this->imei1 ?: $this->serial_no),
        ], fn (string $v) => trim($v) !== '');
    }

    /**
     * ⭐ ফাঁক ১৮৪ — বোর্ডের ধাপপ্রতি কাজের সীমা (Kanban-এর WIP limit): সেটিং `service.board.wip_limits`, প্রতি লাইনে "ধাপ=সংখ্যা"
     *   (যেমন "in_repair=15")। অচেনা ধাপ, শূন্য বা ভুল সংখ্যা বাদ।
     *
     * @return array<string, int>
     */
    public static function wipLimits(): array
    {
        $raw = (string) app(\App\Core\Services\SettingsService::class)->get('service.board.wip_limits', '');
        $limits = [];
        foreach (preg_split('/\R+/', $raw) ?: [] as $line) {
            if (preg_match('/^\s*([a-z_]+)\s*=\s*(\d{1,4})\s*$/', $line, $m) === 1 && in_array($m[1], self::BOARD, true) && (int) $m[2] > 0) {
                $limits[$m[1]] = (int) $m[2];
            }
        }

        return $limits;
    }

    public function isWarrantyLike(): bool
    {
        return ! in_array($this->intake_kind, [self::OWN_PAID, self::OUTSIDE], true);
    }

    /** ⓘ এখনকার প্রস্তাবে গ্রাহকের "হ্যাঁ" আছে কি না — খরচ বাড়লে সংস্করণ বাড়ে, পুরনো সম্মতি আর চলে না */
    public function consented(): bool
    {
        return $this->consent_state === 'approved' && $this->consent_version !== null && $this->consent_version === $this->quote_version;
    }

    /** ⓘ এই ধাপের SLA লক্ষ্য (ঘণ্টা) — সেটিং `service.sla.<ধাপ>`; জরুরি কাজে অর্ধেক; ০ = লক্ষ্য নেই */
    public function slaHours(): int
    {
        $hours = (int) app(\App\Core\Services\SettingsService::class)->get('service.sla.'.$this->status, 0);

        return $hours > 0 && $this->express ? max(1, intdiv($hours, 2)) : $hours;
    }

    public function slaDue(): ?Carbon
    {
        $hours = $this->slaHours();
        // ⭐ ফাঁক ৫৩ — আটকে থাকলে (গ্রাহক/যন্ত্রাংশ/বাইরের কারণ) ঘড়ি থামে; ছাড়লে আটকে থাকার সময়টুকু বাদ যায় ([[JobWorkflow::hold]])
        if ($this->hold_since !== null) {
            return null;
        }
        // ⭐ ফাঁক ৭৩ — চুক্তির কাজে চুক্তির ঘণ্টা: জমায় থাকলে সাড়া দেওয়ার, তারপর প্রস্তুত পর্যন্ত সারানোর (জমা থেকে গোনা)
        $contract = $this->contract_id === null ? null : $this->contract;
        if ($contract !== null && $this->received_at !== null && $this->status !== self::READY) {
            // ⓘ আটকে থাকার মোট সময় চুক্তির ঘড়িতেও যোগ হয় না (abos-64: জমার সময় সরে না, তাই জমানো সেকেন্ড যোগ)
            $start = \App\Modules\Service\Support\OpenHours::addMinutes($this->received_at, intdiv(max(0, (int) ($this->held_seconds ?? 0)), 60)); // ⓘ খোলা সেকেন্ড
            if ($this->status === self::RECEIVED && (int) $contract->sla_respond_hours > 0) {
                return \App\Modules\Service\Support\OpenHours::add($start, (int) $contract->sla_respond_hours); // ⭐ ফাঁক ৯১
            }
            if ((int) $contract->sla_fix_hours > 0) {
                return \App\Modules\Service\Support\OpenHours::add($start, (int) $contract->sla_fix_hours);
            }
        }

        // ⭐ ফাঁক ৯১ — কেবল দোকানের খোলা ঘণ্টায় গোনা (সেটিং না থাকলে ২৪ ঘণ্টা, আগের মতো)
        return $hours > 0 && $this->stage_since !== null ? \App\Modules\Service\Support\OpenHours::add($this->stage_since, $hours) : null;
    }

    public function slaBreached(?Carbon $now = null): bool
    {
        $due = $this->slaDue();

        return $due !== null && $this->isOpen() && ($now ?? Carbon::now())->gt($due);
    }

    public function clockRunning(): bool
    {
        return $this->work_started_at !== null;
    }

    public function hasPasscode(): bool
    {
        return $this->getRawOriginal('passcode') !== null;
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ২৫ (১৯ ডিসেম্বর ২০২৬) — কাজ শেষ হলে (হাতে দেওয়া, বাতিল, পরিত্যক্ত) যন্ত্রের পাসকোড মুছে ফেলা
     *   (তথ্য-সুরক্ষার সাধারণ নিয়ম: যতটুকু দরকার, যতক্ষণ দরকার)। ⛔ আগে চিরকাল থেকে যেত — পুরোনো খাতা ফাঁস হলে সবার ফোনের তালা।
     *   ⓘ অডিটে "পাসকোড মোছা" লেখা থাকে; সংরক্ষণ ডাকনেওয়ালার কাজ (একই লেনদেনে)।
     */
    public function forgetPasscode(): void
    {
        if (! $this->hasPasscode()) {
            return;
        }
        $this->forceFill(['passcode' => null]);
        $this->auditAction('passcode_forgotten');
    }

    /** ⭐ ফাঁক ১১৮ — বেঞ্চের অগ্রগতি (নতুন আগে) */
    public function updates(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(JobUpdate::class)->latest('id');
    }

    /** ⭐ ফাঁক ১১৪ — গ্রাহককে দেওয়া বদলি যন্ত্রের পণ্য */
    public function exchangeProduct(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Modules\Inventory\Models\Product::class, 'exchange_product_id');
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

    /** ⭐ S5 — গ্রাহকের অবস্থা দেখার লিংক (লগইন ছাড়া; public_id অনুমান করা যায় না) */
    public function trackUrl(): string
    {
        return route('service.track.show', ['code' => $this->public_id]);
    }

    /** ⭐ S6 — যে চুক্তিতে যন্ত্রটা ঢাকা ([[ContractService::cover()]]); অন্য শাখার চুক্তিও খাটে */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class)->withoutGlobalScope('user-branch');
    }

    /** ⭐ S6 — লোনারের দেওয়া-ফেরা আর আনা-নেওয়ার যাত্রা */
    public function loanerIssues(): HasMany
    {
        return $this->hasMany(LoanerIssue::class);
    }

    public function openLoaner(): ?LoanerIssue
    {
        return $this->loanerIssues()->whereNull('returned_at')->with('loaner')->first();
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class)->orderBy('scheduled_on');
    }

    /** ⭐ S6 ধাপ ৩ — মাঠের সেবা: গ্রাহকের ঠিকানায় যাওয়া ([[FieldVisit]]) */
    public function fieldVisits(): HasMany
    {
        return $this->hasMany(FieldVisit::class)->orderBy('scheduled_at');
    }

    /** ⭐ S5 — খাতার গ্রাহক (ফোনে মেলানো, [[CustomerMatch]])। */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Customer\Models\Customer::class);
    }

    /** ⭐ ফাঁক ২৪৩ — কোন বসানো যন্ত্রের কাজ */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Service\Models\Equipment::class);
    }

    /** ⭐ ফাঁক ২৪০ — একই দলের বাকি কাজ (এই কাজ বাদে), দেখার শাখা মানে না — দলের সব কাজ একসাথে জমা হয় */
    public function batchMates(): \Illuminate\Support\Collection
    {
        if ($this->batch_ref === null || $this->batch_ref === '') {
            return collect();
        }

        return self::query()->where('batch_ref', $this->batch_ref)->whereKeyNot($this->id)->orderBy('id')->limit(100)
            ->get(['id', 'document_no', 'brand', 'model', 'status']);
    }

    /** ⭐ কাউন্টারের বিল — বিক্রয়ের নিজের কাগজ ([[JobBilling]]) */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Sales\Models\SalesInvoice::class, 'sales_invoice_id');
    }

    /** ⭐ ফাঁক ২০১ — দাবির টাকার রসিদ (খসড়া বা পাকা) */
    public function claimVoucher(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Modules\Accounts\Models\Voucher::class, 'claim_voucher_id');
    }

    public function rma(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Inventory\Models\RmaCase::class, 'rma_case_id');
    }

    /** ⭐ ফাঁক ৭ — আমাদের মেরামতের ওয়ারেন্টিতে ফেরত এলে আগের কাজ (শাখার দেয়াল ছাড়া, কোম্পানির দেয়ালসহ) */
    /**
     * ⭐ সার্ভিসের ফাঁক ৮ (১৮ ডিসেম্বর ২০২৬) — এই যন্ত্র আগে কবে কবে এসেছিল (একই IMEI বা সিরিয়াল), নতুন আগে।
     *   RepairDesk / Zoho FSM-এর "device history": একই সমস্যা বারবার, কে সারিয়েছিলেন, কী বলা হয়েছিল — জমার সময়েই চোখে পড়ে।
     *   ⓘ শাখার দেয়াল থাকে (user-branch scope ছাড়া হয় না): যে শাখা দেখার অধিকার নেই তার কাজ এখানে আসে না।
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public function earlierJobs(int $limit = 10): \Illuminate\Support\Collection
    {
        $codes = array_values(array_unique(array_filter(
            [$this->imei1, $this->imei2, $this->serial_no],
            fn ($c) => is_string($c) && trim($c) !== '',
        )));
        if ($codes === []) {
            return collect();
        }

        return self::query()
            ->whereKeyNot($this->getKey())
            ->where(fn ($q) => $q->whereIn('imei1', $codes)->orWhereIn('imei2', $codes)->orWhereIn('serial_no', $codes))
            ->with(['technician.user', 'lines'])
            ->orderByDesc('received_at')->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ২১ (১৯ ডিসেম্বর ২০২৬) — এই গ্রাহকের অন্য কাজ (খাতার গ্রাহক হলে তাঁর id, নাহলে একই ফোন), নতুন আগে।
     *   ⓘ যন্ত্রের ইতিহাস ([[earlierJobs()]]) যন্ত্র ধরে; এটা মানুষ ধরে — কত বার এলেন, কী কী আনলেন, কোনটা এখনো খোলা।
     *   ⓘ শাখার দেয়াল থাকে (একই গ্রাহক শাখা ধরে আলাদা — মালিকের ১২ ডিসেম্বরের নিয়ম)।
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public function customerJobs(int $limit = 10): \Illuminate\Support\Collection
    {
        // ⛔ abos-64-এর ধরা (১৯ ডিসেম্বর): ফোন খালি হলে orWhere(null) = সব ফোনহীন কাজ; তাই ফোন ধরা কেবল ৬+ অঙ্কে, শোধিত রূপগুলো দিয়ে
        $phones = self::phoneForms((string) $this->customer_phone);
        if ($this->customer_id === null && $phones === []) {
            return collect();
        }

        return self::query()
            ->whereKeyNot($this->getKey())
            ->where('branch_id', $this->branch_id) // ⓘ একই গ্রাহক শাখা ধরে আলাদা
            ->where(function ($q) use ($phones): void {
                if ($this->customer_id !== null) {
                    $q->where('customer_id', $this->customer_id);
                }
                if ($phones !== []) {
                    $q->orWhereIn('customer_phone', $phones);
                }
            })
            ->orderByDesc('received_at')->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    public function reworkOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rework_of_id')->withoutGlobalScope('user-branch');
    }

    /** ⓘ ফাঁক ৯৯ — অখুশি গ্রাহককে কে ফোন করলেন */
    public function csatFollower(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'csat_followed_by');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    /** ⭐ ফাঁক ১০৭ — সহকারী টেকনিশিয়ান */
    /** ⭐ ফাঁক ১১৩ — প্রস্তাবের সংস্করণগুলো */
    public function quoteVersions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(QuoteVersion::class, 'job_card_id');
    }

    /** ⭐ ফাঁক ১১১ — বাইরের মেরামতকারীর কাছে পাঠানো */
    public function sublets(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(JobSublet::class, 'job_card_id');
    }

    public function helpers(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(JobHelper::class, 'job_card_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(QuoteLine::class)->orderBy('line_no');
    }

    public function events(): HasMany
    {
        return $this->hasMany(JobEvent::class)->orderBy('happened_at')->orderBy('id');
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

    /** ⭐ সার্ভিসের ফাঁক ৬৭ — নিজস্ব ঘর যন্ত্রের ধরন ধরে ([[\App\Modules\Service\Services\JobFields]]; ABOS-এর এক ঘরের ইঞ্জিন) */
    public function customFieldEntity(): string
    {
        return \App\Modules\Service\Services\JobFields::entity((string) $this->device_type);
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

    /** ⭐ ফাঁক ১৯ — নেওয়ার কোডের hash (কাজের id মেশানো, যাতে এক কোড অন্য কাজে না খাটে) */
    /**
     * ⓘ একই ফোনের লেখার রূপগুলো (01…, 8801…, +8801…, কাঁচা অঙ্ক); ৬ অঙ্কের কম হলে কিছুই না।
     *
     * @return list<string>
     */
    public static function phoneForms(string $phone): array
    {
        $digits = (string) preg_replace('/\D+/', '', $phone);
        if (strlen($digits) < 6) {
            return [];
        }
        $forms = [$digits, trim($phone)];
        if (preg_match('/^(?:88)?(01\d{9})$/', $digits, $m) === 1) {
            array_push($forms, $m[1], '88'.$m[1], '+88'.$m[1]);
        }

        return array_values(array_unique(array_filter($forms, fn ($f) => $f !== '')));
    }

    /** ⛔ abos-64 (১৯ ডিসেম্বর): ৬ অঙ্কের কোড খালি sha256-এ ব্যাকআপ থেকে মুহূর্তে ভাঙে — অ্যাপের চাবি দিয়ে HMAC */
    public static function pickupHash(int $jobId, string $code): string
    {
        return hash_hmac('sha256', 'svc-pickup:'.$jobId.':'.trim($code), (string) config('app.key'));
    }

    /** ⓘ ভুল কোডের সীমা ([[JobBilling::deliver()]]) */
    public const PICKUP_TRIES = 5;

    public static function pickupTriesKey(int $jobId): string
    {
        return 'svc-pickup-miss:'.$jobId;
    }

    public function pickupCodeMatches(?string $code): bool
    {
        return $this->pickup_code_hash !== null && $code !== null && $code !== ''
            && hash_equals((string) $this->pickup_code_hash, self::pickupHash((int) $this->id, $code));
    }

    /**
     * ⭐ ফাঁক ৪৫ — WhatsApp-এ গ্রাহককে লেখা: wa.me লিংক, এখনকার ধাপ আর অবস্থার পাতা আগেই ভরা; কোনো API নয়, কর্মীর নিজের WhatsApp খোলে।
     *   ⓘ ফোন বাংলাদেশি না হলে null (বোতাম দেখায় না)।
     */
    public function whatsappUrl(?string $company = null): ?string
    {
        $phone = \App\Core\Services\PartyMessages::phone($this->customer_phone);
        if ($phone === null) {
            return null;
        }
        $text = app(\App\Modules\Service\Services\SmsTemplates::class)->render('whatsapp_status', [
            'company' => (string) $company, 'name' => (string) $this->customer_name, 'device' => $this->deviceName(), 'no' => (string) $this->document_no,
            'state' => __('service::field.state_is.'.$this->status, [], $this->smsLocale()), 'link' => route('service.track.show', ['code' => $this->public_id]),
        ], $this->smsLocale());

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
    }
}
