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

    public const EVENTS = ['customer.created', 'sales_invoice.created', 'product.created',
        // ⭐ ডিজিটাল কমার্স D2-২ (18 Dec 2026) — অনলাইন অর্ডারের ধাপ ([[\App\Modules\Commerce\Services\OnlineOrders]])
        'online_order.placed', 'online_order.paid', 'online_order.ready', 'online_order.handed_over', 'online_order.cancelled',
        // ⭐ D4 (20 Dec 2026) — কুরিয়ারের পার্সেলের ধাপ ([[\App\Modules\Commerce\Services\Shipments::apply()]])
        'online_shipment.picked', 'online_shipment.in_transit', 'online_shipment.hold', 'online_shipment.delivered',
        'online_shipment.partial', 'online_shipment.returned', 'online_shipment.cancelled'];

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
        if ($host === '' || in_array(strtolower($host), ['localhost', 'localhost.localdomain'], true) || str_ends_with(strtolower($host), '.local')) {
            return true;
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return true;
            }
        }

        return false;
    }
}
