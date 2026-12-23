<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ বিউটি — বুকিংয়ের দামের কাগজ (ব্রাইডাল কোটেশন, সারি 52; [[\App\Core\Engines\Quote\QuoteEngine]])। নম্বর BQ-বুকিং-ক্রম।
 */
class Quote extends Model
{
    use ScopedToUserBranch;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_quotes';

    protected $fillable = ['branch_id', 'appointment_id', 'number', 'state', 'total', 'valid_until', 'terms', 'accepted_at', 'accepted_by', 'created_by'];

    protected function casts(): array
    {
        return ['total' => 'decimal:4', 'valid_until' => 'date', 'accepted_at' => 'datetime'];
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return HasMany<QuoteInstallment, $this> */
    public function installments(): HasMany
    {
        return $this->hasMany(QuoteInstallment::class)->orderBy('seq');
    }
}
