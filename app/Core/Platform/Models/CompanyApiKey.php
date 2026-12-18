<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * ⭐ কোম্পানির নিজের API চাবি (১৬ ডিসেম্বর ২০২৬) — অধিকার: `read` (গ্রাহক, পণ্য, বিল পড়া), `scim` (ইউজার যোগ-বন্ধ)।
 * ⛔ আসল লেখা একবারই দেখানো হয়; রাখা হয় কেবল sha256।
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string $prefix
 * @property list<string> $scopes
 * @property int $per_minute
 * @property \Illuminate\Support\Carbon|null $last_used_at
 * @property \Illuminate\Support\Carbon|null $revoked_at
 */
class CompanyApiKey extends Model
{
    use \App\Core\Concerns\IsAudited;

    /** ⛔ গোপন চাবি অডিটের খাতায় যায় না */
    public function auditIgnores(): array
    {
        return ['token_hash'];
    }

    // Beauty digital D7 (19 Dec 2026): 'beauty' - the salon booking API (/api/v1/beauty/...)
    public const SCOPES = ['read', 'scim', 'commerce', 'beauty'];

    protected $fillable = ['company_id', 'name', 'prefix', 'token_hash', 'scopes', 'per_minute', 'created_by'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /**
     * @param  list<string>  $scopes
     * @return array{0: self, 1: string} চাবি আর তার আসল লেখা (একবারই)
     */
    public static function issue(int $companyId, string $name, array $scopes, ?int $by): array
    {
        $plain = 'mgo_'.Str::random(40);

        $key = self::query()->create([
            'company_id' => $companyId,
            'name' => $name,
            'prefix' => substr($plain, 0, 10),
            'token_hash' => hash('sha256', $plain),
            'scopes' => array_values(array_intersect(self::SCOPES, $scopes)),
            'created_by' => $by,
        ]);

        return [$key, $plain];
    }

    public static function findActive(string $plain): ?self
    {
        if (! str_starts_with($plain, 'mgo_') || strlen($plain) < 20) {
            return null;
        }

        return self::query()->where('token_hash', hash('sha256', $plain))->whereNull('revoked_at')->first();
    }

    public function can(string $scope): bool
    {
        return in_array($scope, (array) $this->scopes, true);
    }
}
