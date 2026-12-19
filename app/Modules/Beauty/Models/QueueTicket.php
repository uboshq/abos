<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Engines\Queue\QueueEngine;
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
 * ⓘ অবস্থা বদলায় কেবল [[QueueEngine]]; টিভি-পর্দায় যায় শুধু নম্বর, নাম-ফোন কখনো নয়।
 */
class QueueTicket extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use \App\Core\Concerns\ScopedToUserDealers;
    use ScopedToUserBranch;

    // ⓘ অবস্থা আর ক্রম লাইন ইঞ্জিনের ([[QueueEngine]]) — এখানে কেবল নাম
    public const WAITING = QueueEngine::WAITING;

    public const CALLED = QueueEngine::CALLED;

    public const SERVING = QueueEngine::SERVING;

    public const DONE = QueueEngine::DONE;

    public const LEFT = QueueEngine::LEFT;

    public const OPEN = QueueEngine::OPEN;

    public const PRIORITIES = QueueEngine::PRIORITIES;

    protected $table = 'bw_queue_tickets';

    protected $fillable = [
        'company_id', 'branch_id', 'day', 'number', 'customer_id', 'name', 'phone', 'services', 'professional_id',
        'priority', 'state', 'source', 'eta_min', 'station', 'called_at', 'serving_at', 'done_at', 'left_at', 'left_reason',
        'appointment_id', 'sales_invoice_id', 'created_by', 'service_ids', 'requested',
    ];

    protected function casts(): array
    {
        return [
            'day' => 'date',
            'services' => 'array',
            'service_ids' => 'array',
            'requested' => 'boolean',
            'called_at' => 'datetime',
            'serving_at' => 'datetime',
            'done_at' => 'datetime',
            'left_at' => 'datetime',
        ];
    }

    /** "W-09" — দিনের নম্বর, দুই অঙ্কে */
    public function token(): string
    {
        return QueueEngine::token((int) $this->number);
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
