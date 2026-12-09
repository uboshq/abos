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

    /**
     * ⭐ অফিসের SSO কোন ভাষায় — OpenID Connect (আগের মতো) বা SAML 2.0 (সমন্বয়কের আদেশ, ৯ ডিসেম্বর ২০২৬; [[SamlSignOn]])।
     * ⓘ বোতাম, ঘর আর জোড়া একই ([[OIDC]]) — কেবল IdP-র সাথে কথা বলার পথ আলাদা। Google আর Microsoft সবসময় OpenID Connect।
     */
    public const PROTOCOL_OIDC = 'oidc';

    public const PROTOCOL_SAML = 'saml';

    protected $table = 'sso_apps';

    protected $fillable = ['company_id', 'provider', 'client_id', 'client_secret', 'tenant', 'issuer', 'domain', 'enabled', 'updated_by',
        'protocol', 'saml_sso_url', 'saml_cert', 'saml_email_attr'];

    protected $hidden = ['client_secret'];

    protected function casts(): array
    {
        return [
            'client_secret' => 'encrypted',
            'enabled' => 'boolean',
        ];
    }

    /** অফিসের SSO SAML-এ কথা বলে কি না — কেবল অফিসের ঘরে; Google আর Microsoft কখনো নয় */
    public function speaksSaml(): bool
    {
        return $this->provider === self::OIDC && $this->protocol === self::PROTOCOL_SAML;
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
