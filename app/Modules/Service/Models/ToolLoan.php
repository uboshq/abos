<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ ফাঁক ১৪৮ — একবার দেওয়া: কাকে, কবে, কে দিলেন; ফেরতে কে নিলেন, নষ্ট কিনা। */
class ToolLoan extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_tool_loans';

    protected $fillable = ['company_id', 'tool_id', 'technician_id', 'out_at', 'out_by', 'back_at', 'back_by', 'back_note', 'damaged'];

    protected function casts(): array
    {
        return ['out_at' => 'datetime', 'back_at' => 'datetime', 'damaged' => 'boolean'];
    }

    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }
}
