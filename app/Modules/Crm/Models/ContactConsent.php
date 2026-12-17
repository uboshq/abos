<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\ScopedToUserDealers;
use App\Modules\Crm\Support\ConsentChannel;
use App\Modules\Crm\Support\ConsentSource;
use App\Modules\Crm\Support\ConsentState;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * একজনের একটা পথে দেওয়া কথা — "প্রচার পাঠাবেন না" বা "পাঠান" (NEXUS V609)।
 *
 * ⛔ কখনো বদলায় না, মোছে না: মত বদলালে নতুন সারি, সবচেয়ে নতুনটাই মানা হয় ([[ConsentRegister]])।
 * ⓘ একজন তথ্য মুছতে বললেও "না"-টা থাকে — মুছে ফেললে পরের প্রচার আবার তাঁকে লিখত।
 *
 * @property int $branch_id
 * @property int|null $customer_id
 * @property string|null $phone
 * @property string|null $email
 * @property ConsentChannel $channel
 * @property ConsentState $state
 * @property ConsentSource $source
 * @property \Illuminate\Support\Carbon $said_at
 */
class ContactConsent extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;
    /* ⓘ বিক্রয়কর্মী কেবল নিজের ডিলারের সারি দেখেন (⛔১৬) */
    use ScopedToUserDealers;

    protected $table = 'crm_contact_consents';

    protected $fillable = [
        'company_id', 'branch_id', 'customer_id', 'phone', 'email', 'channel', 'state', 'source',
        'proof', 'reason', 'said_at', 'recorded_by',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('A consent is never edited — a change of mind is a new row.');
        });

        static::deleting(function (): void {
            throw new LogicException('A consent is never deleted — erasing a "no" would let the next campaign write again.');
        });
    }

    protected function casts(): array
    {
        return [
            'channel' => ConsentChannel::class,
            'state' => ConsentState::class,
            'source' => ConsentSource::class,
            'said_at' => 'datetime',
        ];
    }
}
