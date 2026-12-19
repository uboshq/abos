<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Academy;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** ⭐ বিউটি একাডেমি — একাডেমির কোর্স — ফি, কয় কিস্তি, সার্টিফিকেটের জন্য ন্যূনতম হাজিরা % (লেখে কেবল [[\App\Core\Engines\Enrolment\EnrolmentEngine]]-এর দরজা বা কোর্স/ব্যাচের পর্দা)। */
class Course extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_courses';

    protected $fillable = ['code', 'name', 'hours', 'fee', 'installments', 'min_attendance', 'active', 'vat_rate_id'];

    protected function casts(): array
    {
        return ['fee' => 'decimal:4', 'min_attendance' => 'decimal:2', 'active' => 'boolean', 'installments' => 'integer'];
    }
}
