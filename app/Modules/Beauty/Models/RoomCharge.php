<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ রুমে যাওয়া একটা বিউটি বিল (পরিকল্পনার সারি 95; [[\App\Modules\Beauty\Pms\RoomCharges]])।
 *
 * অবস্থা: held (বিল এখনো নিশ্চিত নয়) → retrying (পাঠানো যায়নি, আবার চেষ্টা) → sent (PMS নিয়েছে, মেলানো বাকি) → accepted (PMS-এর
 * ফোলিওতে বসেছে) বা failed (PMS ফিরিয়েছে, বা চেষ্টা শেষ — হাতে দেখতে হবে)।
 */
class RoomCharge extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const HELD = 'held';

    public const RETRYING = 'retrying';

    public const SENT = 'sent';

    public const ACCEPTED = 'accepted';

    public const FAILED = 'failed';

    /** দিন-শেষের মেলানোর তালিকায় যে অবস্থাগুলো (ধরে রাখা বিল নয়) */
    public const LISTED = [self::SENT, self::ACCEPTED, self::FAILED, self::RETRYING];

    protected $table = 'bw_room_charges';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'settled_at' => 'datetime', 'attempts' => 'integer', 'amount' => 'decimal:4'];
    }

    /** ⓘ চেষ্টার গোনা যন্ত্রের হিসাব — প্রতিটা চেষ্টায় অডিটের সারি নয় (অবস্থা বদলালে তো আছেই) */
    public function auditIgnores(): array
    {
        return ['attempts', 'last_error'];
    }

    public function nameWithPoint(): string
    {
        return __('beauty::pms.room').' '.$this->room_no.' · '.$this->guest_name;
    }
}
