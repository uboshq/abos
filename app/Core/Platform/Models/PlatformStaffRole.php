<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Platform\Catalog\KeptInThePlatformBooks;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ প্ল্যাটফর্ম অ্যাডমিনের বানানো কর্মী-ভূমিকা (মালিক, ১৪ ডিসেম্বর ২০২৬) — সব কোম্পানির উপরে, তাই company_id নেই।
 * ⓘ `abilities` JSON তালিকা, [[PlatformRole::GRANTABLE]]-এর ভিতরেই; চাবি `custom_<id>` ([[PlatformDesk::saveRole()]])।
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property list<string> $abilities
 */
final class PlatformStaffRole extends Model
{
    use HasPublicId;
    use IsAudited;
    use KeptInThePlatformBooks;

    protected $table = 'platform_roles';

    protected $fillable = ['key', 'name', 'abilities', 'created_by'];

    protected function casts(): array
    {
        return ['abilities' => 'array'];
    }
}
