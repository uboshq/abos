<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৭ — একটা নিয়ম একটা জিনিসের জন্য অপেক্ষা করছে ([[Workflows::wake()]])।
 * ⓘ সময় হলে ঘড়ি শর্ত আবার দেখে, ফল [[WorkflowRun]]-এ লেখে, আর এই সারি সরে যায়।
 */
class WorkflowWait extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_workflow_waits';

    protected $fillable = ['company_id', 'workflow_id', 'subject_type', 'subject_id', 'due_at'];

    protected function casts(): array
    {
        return ['due_at' => 'immutable_datetime', 'subject_id' => 'integer', 'workflow_id' => 'integer'];
    }
}
