<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/** ⭐ ফাঁক ১০৮ — একবারের রিকল/প্রচারের SMS-এর খাতা: কাকে বাছা হলো, কী বার্তা, কতজনকে গেল। */
class Recall extends Model
{
    use HasPublicId;
    use IsAudited;
    use BelongsToCompany;
    use ListedInViewedBranch;
    // ⭐ শাখার দেয়াল — তালিকায় ছাঁকাই যথেষ্ট ছিল না, সরাসরি ঠিকানায় অন্য শাখার কাগজ খুলত (২২ ডিসেম্বর ২০২৬)
    use ScopedToUserBranch; // ⓘ রিভিউ ১৯ ডিসেম্বর — খাতার তালিকা হেডারের শাখা মানে

    protected $table = 'svc_recalls';

    protected $fillable = ['company_id', 'branch_id', 'brand', 'model', 'serial_from', 'serial_to', 'message', 'sent', 'opted_out', 'created_by'];
}
