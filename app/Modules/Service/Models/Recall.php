<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** ⭐ ফাঁক ১০৮ — একবারের রিকল/প্রচারের SMS-এর খাতা: কাকে বাছা হলো, কী বার্তা, কতজনকে গেল। */
class Recall extends Model
{
    use HasPublicId;
    use IsAudited;
    use BelongsToCompany;

    protected $table = 'svc_recalls';

    protected $fillable = ['company_id', 'branch_id', 'brand', 'model', 'serial_from', 'serial_to', 'message', 'sent', 'opted_out', 'created_by'];
}
