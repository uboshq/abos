<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** ⭐ ফাঁক ১৪৮ — দোকানের একটা যন্ত্রপাতি; যার কাছে আছে = খোলা ধার ([[ToolLoan]])। */
class Tool extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_tools';

    protected $fillable = ['company_id', 'code', 'name', 'note', 'is_active', 'created_by', 'calibration_months', 'calibration_due', 'calibrated_on', 'retired_on', 'retired_reason'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'calibration_due' => 'date', 'calibrated_on' => 'date', 'calibration_months' => 'integer', 'retired_on' => 'date'];
    }

    /** ⭐ ফাঁক ২৬৬ — overdue / soon (৩০ দিনে) / null */
    public function calibrationState(): ?string
    {
        if ($this->calibration_due === null) {
            return null;
        }
        if ($this->calibration_due->lt(\Illuminate\Support\Carbon::today())) {
            return 'overdue';
        }

        return $this->calibration_due->lte(\Illuminate\Support\Carbon::today()->addDays(30)) ? 'soon' : null;
    }

    public function loans(): HasMany
    {
        return $this->hasMany(ToolLoan::class);
    }

    /** ⭐ ফাঁক ৩২৩ — ক্যালিব্রেশনের খাতা, নতুনটা আগে */
    public function calibrations(): HasMany
    {
        return $this->hasMany(ToolCalibration::class)->latest('calibrated_on')->latest('id');
    }

    public function openLoan(): HasOne
    {
        return $this->hasOne(ToolLoan::class)->whereNull('back_at')->latestOfMany();
    }
}
