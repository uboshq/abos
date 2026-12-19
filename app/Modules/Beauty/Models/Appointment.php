<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ বিউটি — একটা বুকিং — অবস্থা কেবল AppointmentFlow বদলায়; সময় UTC-তে।
 */
class Appointment extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_appointments';

    /** money and shares come back as exact decimal strings, never a float */
    protected function casts(): array
    {
        return ['deposit_due' => 'decimal:4', 'deposit_paid' => 'decimal:4', 'last_minute_percent' => 'decimal:2'];
    }

    protected $guarded = ['id', 'public_id', 'company_id'];

    /** Beauty digital D7 - the company's webhooks hear every booking and each step, whatever path made it (after the commit) */
    protected static function booted(): void
    {
        static::created(fn (self $a) => \App\Modules\Beauty\Services\Digital\BeautyWebhooks::created($a));
        static::updated(function (self $a): void {
            if ($a->wasChanged('state')) {
                \App\Modules\Beauty\Services\Digital\BeautyWebhooks::moved($a);
            }
        });
    }

    /**
     * The booking's guest. Customer carries the company wall (and the dealer wall), no branch wall: a guest whose home is
     * another branch keeps her name on this branch's booking (desk, My Day, journey).
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }
}
