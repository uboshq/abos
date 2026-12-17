<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ ফাঁক ১১২ — চুরি যাওয়া, হারানো বা আটকানো যন্ত্রের IMEI/সিরিয়াল (কোম্পানির নিজের তালিকা)। মিললে জমা নেওয়া হয় না।
 *   ⓘ কোড বড় হাতের, ফাঁকা-হাইফেন ছাড়া ([[normal()]]) — "35 1234-56" আর "351234 56" একই।
 */
class BlockedDevice extends Model
{
    use HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    public const REASONS = ['stolen', 'lost', 'police', 'fraud'];

    protected $table = 'svc_blocked_devices';

    protected $fillable = ['company_id', 'code', 'reason', 'reported_by', 'note', 'created_by'];

    public static function normal(?string $code): string
    {
        return mb_strtoupper((string) preg_replace('/[\s\-\/.]+/', '', trim((string) $code)));
    }

    /** @param  list<?string>  $codes */
    public static function matching(array $codes): ?self
    {
        $codes = array_values(array_unique(array_filter(array_map(fn ($c) => self::normal($c), $codes), fn (string $c) => strlen($c) >= 5)));

        return $codes === [] ? null : static::query()->whereIn('code', $codes)->first();
    }
}
