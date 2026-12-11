<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models\Connect;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\SalesIntel\Models\Distributor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * ⭐ বাইরের সফটওয়্যারের চাবি — নমুনা v4-এর পর্দা ১৯–২০ (মালিক, ৫ ডিসেম্বর ২০২৬)।
 *
 * ⛔ চাবির লেখা রাখা হয় না: কেবল SHA-256 ছাপ। বানানোর মুহূর্তে একবারই দেখায় ([[issue()]] ফেরত দেয়), পরে "••••3f2a"।
 * ⓘ `distributor_id` থাকলে চাবিটা কেবল সেই ডিস্ট্রিবিউটরের — অন্যের কোড পাঠালে "নেই"।
 *
 * @property int $id
 * @property int $company_id
 * @property string $public_id
 * @property string $name
 * @property string $kind
 * @property bool $is_test
 * @property int|null $distributor_id
 * @property list<string> $scopes
 * @property string $token_hash
 * @property string $last_four
 * @property string|null $remote_url
 * @property string|null $webhook_url
 * @property string|null $webhook_secret
 * @property string $consent
 * @property string|null $consent_hash
 * @property string|null $consent_name
 * @property string|null $consent_phone
 * @property \Illuminate\Support\Carbon|null $consented_at
 * @property \Illuminate\Support\Carbon|null $withdrawn_at
 * @property \Illuminate\Support\Carbon|null $data_from
 * @property list<int>|null $brand_ids
 * @property int|null $per_day
 * @property list<string>|null $asked_scopes কোম্পানি যা চেয়েছিল, ডিপো কিছু বাদ দিয়ে হ্যাঁ দিলে (ফাঁকা = সবটায় হ্যাঁ)
 * @property array<string, string>|null $file_columns
 * @property string|null $sheet_url
 * @property \Illuminate\Support\Carbon|null $sheet_synced_at
 * @property array<string, mixed>|null $sheet_status
 * @property string|null $mail_name
 * @property list<string>|null $mail_senders
 * @property \Illuminate\Support\Carbon|null $last_used_at
 * @property \Illuminate\Support\Carbon|null $revoked_at
 */
class ApiKey extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** চাবির সামনে — দেখে চেনা যায় কোন সফটওয়্যারের চাবি (GitHub-এর ghp_-এর মতো) */
    public const PREFIX = 'abos_si_';

    /** পরীক্ষার চাবির সামনে — দেখেই বোঝা যায় এটা আসল তথ্য পাঠায় না (Stripe-এর sk_test_-এর মতো); PREFIX দিয়েই শুরু */
    public const TEST_PREFIX = 'abos_si_test_';

    public const KINDS = ['api', 'abos'];

    /** কী করতে পারে — পড়া (পণ্য, ডিস্ট্রিবিউটর, দোকান), পাঠানো (ধরন ধরে) আর ডিপোর মজুদ (পরিকল্পনার গ-৫) */
    public const SCOPES = ['read', 'primary', 'secondary', 'delivery', 'return', 'collection', 'stock'];

    /**
     * ডিপোর সম্মতি (নমুনা v6-এর পর্দা ২৪; মালিক, ৭ ডিসেম্বর ২০২৬) — none = কোম্পানির নিজের সফটওয়্যার, কারো সম্মতি লাগে না;
     * pending = লিংক গেছে, "হ্যাঁ" আসেনি; granted = ডিপোর মালিক "হ্যাঁ" দিয়েছেন; withdrawn = তিনি বন্ধ করেছেন (শেষ — নতুন চাবি লাগে)।
     */
    public const CONSENTS = ['none', 'pending', 'granted', 'withdrawn'];

    /** সম্মতির লিংকের টোকেনের দৈর্ঘ্য — রুটে আকার বাঁধা */
    public const CONSENT_TOKEN_LENGTH = 48;

    protected $table = 'si_api_keys';

    protected $fillable = ['name', 'kind', 'distributor_id', 'scopes', 'remote_url', 'data_from', 'brand_ids', 'per_day', 'sheet_url', 'webhook_url', 'is_test', 'mail_senders'];

    protected $hidden = ['token_hash', 'consent_hash', 'webhook_secret'];

    /** ⓘ ডাটাবেজের মূলের সাথে এক — নইলে সদ্য বানানো চাবিতে `consent` null থাকত আর [[consentAllows()]] মিথ্যা বলত */
    protected $attributes = ['consent' => 'none'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime',
            'consented_at' => 'datetime', 'withdrawn_at' => 'datetime', 'data_from' => 'date', 'brand_ids' => 'array', 'per_day' => 'integer', 'file_columns' => 'array',
            'sheet_synced_at' => 'datetime', 'sheet_status' => 'array', 'webhook_secret' => 'encrypted', 'is_test' => 'boolean', 'mail_senders' => 'array', 'asked_scopes' => 'array'];
    }

    /**
     * নতুন চাবি — লেখাটা কেবল এই ফেরতে।
     *
     * @param  array{name: string, kind?: string, distributor_id?: int|null, scopes: list<string>, remote_url?: string|null, is_test?: bool}  $data
     * @return array{0: self, 1: string}
     */
    public static function issue(array $data, int $by): array
    {
        $token = (! empty($data['is_test']) ? self::TEST_PREFIX : self::PREFIX).Str::random(40);

        $key = new self($data);
        $key->forceFill(['token_hash' => hash('sha256', $token), 'last_four' => substr($token, -4), 'created_by' => $by])->save();

        return [$key, $token];
    }

    /**
     * ⭐ ওয়েবহুকের নতুন সইয়ের চাবি (নমুনা v6-এর পর্দা ২৭) — `whsec_` + ৪০ অক্ষর; encrypted রাখা, ফেরত দেওয়া লেখাটা একবারই দেখায়।
     * ⓘ আবার বানালে আগেরটা মরে যায় — তাদের দিকে নতুনটা বসাতে হয়।
     */
    public function newWebhookSecret(): string
    {
        $secret = 'whsec_'.Str::random(40);
        $this->forceFill(['webhook_secret' => $secret])->save();

        return $secret;
    }

    /**
     * ⭐ ইমেইলে ফাইল (পরিকল্পনার গ-৭) — সংযোগের নিজের ঠিকানার নাম: নামের সহজ অংশ + ৪টা এলোমেলো অক্ষর (madina-7k2q)।
     * ⓘ পুরো সার্ভারে একটাই (ডাটাবেজে unique) — ঠিকানা দেখেই সংযোগ, আর তা থেকে কোম্পানি।
     */
    public function newMailName(): string
    {
        $base = Str::of(Str::ascii($this->name))->lower()->replaceMatches('/[^a-z0-9]+/', '-')->trim('-')->limit(24, '')->trim('-')->value() ?: 'depot';
        do {
            $name = $base.'-'.Str::lower(Str::random(4));
        } while (self::acrossAllCompanies()->where('mail_name', $name)->exists());
        $this->forceFill(['mail_name' => $name])->save();

        return $name;
    }

    /** পুরো ঠিকানা — সার্ভারে ইনবক্স বসানো না থাকলে null (`abos.sales_intel_inbox.address`) */
    public function mailAddress(): ?string
    {
        $pattern = (string) config('abos.sales_intel_inbox.address');

        return $this->mail_name === null || ! str_contains($pattern, '{name}') ? null : str_replace('{name}', $this->mail_name, $pattern);
    }

    /** এই ঠিকানা থেকে পাঠাতে পারে কি না — ছোট-বড় হাতের পার্থক্য ছাড়া, হুবহু মিল */
    public function mayMailFrom(string $sender): bool
    {
        $sender = mb_strtolower(trim($sender));

        return $sender !== '' && in_array($sender, array_map(fn ($s) => mb_strtolower(trim((string) $s)), (array) $this->mail_senders), true);
    }

    /** চাবির লেখা থেকে চালু চাবি — কোম্পানির ছাঁকনি ছাড়া (ডাকের আগে কোম্পানি জানা নেই; চাবিই কোম্পানি বলে) */
    public static function findActive(string $token): ?self
    {
        if (! str_starts_with($token, self::PREFIX)) {
            return null;
        }

        $key = self::acrossAllCompanies()->where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->first();

        return $key instanceof self ? $key : null;
    }

    /** সম্মতির দিক থেকে চাবি চলতে পারে কি না — কোম্পানির নিজের চাবি (none) বা ডিপো "হ্যাঁ" দিয়েছে (granted) */
    public function consentAllows(): bool
    {
        return in_array($this->consent, ['none', 'granted'], true);
    }

    /**
     * ডিপোর মালিকের জন্য নতুন লিংক — টোকেন কেবল এই ফেরতে (চাবির মতোই, ডাটাবেজে ছাপ)। আগের লিংক মরে যায়।
     * ⛔ কেবল অপেক্ষার চাবিতে — "হ্যাঁ" বা বন্ধ হয়ে গেলে নতুন লিংক বানালে প্রমাণের লিংকটা হারাত।
     */
    public function newConsentLink(): string
    {
        abort_unless($this->consent === 'pending', 409);
        $token = Str::random(self::CONSENT_TOKEN_LENGTH);
        $this->forceFill(['consent_hash' => hash('sha256', $token)])->save();

        return $token;
    }

    /** লিংকের টোকেন থেকে চাবি — কোম্পানির ছাঁকনি ছাড়া (খোলেন ডিপোর মালিক, লগইন নেই; চাবিই কোম্পানি বলে) */
    public static function findByConsent(string $token): ?self
    {
        if (strlen($token) !== self::CONSENT_TOKEN_LENGTH) {
            return null;
        }

        $key = self::acrossAllCompanies()->where('consent_hash', hash('sha256', $token))->first();

        return $key instanceof self ? $key : null;
    }

    public function may(string $scope): bool
    {
        return in_array($scope, (array) $this->scopes, true);
    }

    /** @return BelongsTo<Distributor, $this> */
    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    /** @return HasMany<ApiCall, $this> */
    public function calls(): HasMany
    {
        return $this->hasMany(ApiCall::class);
    }
}
