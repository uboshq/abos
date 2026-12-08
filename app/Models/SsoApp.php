<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ কোম্পানির নিজের Google / Microsoft / অফিসের SSO অ্যাপ — লগইনের নমুনা, পর্দা ২৮ ([[SingleSignOn]])।
 *
 * ⓘ কোম্পানির নিজের রেজিস্ট্রেশন, ABOS-এর নয়: নিজের অ্যাপ মানে সম্মতির পাতায় নিজের নাম, আর অন্য কারও অ্যাকাউন্টের উপর
 * নির্ভর নেই। ⛔ গোপন চাবি এনক্রিপ্ট করা (`encrypted`), পর্দায় আর খাতায় ([[AuditEngine]]) কখনো খোলা নয়।
 *
 * ⛔ কোনো কোম্পানি-স্কোপ নেই ইচ্ছে করে — দরজায় এখনো কোম্পানি বসেনি; প্রতিটা খোঁজা নিজেই `company_id` বলে।
 */
class SsoApp extends Model
{
    use HasPublicId;
    use IsAudited;

    public const GOOGLE = 'google';

    public const MICROSOFT = 'microsoft';

    /** অফিসের নিজের OpenID Connect — Okta, Entra-র নিজের issuer, Google Workspace … */
    public const OIDC = 'oidc';

    public const PROVIDERS = [self::GOOGLE, self::MICROSOFT, self::OIDC];

    protected $table = 'sso_apps';

    protected $fillable = ['company_id', 'provider', 'client_id', 'client_secret', 'tenant', 'issuer', 'domain', 'enabled', 'updated_by'];

    protected $hidden = ['client_secret'];

    protected function casts(): array
    {
        return [
            'client_secret' => 'encrypted',
            'enabled' => 'boolean',
        ];
    }

    /** গোপন চাবিটা খোলা যায় কি না — APP_KEY বদলালে পুরনোটা আর খোলে না, তখন অ্যাপটা নেই ধরা হয় */
    public function secret(): ?string
    {
        try {
            $secret = $this->getAttribute('client_secret');
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            return null;
        }

        return is_string($secret) && $secret !== '' ? $secret : null;
    }
}
