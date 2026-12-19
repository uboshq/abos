<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Academy;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** ⭐ বিউটি একাডেমি — এক দিনের হাজিরা — ভর্তি ধরে, দিনে একটা সারি (লেখে কেবল [[\App\Core\Engines\Enrolment\EnrolmentEngine]]-এর দরজা বা কোর্স/ব্যাচের পর্দা)। */
class Attendance extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_attendances';

    protected $fillable = ['enrolment_id', 'date', 'present'];

    protected function casts(): array
    {
        return ['date' => 'date', 'present' => 'boolean'];
    }
}
