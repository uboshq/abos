<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ কোম্পানির webhook (১৬ ডিসেম্বর ২০২৬) — ঘটনা ঘটলে HTTPS-এ POST, `X-Managio-Signature: sha256=<HMAC>`।
 * ⓘ পরপর ১০ বার ব্যর্থ হলে নিজে থেকে বন্ধ (কোম্পানি আবার চালু করে)।
 *
 * @property int $id
 * @property int $company_id
 * @property string $url
 * @property string $secret
 * @property list<string> $events
 * @property bool $is_active
 * @property int $fails
 * @property int|null $last_status
 * @property \Illuminate\Support\Carbon|null $last_sent_at
 */
class CompanyWebhook extends Model
{
    use \App\Core\Concerns\IsAudited;

    /** ⛔ গোপন চাবি অডিটের খাতায় যায় না */
    public function auditIgnores(): array
    {
        return ['secret'];
    }

    public const EVENTS = ['customer.created', 'sales_invoice.created', 'product.created', 'lead.created', 'ticket.created', 'deal.won', 'conversation.started',
        // ⭐ ডিজিটাল কমার্স D2-২ (18 Dec 2026) — অনলাইন অর্ডারের ধাপ ([[\App\Modules\Commerce\Services\OnlineOrders]])
        'online_order.placed', 'online_order.paid', 'online_order.ready', 'online_order.handed_over', 'online_order.cancelled',
        // ⭐ D4 (20 Dec 2026) — কুরিয়ারের পার্সেলের ধাপ ([[\App\Modules\Commerce\Services\Shipments::apply()]])
        'online_shipment.picked', 'online_shipment.in_transit', 'online_shipment.hold', 'online_shipment.delivered',
        'online_shipment.partial', 'online_shipment.returned', 'online_shipment.cancelled',
        // Beauty digital D7 (19 Dec 2026) - a salon booking's steps and a web order paid ([[\App\Modules\Beauty\Services\Digital\BeautyWebhooks]])
        'beauty.booking.created', 'beauty.booking.confirmed', 'beauty.booking.cancelled', 'beauty.booking.rescheduled',
        'beauty.booking.no_show', 'beauty.booking.arrived', 'beauty.web_order.paid'];

    public const GIVE_UP_AFTER = 10;

    protected $fillable = ['company_id', 'url', 'secret', 'events', 'is_active', 'fails', 'last_status', 'last_sent_at', 'created_by'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'events' => 'array', 'is_active' => 'boolean', 'last_sent_at' => 'datetime'];
    }

    /** ⛔ ভিতরের ঠিকানা (SSRF) — যোগ করার সময় আর প্রতিবার পাঠানোর আগে */
    public static function isPrivateHost(string $host): bool
    {
        if (self::namesThisMachine($host)) {
            return true;
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::addressesOf($host);

        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                return true;
            }
        }

        return false;
    }

    /**
     * ⭐ পাঠানোর মুহূর্তের ঠিকানা — গ্যাপ ২২ (CO, ১৯ ডিসেম্বর ২০২৬: "শুধু https, private বা loopback নয়, DNS মেলানোর পরেও আবার দেখবেন")।
     *
     * ⛔ আগে নাম একবার মিলিয়ে দেখা হত, তারপর HTTP নিজে আবার মেলাত — মাঝে DNS বদলে (rebinding) ভেতরের ঠিকানায় চিঠি যেতে পারত।
     *    এখন নাম একবারই মেলে: A আর AAAA দুটোই, **সবগুলো** সাধারণ (public) হতে হবে, তারপর ঐ IP-তেই বাঁধা হয় ([[SendCompanyWebhook]]
     *    CURLOPT_RESOLVE দিয়ে), যাতে HTTP আর নিজে মেলায় না। নাম না মিললে পাঠানো নয়। https ছাড়া নয় (পুরনো সারিতেও)।
     *
     * @return array{host: string, port: int, ip: string}|null
     */
    public static function pinnedAddress(string $url): ?array
    {
        $address = self::resolveAddress($url);

        return is_array($address) ? $address : null;
    }

    /** নাম এই মুহূর্তে মেলেনি — সাময়িক; পাঠানো পরে আবার চেষ্টা করে */
    public const UNRESOLVED = 'unresolved';

    /** http, ব্যক্তিগত/ভেতরের ঠিকানা, বা ঠিকানায় লগইন — স্থায়ী মানা */
    public const REFUSED = 'refused';

    /**
     * ঠিকানা মেলানো — মিললে বাঁধার তথ্য, নইলে কেন নয় ([[UNRESOLVED]] সাময়িক, [[REFUSED]] স্থায়ী)।
     *
     * @return array{host: string, port: int, ip: string}|string
     */
    public static function resolveAddress(string $url): array|string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || ! isset($parts['host']) || isset($parts['user'])) {
            return self::REFUSED;
        }

        $host = strtolower(trim((string) $parts['host'], '[]'));
        $port = (int) ($parts['port'] ?? 443);

        if (self::namesThisMachine($host)) {
            return self::REFUSED;
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::addressesOf($host);

        if ($ips === []) {
            return self::UNRESOLVED;
        }

        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                return self::REFUSED;
            }
        }

        return ['host' => $host, 'port' => $port, 'ip' => $ips[0]];
    }

    private static function namesThisMachine(string $host): bool
    {
        $host = strtolower($host);

        return $host === '' || in_array($host, ['localhost', 'localhost.localdomain'], true)
            || str_ends_with($host, '.local') || str_ends_with($host, '.localhost') || str_ends_with($host, '.internal');
    }

    /** @return list<string> A আর AAAA দুটোই */
    private static function addressesOf(string $host): array
    {
        $ips = gethostbynamel($host) ?: [];

        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $row) {
            if (isset($row['ipv6']) && is_string($row['ipv6'])) {
                $ips[] = $row['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * ⓘ PHP-র private/reserved ছাঁকনির বাইরেও: 100.64/10 (CGNAT — Tailscale-এর ঠিকানা এখানেই, আমাদের নিজের যন্ত্রগুলো),
     *    আর IPv4-mapped IPv6 (::ffff:127.0.0.1) ভেঙে ভেতরের IPv4 দেখা।
     */
    private static function isPublicIp(string $ip): bool
    {
        if (str_starts_with(strtolower($ip), '::ffff:') && filter_var(substr($ip, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ip = substr($ip, 7);
        }

        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);

            return ! ($long >= ip2long('100.64.0.0') && $long <= ip2long('100.127.255.255'));
        }

        return true;
    }
}
