<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ ফাঁক ১১৩ — প্রস্তাবের একেকটা ছবি: প্রতিবার প্রস্তাব রাখলে একটা সারি ([[JobWorkflow::quote()]]),
 *   গ্রাহকের সিদ্ধান্ত সেই সংস্করণের শেষ ছবিতে ([[JobWorkflow::decide()]])। ⓘ কেবল যোগ হয়, বদলায় শুধু সম্মতির ঘর।
 */
class QuoteVersion extends Model
{
    use HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'svc_quote_versions';

    protected $fillable = ['company_id', 'job_card_id', 'version', 'diagnosis', 'fee', 'total', 'lines', 'consent_state', 'consent_at', 'made_by'];

    protected function casts(): array
    {
        return ['fee' => 'decimal:4', 'total' => 'decimal:4', 'lines' => 'array', 'consent_at' => 'datetime', 'version' => 'integer'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by');
    }
}
