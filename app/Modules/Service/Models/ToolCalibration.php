<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ ফাঁক ৩২৩ — একটা ক্যালিব্রেশন: কবে, কোন ল্যাব, সনদ নম্বর, পরেরটা কবে, কে লিখলেন ([[Tool]])। */
class ToolCalibration extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_tool_calibrations';

    protected $fillable = ['company_id', 'tool_id', 'calibrated_on', 'lab', 'cert_no', 'next_due', 'note', 'user_id'];

    protected function casts(): array
    {
        return ['calibrated_on' => 'date', 'next_due' => 'date'];
    }

    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class);
    }
}
