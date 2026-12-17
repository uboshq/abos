<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ S6 — চুক্তির একটা নিয়মিত রক্ষণাবেক্ষণ: কবে, হয়েছে কি না, কোন জবে */
class ContractVisit extends Model
{
    use HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    public const DUE = 'due';

    public const DONE = 'done';

    public const SKIPPED = 'skipped';

    protected $table = 'svc_contract_visits';

    protected $fillable = ['company_id', 'contract_id', 'due_on', 'state', 'job_card_id', 'done_on', 'note', 'reminded_at'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done_on' => 'date', 'reminded_at' => 'datetime'];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }
}
