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
 * @property int|null $distributor_id
 * @property list<string> $scopes
 * @property string $token_hash
 * @property string $last_four
 * @property string|null $remote_url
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

    public const KINDS = ['api', 'abos'];

    /** কী করতে পারে — পড়া (পণ্য, ডিস্ট্রিবিউটর, দোকান) আর পাঠানো (ধরন ধরে) */
    public const SCOPES = ['read', 'primary', 'secondary', 'delivery', 'return', 'collection'];

    protected $table = 'si_api_keys';

    protected $fillable = ['name', 'kind', 'distributor_id', 'scopes', 'remote_url'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /**
     * নতুন চাবি — লেখাটা কেবল এই ফেরতে।
     *
     * @param  array{name: string, kind?: string, distributor_id?: int|null, scopes: list<string>, remote_url?: string|null}  $data
     * @return array{0: self, 1: string}
     */
    public static function issue(array $data, int $by): array
    {
        $token = self::PREFIX.Str::random(40);

        $key = new self($data);
        $key->forceFill(['token_hash' => hash('sha256', $token), 'last_four' => substr($token, -4), 'created_by' => $by])->save();

        return [$key, $token];
    }

    /** চাবির লেখা থেকে চালু চাবি — কোম্পানির ছাঁকনি ছাড়া (ডাকের আগে কোম্পানি জানা নেই; চাবিই কোম্পানি বলে) */
    public static function findActive(string $token): ?self
    {
        if (! str_starts_with($token, self::PREFIX)) {
            return null;
        }

        return self::acrossAllCompanies()->where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->first();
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
