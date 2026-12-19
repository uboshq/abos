<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Academy;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ⭐ বিউটি একাডেমি — ব্যাচে এক ছাত্রের ভর্তি — ফি, ছাড়, কিস্তি, হাজিরা, সার্টিফিকেট; active → completed | dropped (লেখে কেবল [[\App\Core\Engines\Enrolment\EnrolmentEngine]]-এর দরজা বা কোর্স/ব্যাচের পর্দা)। */
class Enrolment extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_enrolments';

    protected $fillable = ['batch_id', 'student_id', 'fee', 'discount', 'state', 'certificate_no', 'certified_on', 'created_by'];

    protected function casts(): array
    {
        return ['fee' => 'decimal:4', 'discount' => 'decimal:4', 'certified_on' => 'date'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function dues(): HasMany
    {
        return $this->hasMany(EnrolmentDue::class)->orderBy('seq');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(EnrolmentPayment::class)->orderBy('id');
    }
}
