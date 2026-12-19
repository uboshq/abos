<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * ⭐ বার্তার সম্মতি — একটা পথে (SMS/ইমেইল/WhatsApp/ছবি) "হ্যাঁ" বা "না" ([[CustomerProfiles::consent()]])।
 * ⛔ শুধু নতুন সারি; সবচেয়ে নতুনটাই মানা হয়, আর কিছু না বলা মানে "না"।
 */
class ProfileConsent extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const CHANNELS = ['sms', 'email', 'whatsapp', 'photo'];

    /** ⓘ পুরনো খাতার আমদানি থেকে ([[GuestImporter]]) — হাতের পথে (API/ফর্ম) বাছা যায় না */
    public const IMPORT = 'import';

    /** ⓘ অতিথি নিজে "STOP" লিখে জানালেন ([[\App\Modules\Beauty\Services\Digital\StopReplies]]) — হাতের পথে বাছা যায় না */
    public const REPLY = 'reply';

    public const SOURCES = ['reception', 'online', 'phone', 'paper', self::IMPORT, self::REPLY];

    protected $table = 'bw_profile_consents';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['granted' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('bw_profile_consents is insert-only.'));
        static::deleting(fn () => throw new LogicException('bw_profile_consents is insert-only.'));
    }
}
