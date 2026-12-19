<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Academy;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ⭐ বিউটি একাডেমি — কোর্সের এক ব্যাচ — শাখা, তারিখ, আসন, প্রশিক্ষক; open → running → closed (closed হলে আগাম ফি আয়ে) (লেখে কেবল [[\App\Core\Engines\Enrolment\EnrolmentEngine]]-এর দরজা বা কোর্স/ব্যাচের পর্দা)। */
class Batch extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_batches';

    protected $fillable = ['course_id', 'branch_id', 'name', 'starts_on', 'ends_on', 'capacity', 'trainer_id', 'state', 'recognized_ref'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'capacity' => 'integer'];
    }

    public const STATES = ['open', 'running', 'closed'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function enrolments(): HasMany
    {
        return $this->hasMany(Enrolment::class);
    }
}
