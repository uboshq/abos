<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি B3 — পরিবারের অ্যাকাউন্ট — প্রধান গ্রাহকের আগাম জিনিস কে কে ব্যবহার করতে পারেন ([[BeautyPrepaidStore]])।
 */
class FamilyMember extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_family_members';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['may_use' => 'boolean'];
    }
}
