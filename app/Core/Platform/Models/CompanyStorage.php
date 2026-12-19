<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ একটা কোম্পানির ফাইল কত জায়গা নিল — চলতি মোট (মালিক, ২০ ডিসেম্বর ২০২৬: স্টোরেজ)।
 *
 * ⓘ প্রতিটা জমায় বাইট বাড়ে এক ডাকে (`increment`, মডেলের ঘটনা ছাড়া — নইলে প্রতিটা ছবিতে নিরীক্ষার একটা সারি বসত);
 *   নিরীক্ষায় ওঠে কেবল সারিটা বানানো আর ডিস্ক থেকে আবার গোনা ([[StorageUsage::recount()]])।
 *
 * @property int $id
 * @property int $company_id
 * @property int $used_bytes
 * @property \Illuminate\Support\Carbon|null $warned_at
 * @property \Illuminate\Support\Carbon|null $counted_at
 */
final class CompanyStorage extends Model
{
    use HasPublicId;
    use IsAudited;

    protected $table = 'company_storage';

    protected $fillable = ['company_id', 'used_bytes', 'warned_at', 'counted_at'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'used_bytes' => 'integer',
            'warned_at' => 'datetime',
            'counted_at' => 'datetime',
        ];
    }

    public function auditCompanyId(): ?int
    {
        return (int) $this->company_id;
    }

    /** ⓘ কোম্পানির সারি — কোনো শাখার নয় */
    public function auditBranchId(): ?int
    {
        return null;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
