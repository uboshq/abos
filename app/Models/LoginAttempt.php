<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * একটা ঢোকার চেষ্টা — সফল হোক বা না হোক।
 *
 * ── কেন ব্যর্থগুলোও ─────────────────────────────────────────────────
 * সফল ঢোকা রোজকার ঘটনা। যেটা কেউ দেখে না অথচ দেখা উচিত, সেটা একই নামে
 * পঁচিশটা ব্যর্থ চেষ্টা এক ঘণ্টায় — ওটাই একমাত্র চিহ্ন যে কেউ পাসওয়ার্ড
 * আন্দাজ করছে।
 */
class LoginAttempt extends Model
{
    use HasPublicId;

    protected $table = 'login_history';

    /** একটা চেষ্টা সম্পাদনা হয় না — কেবল ঘটার সময়টা। */
    public const UPDATED_AT = null;

    /** নামটাই চেনা যায়নি — কেউ ব্যবহারকারীর তালিকা আন্দাজ করছে। */
    public const UNKNOWN = 'unknown';

    /** নাম ঠিক, পাসওয়ার্ড ভুল — কেউ পাসওয়ার্ড আন্দাজ করছে। */
    public const WRONG_PASSWORD = 'password';

    /** অ্যাকাউন্ট বন্ধ — সরানো কর্মী এখনো চেষ্টা করছেন। */
    public const INACTIVE = 'inactive';

    /**
     * পাসওয়ার্ড ঠিক, কোড দেওয়া হয়নি।
     *
     * সাধারণত এটা নিরীহ — লগইনের পাতা দুই ধাপে, তাই প্রথম ধাপে কোড
     * থাকেই না। কিন্তু একই নামে বারবার এটা মানে কেউ পাসওয়ার্ডটা
     * পেয়ে গেছেন আর কোডে আটকে আছেন, আর সেটা জানা সবচেয়ে জরুরি।
     */
    public const NEEDS_CODE = 'needs_code';

    /** পাসওয়ার্ড ঠিক, কোড ভুল — উপরেরটার চেয়েও জোরালো চিহ্ন। */
    public const WRONG_CODE = 'wrong_code';

    /**
     * তালা পড়েছিল, তাই চেষ্টাটা যাচাই পর্যন্তই পৌঁছায়নি ([[LoginLock]])।
     *
     * এটা নিজে গোনায় ধরা হয় না — নাহলে তালাবদ্ধ অবস্থায় প্রতিটা চেষ্টা
     * তালাটাকে আরও লম্বা করত, আর একবার আটকে গেলে দিনভর আর খুলত না।
     * তবু খাতায় লেখা থাকে, কারণ তালা পড়ার পরেও চেষ্টা চলতে থাকা মানে
     * ওটা মানুষের ভুল নয়, একটা যন্ত্র।
     */
    public const LOCKED = 'locked';

    /**
     * ⭐ অ্যাপের ভিতরের ওয়েবের চাবি ফেরানো — অচল, পুরনো, দ্বিতীয়বার, অন্য ফোনের ([[WebHandoffController]], ১৩ অক্টোবর ২০২৬)।
     * ⓘ তালায় গোনা হয় না: চাবিটা ২৫৬-বিটের, আন্দাজের প্রশ্ন নেই — আর গুনলে একটা পুরনো লিংক বারবার খুলে মালিকের লগইনেই তালা পড়ত।
     */
    public const HANDOFF_REFUSED = 'handoff_refused';

    /** Signed in rightly, but from outside the company's office network ([[OfficeNetwork]]) - never counts towards the lock. */
    public const OUTSIDE_OFFICE = 'outside_office';

    /**
     * ⭐ Google / Microsoft / অফিসের SSO-র অ্যাকাউন্ট কারও সাথে জোড়া নেই ([[SingleSignOn]], ৮ ডিসেম্বর ২০২৬)।
     * ⓘ পরিচয় (`google:` + subject-এর ছাপ) — ইমেইল নয়, কারণ সেটা কোনো ব্যবহারকারীর নাও হতে পারে। তালায় গোনা হয় না: আন্দাজ
     * করার মতো কিছু নেই, provider নিজেই মানুষটাকে চিনেছে।
     */
    public const SSO_NOT_LINKED = 'sso_not_linked';

    /** ⭐ SSO-র ফেরা প্রমাণিত হয়নি — ভুল state, nonce, issuer, audience, tenant, মেয়াদ বা provider নিজেই ফেরাল */
    public const SSO_REFUSED = 'sso_refused';

    /** ⭐ জোড়া আছে, কিন্তু কোম্পানি উপায়টা বন্ধ করেছে, বা মানুষটা আর এই কোম্পানির নন */
    public const SSO_OFF = 'sso_off';

    /** ⭐ ফোনের অ্যাপ-PIN ভুল ([[AppPin]]) — নিজের গোনা ফোনের সারিতে, ৫ ভুলে ফোনের চাবি বাতিল */
    public const WRONG_PIN = 'wrong_pin';

    /** ⭐ ৫ বার ভুল PIN — ফোনের চাবি বাতিল, আবার পাসওয়ার্ড লাগবে (নমুনা, পর্দা ২৩) */
    public const PIN_LOCKED = 'pin_locked';

    /**
     * ⭐ আমন্ত্রণের লিংক আর চলে না — মেয়াদ শেষ, আগেই ব্যবহার, বাতিল, বা মানুষটি বন্ধ ([[InviteLinks]], ৯ ডিসেম্বর ২০২৬)।
     * ⓘ নাম `invite:` + চাবির ছাপের ১২ অক্ষর — চাবি নিজে কখনো খাতায় নয়। তালায় গোনা হয় না: চাবি ২৫৬-বিটের।
     */
    public const INVITE_DEAD = 'invite_dead';

    protected $fillable = [
        'company_id', 'user_id', 'identifier', 'succeeded',
        'reason', 'ip_address', 'user_agent',
        // ⭐ কোথা থেকে — ব্রাউজার লোকেশন দিলে (মালিক, ১ অক্টোবর ২০২৬; [[LoginPlace]])
        'latitude', 'longitude', 'accuracy_m', 'place',
    ];

    protected function casts(): array
    {
        return [
            'succeeded' => 'boolean',
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'accuracy_m' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * কে চেষ্টা করেছিল — চেনা গেলে নাম, নাহলে যা টাইপ করা হয়েছিল।
     *
     * অচেনা নামটাই দেখানো হয়, কারণ সেটাই একমাত্র সূত্র: কেউ `admin`
     * বা `owner` লিখে চেষ্টা করছে কি না, ওই লেখাটা দেখেই বোঝা যায়।
     */
    public function who(): string
    {
        return $this->user->name ?? $this->identifier;
    }

    public function scopeFailed(Builder $query): Builder
    {
        return $query->where('succeeded', false);
    }

    public function scopeLatestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('created_at')->orderByDesc('id');
    }
}
