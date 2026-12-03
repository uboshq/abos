<?php

declare(strict_types=1);

namespace App\Modules\Documents\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * একজন মানুষের তারকা দেওয়া একটা কাগজ (প্রিয় ডকুমেন্ট; মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ অডিট লেখে — কে কবে তারকা দিলেন বা তুললেন ([[EveryChangeableRowRemembersWhoChangedItTest]]); সারি ছোট, দিনে হাতে গোনা।
 *
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property int $document_id
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class DocumentFavourite extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const UPDATED_AT = null;

    protected $table = 'dms_favourites';

    protected $fillable = ['user_id', 'document_id'];
}
