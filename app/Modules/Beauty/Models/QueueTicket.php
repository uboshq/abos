<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ ওয়াক-ইন লাইনের এক টোকেন — W-09 (বিউটি B0 নকশা ১.২; নমুনা পর্দা ট্যাব ২)।
 *
 * অবস্থা: waiting → called → serving → done; পাশের পথ left (চলে গেছেন — রিপোর্টে "হারানো ওয়াক-ইন")।
 * ⓘ অবস্থা বদলায় কেবল [[QueueDesk]]; টিভি-পর্দায় যায় শুধু নম্বর, নাম-ফোন কখনো নয়।
 */
class QueueTicket extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    public const WAITING = 'waiting';

    public const CALLED = 'called';

    public const SERVING = 'serving';

    public const DONE = 'done';

    public const LEFT = 'left';

    /** লাইনে যাঁরা এখনো আছেন — ডাকা হয়েছে কিন্তু চেয়ারে বসেননি, তিনিও */
    public const OPEN = [self::WAITING, self::CALLED];

    /** আগে ডাকার ক্রম — VIP, তারপর বয়স্ক, তারপর সাধারণ */
    public const PRIORITIES = ['vip', 'elder', 'normal'];

    public const SOURCES = ['desk', 'qr', 'web', 'sms'];

    protected $table = 'bw_queue_tickets';

    protected $fillable = [
        'company_id', 'branch_id', 'day', 'number', 'customer_id', 'name', 'phone', 'services', 'professional_id',
        'priority', 'state', 'source', 'eta_min', 'station', 'called_at', 'serving_at', 'done_at', 'left_at', 'left_reason',
        'appointment_id', 'sales_invoice_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'day' => 'date',
            'services' => 'array',
            'called_at' => 'datetime',
            'serving_at' => 'datetime',
            'done_at' => 'datetime',
            'left_at' => 'datetime',
        ];
    }

    /** "W-09" — দিনের নম্বর, দুই অঙ্কে */
    public function token(): string
    {
        return 'W-'.str_pad((string) $this->number, 2, '0', STR_PAD_LEFT);
    }

    /** সেবার নামগুলো এক লাইনে — "কাট + দাড়ি" */
    public function servicesText(): string
    {
        return implode(' + ', array_map(fn ($s) => is_array($s) ? (string) ($s['name'] ?? '') : (string) $s, (array) $this->services));
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }
}
