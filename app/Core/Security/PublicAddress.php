<?php

declare(strict_types=1);

namespace App\Core\Security;

/**
 * ⛔ বাইরের ঠিকানা কেবল সাধারণ ইন্টারনেটের — ওয়েবহুকের ঠিকানা দিয়ে কেউ যেন আমাদের সার্ভারকে দিয়ে নিজের ভেতরের নেটওয়ার্ক
 *   (127.0.0.1, 10.x, 192.168.x, 169.254.x — মেঘের মেটাডেটা, ডাটাবেস …) ডাকাতে না পারে (SSRF)।
 *
 * ⓘ দুইবার দেখা: সংরক্ষণের সময় (ফর্মে স্পষ্ট ভুল) আর পাঠানোর ঠিক আগে — মাঝে নামের ঠিকানা বদলে ভেতরে আনা (DNS rebinding) ধরতে।
 * ⓘ ২৩ ডিসেম্বর ২০২৬: SalesIntel থেকে Core-এ — অফিসের SSO (OIDC issuer) একই পাহারায় ([[SingleSignOn::discover()]])।
 * ⓘ কেবল https; ঠিকানায় ব্যবহারকারী/পাসওয়ার্ড নয়; নামের প্রতিটা IP সাধারণ হতে হবে (একটাও ভেতরের হলে না)।
 */
final class PublicAddress
{
    /** @var (callable(string): list<string>)|null পরীক্ষায় নামের IP বদলে দেখা */
    public static $resolver = null;

    public static function ok(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || ($parts['host'] ?? '') === '') {
            return false;
        }

        return self::host((string) $parts['host']);
    }

    /**
     * ⓘ কেবল নাম/IP — ঠিকানা নয় (মেইলের IMAP/SMTP সার্ভার, ২৩ ডিসেম্বর ২০২৬): নামের প্রতিটা IP সাধারণ ইন্টারনেটের হতে হবে।
     */
    public static function host(string $host): bool
    {
        $host = trim(strtolower($host), "[] \t\n\r\0\x0B");
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')) {
            return false;
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : self::resolve($host);

        if ($ips === []) {
            return false;
        }

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            return (self::$resolver)($host);
        }

        $v4 = gethostbynamel($host) ?: [];
        $v6 = array_values(array_filter(array_map(fn (array $r) => $r['ipv6'] ?? null, @dns_get_record($host, DNS_AAAA) ?: [])));

        return array_merge($v4, $v6);
    }
}
