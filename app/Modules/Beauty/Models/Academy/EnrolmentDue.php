<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Academy;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** ⭐ বিউটি একাডেমি — ভর্তির এক কিস্তি — কবে, কত, কত পাওয়া (লেখে কেবল [[\App\Core\Engines\Enrolment\EnrolmentEngine]]-এর দরজা বা কোর্স/ব্যাচের পর্দা)। */
class EnrolmentDue extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_enrolment_dues';

    protected $fillable = ['enrolment_id', 'seq', 'due_on', 'amount', 'paid'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'amount' => 'decimal:4', 'paid' => 'decimal:4'];
    }
}
